import { catalog as catalogRoute } from '@/routes/pos';
import { store as storeOfflineSale } from '@/routes/pos/offline-sales';
import type { LookupProduct, LookupUnit } from '@/types/sales';

/**
 * Offline selling for the POS: a copy of the catalog and a queue of sales rung up without a connection, both in
 * IndexedDB (per business, since each business has its own subdomain). Queued sales are sent to the server when
 * the connection is back; the server records each one once, using the id the device gave it.
 */

const DB_NAME = 'pulsar-pos';
const DB_VERSION = 1;
const CATALOG_STORE = 'catalog';
const QUEUE_STORE = 'queue';

export type CatalogProduct = Omit<LookupProduct, 'units'> & {
    units: (LookupUnit & { barcode: string | null })[];
};

type Catalog = {
    warehouseId: number;
    generatedAt: string;
    products: CatalogProduct[];
};

export type QueuedSale = {
    client_uuid: string;
    register_session_id: number;
    sold_at: string;
    payload: Record<string, unknown>;
    amount_due: string;
    status: 'pending' | 'failed';
    error?: string;
};

export type SyncResult = {
    synced: number;
    failed: number;
    warnings: string[];
    stopped: 'offline' | 'signed_out' | null;
};

function openDb(): Promise<IDBDatabase> {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open(DB_NAME, DB_VERSION);
        request.onupgradeneeded = () => {
            const db = request.result;

            if (!db.objectStoreNames.contains(CATALOG_STORE)) {
                db.createObjectStore(CATALOG_STORE);
            }

            if (!db.objectStoreNames.contains(QUEUE_STORE)) {
                db.createObjectStore(QUEUE_STORE, { keyPath: 'client_uuid' });
            }
        };
        request.onsuccess = () => resolve(request.result);
        request.onerror = () => reject(request.error);
    });
}

async function withStore<T>(
    name: string,
    mode: IDBTransactionMode,
    run: (store: IDBObjectStore) => IDBRequest<T>,
): Promise<T> {
    const db = await openDb();

    return new Promise<T>((resolve, reject) => {
        const transaction = db.transaction(name, mode);
        const request = run(transaction.objectStore(name));
        transaction.oncomplete = () => {
            db.close();
            resolve(request.result);
        };
        transaction.onerror = () => {
            db.close();
            reject(transaction.error);
        };
    });
}

function xsrfToken(): string {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]*)/);

    return match ? decodeURIComponent(match[1]) : '';
}

/** Download the catalog for this warehouse and keep it on the device. */
export async function refreshCatalog(warehouseId: number): Promise<void> {
    const response = await fetch(
        catalogRoute.url({ query: { warehouse: warehouseId } }),
        {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        },
    );

    if (!response.ok) {
        return;
    }

    const body = (await response.json()) as {
        generated_at: string;
        products: CatalogProduct[];
    };

    await withStore(CATALOG_STORE, 'readwrite', (store) =>
        store.put(
            {
                warehouseId,
                generatedAt: body.generated_at,
                products: body.products,
            } satisfies Catalog,
            'current',
        ),
    );
}

export async function catalogSavedAt(): Promise<string | null> {
    const saved = await withStore<Catalog | undefined>(
        CATALOG_STORE,
        'readonly',
        (store) => store.get('current'),
    );

    return saved?.generatedAt ?? null;
}

/** Search the saved catalog like the online lookup: exact barcode/SKU first, then name or SKU. */
export async function searchCatalog(term: string): Promise<LookupProduct[]> {
    const saved = await withStore<Catalog | undefined>(
        CATALOG_STORE,
        'readonly',
        (store) => store.get('current'),
    );
    const search = term.trim().toLowerCase();

    if (!saved || search === '') {
        return [];
    }

    const results: LookupProduct[] = [];

    for (const product of saved.products) {
        const matchedUnit = product.units.find(
            (unit) => unit.barcode?.toLowerCase() === search,
        );
        const exact =
            product.barcode?.toLowerCase() === search ||
            product.sku.toLowerCase() === search ||
            matchedUnit !== undefined;

        if (
            exact ||
            product.name.toLowerCase().includes(search) ||
            product.sku.toLowerCase().includes(search)
        ) {
            const result: LookupProduct = {
                ...product,
                exact_match: exact,
                matched_unit_id: matchedUnit?.id ?? null,
            };

            if (exact) {
                results.unshift(result);
            } else {
                results.push(result);
            }
        }

        if (results.length >= 40) {
            break;
        }
    }

    return results.slice(0, 20);
}

export function queueSale(sale: QueuedSale): Promise<IDBValidKey> {
    return withStore(QUEUE_STORE, 'readwrite', (store) => store.put(sale));
}

export function queuedSales(): Promise<QueuedSale[]> {
    return withStore<QueuedSale[]>(QUEUE_STORE, 'readonly', (store) =>
        store.getAll(),
    );
}

export function discardQueuedSale(clientUuid: string): Promise<undefined> {
    return withStore(QUEUE_STORE, 'readwrite', (store) =>
        store.delete(clientUuid),
    );
}

/**
 * Send waiting sales, oldest first. Stops at the first network failure or expired sign-in, leaving the rest
 * queued; a sale the server refuses is kept as failed with its reason, for the cashier to retry or discard.
 */
export async function syncQueue(includeFailed = false): Promise<SyncResult> {
    const result: SyncResult = {
        synced: 0,
        failed: 0,
        warnings: [],
        stopped: null,
    };
    const sales = (await queuedSales())
        .filter((sale) => includeFailed || sale.status === 'pending')
        .sort((a, b) => a.sold_at.localeCompare(b.sold_at));

    for (const sale of sales) {
        let response: Response;

        try {
            response = await fetch(storeOfflineSale.url(), {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/json',
                    Accept: 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-XSRF-TOKEN': xsrfToken(),
                },
                body: JSON.stringify({
                    ...sale.payload,
                    client_uuid: sale.client_uuid,
                    sold_at: sale.sold_at,
                    register_session_id: sale.register_session_id,
                    expected_amount_due: sale.amount_due,
                }),
            });
        } catch {
            result.stopped = 'offline';

            break;
        }

        if (response.ok) {
            const body = (await response.json()) as { warnings: string[] };
            result.warnings.push(...body.warnings);
            result.synced += 1;
            await discardQueuedSale(sale.client_uuid);

            continue;
        }

        if ([401, 419].includes(response.status)) {
            result.stopped = 'signed_out';

            break;
        }

        let message = `The server refused this sale (${response.status}).`;

        try {
            const body = (await response.json()) as {
                message?: string;
                errors?: Record<string, string[]>;
            };
            message =
                Object.values(body.errors ?? {})[0]?.[0] ??
                body.message ??
                message;
        } catch {
            // Keep the generic message.
        }

        result.failed += 1;
        await queueSale({ ...sale, status: 'failed', error: message });
    }

    return result;
}

/** Register the service worker that lets the POS screen open without a connection. */
export function registerPosServiceWorker(): void {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) {
        return;
    }

    void navigator.serviceWorker
        .register('/sw.js')
        .then(() => navigator.serviceWorker.ready)
        .then((registration) => {
            const assets = performance
                .getEntriesByType('resource')
                .map((entry) => entry.name)
                .filter((url) => {
                    const path = new URL(url).pathname;

                    return (
                        url.startsWith(window.location.origin) &&
                        (path.startsWith('/build/') ||
                            path.startsWith('/images/'))
                    );
                });

            registration.active?.postMessage({
                type: 'cache-pos',
                urls: [window.location.pathname, ...assets],
            });
        })
        .catch(() => undefined);
}

/** Remove the cached POS screen, e.g. on the sign-in page of a shared computer. Queued sales are kept. */
export function clearPosCache(): void {
    if ('caches' in window) {
        void caches.delete('pulsar-pos').catch(() => undefined);
    }
}
