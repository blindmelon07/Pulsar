import { useHttp } from '@inertiajs/react';
import { Camera, Loader2, ScanBarcode } from 'lucide-react';
import type { KeyboardEvent, RefObject } from 'react';
import { useEffect, useRef, useState } from 'react';
import { CameraScanner } from '@/components/sales/camera-scanner';
import { Input } from '@/components/ui/input';
import { canScanWithCamera } from '@/lib/barcode-scanner';
import { formatMoney, formatQuantity } from '@/lib/format';
import { cn } from '@/lib/utils';
import { products as lookupProducts } from '@/routes/lookup';
import type { LookupProduct } from '@/types/sales';

type ProductSearchProps = {
    warehouseId?: number;
    onPick: (product: LookupProduct, productUnitId: number | null) => void;
    inputRef?: RefObject<HTMLInputElement | null>;
    autoFocus?: boolean;
    /** Used when offline or when the online lookup cannot be reached (the POS's saved catalog). */
    fallbackSearch?: (term: string) => Promise<LookupProduct[]>;
};

/**
 * Type to search, or scan a barcode and press Enter: an exact barcode or SKU match is added straight away.
 * The camera button reads a barcode with the device's camera and does the same.
 */
export function ProductSearch({
    warehouseId,
    onPick,
    inputRef,
    autoFocus,
    fallbackSearch,
}: ProductSearchProps) {
    const http = useHttp<Record<string, never>, LookupProduct[]>({});
    const [search, setSearch] = useState('');
    const [results, setResults] = useState<LookupProduct[]>([]);
    const [highlighted, setHighlighted] = useState(0);
    const [open, setOpen] = useState(false);
    const [cameraOpen, setCameraOpen] = useState(false);
    const [cameraAvailable, setCameraAvailable] = useState(false);
    const timer = useRef<ReturnType<typeof setTimeout> | null>(null);
    const latestRequest = useRef(0);

    useEffect(() => {
        let active = true;
        void canScanWithCamera().then(
            (available) => active && setCameraAvailable(available),
        );

        return () => {
            active = false;
        };
    }, []);

    useEffect(() => {
        return () => {
            if (timer.current) {
                clearTimeout(timer.current);
            }
        };
    }, []);

    async function fetchResults(term: string): Promise<LookupProduct[]> {
        const requestId = ++latestRequest.current;
        const query: Record<string, string | number> = { search: term };

        if (warehouseId) {
            query.warehouse = warehouseId;
        }

        let found: LookupProduct[];

        if (fallbackSearch && !navigator.onLine) {
            found = await fallbackSearch(term);
        } else {
            try {
                found = await http.get(lookupProducts.url({ query }));
            } catch (error) {
                if (!fallbackSearch) {
                    throw error;
                }

                found = await fallbackSearch(term);
            }
        }

        if (requestId === latestRequest.current) {
            setResults(found);
            setHighlighted(0);
            setOpen(true);
        }

        return found;
    }

    function onChange(value: string) {
        setSearch(value);

        if (timer.current) {
            clearTimeout(timer.current);
        }

        if (value.trim().length < 2) {
            setResults([]);
            setOpen(false);

            return;
        }

        timer.current = setTimeout(() => void fetchResults(value.trim()), 250);
    }

    function pick(product: LookupProduct, productUnitId: number | null) {
        onPick(product, productUnitId);
        setSearch('');
        setResults([]);
        setOpen(false);
    }

    async function onKeyDown(event: KeyboardEvent<HTMLInputElement>) {
        if (event.key === 'ArrowDown') {
            event.preventDefault();
            setHighlighted((index) => Math.min(index + 1, results.length - 1));
        } else if (event.key === 'ArrowUp') {
            event.preventDefault();
            setHighlighted((index) => Math.max(index - 1, 0));
        } else if (event.key === 'Escape') {
            setOpen(false);
        } else if (event.key === 'Enter') {
            event.preventDefault();
            await submitCode(search.trim(), open);
        }
    }

    /**
     * Adds the product for a typed or scanned code: an exact barcode or SKU match, the only result, or (when the
     * list was already open) the highlighted one.
     */
    async function submitCode(term: string, listWasOpen: boolean) {
        if (!term) {
            return;
        }

        if (timer.current) {
            clearTimeout(timer.current);
        }

        // A scanner types the code and presses Enter faster than the debounce, so search now.
        const found =
            listWasOpen && results.length > 0
                ? results
                : await fetchResults(term);
        const exact = found.find((product) => product.exact_match);
        const chosen =
            exact ?? (found.length === 1 ? found[0] : found[highlighted]);

        if (chosen && (exact || found.length === 1 || listWasOpen)) {
            pick(chosen, chosen.matched_unit_id ?? null);
        }
    }

    function onCameraDetected(code: string) {
        setCameraOpen(false);
        setSearch(code);
        void submitCode(code, false);
    }

    return (
        <div className="relative">
            <ScanBarcode className="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-slate-400" />
            <Input
                ref={inputRef}
                autoFocus={autoFocus}
                value={search}
                onChange={(e) => onChange(e.target.value)}
                onKeyDown={(e) => void onKeyDown(e)}
                onBlur={() => setTimeout(() => setOpen(false), 150)}
                onFocus={() => results.length > 0 && setOpen(true)}
                placeholder="Scan a barcode or search products (F2)"
                className={cn(
                    'h-12 pl-11 text-base',
                    cameraAvailable && 'pr-20',
                )}
                aria-label="Search products"
                autoComplete="off"
            />
            {http.processing && (
                <Loader2
                    className={cn(
                        'absolute top-1/2 size-4 -translate-y-1/2 animate-spin text-slate-400',
                        cameraAvailable ? 'right-14' : 'right-3',
                    )}
                />
            )}
            {cameraAvailable && (
                <>
                    <button
                        type="button"
                        onClick={() => setCameraOpen(true)}
                        aria-label="Scan with camera"
                        title="Scan with camera"
                        className="absolute top-1/2 right-1.5 flex size-9 -translate-y-1/2 items-center justify-center rounded-md text-slate-500 hover:bg-slate-100 hover:text-primary"
                    >
                        <Camera className="size-5" />
                    </button>
                    <CameraScanner
                        open={cameraOpen}
                        onClose={() => setCameraOpen(false)}
                        onDetected={onCameraDetected}
                    />
                </>
            )}
            {open && (
                <div className="absolute z-30 mt-1 max-h-96 w-full overflow-y-auto rounded-lg border border-slate-200 bg-white shadow-lg">
                    {results.length === 0 ? (
                        <p className="px-4 py-3 text-sm text-slate-500">
                            No products match “{search}”.
                        </p>
                    ) : (
                        <ul>
                            {results.map((product, index) => (
                                <li key={product.id}>
                                    <div
                                        className={cn(
                                            'flex items-center gap-3 px-4 py-2.5',
                                            index === highlighted &&
                                                'bg-primary-soft',
                                        )}
                                        onMouseEnter={() =>
                                            setHighlighted(index)
                                        }
                                    >
                                        <button
                                            type="button"
                                            className="min-w-0 flex-1 text-left"
                                            onMouseDown={(e) => {
                                                e.preventDefault();
                                                pick(product, null);
                                            }}
                                        >
                                            <p className="truncate text-sm font-medium text-slate-900">
                                                {product.name}
                                            </p>
                                            <p className="text-xs text-slate-500">
                                                {product.sku}
                                                {product.on_hand !== null &&
                                                    product.on_hand !==
                                                        undefined && (
                                                        <span
                                                            className={cn(
                                                                'ml-2',
                                                                product.on_hand <=
                                                                    0 &&
                                                                    'font-medium text-red-600',
                                                            )}
                                                        >
                                                            {formatQuantity(
                                                                product.on_hand,
                                                            )}{' '}
                                                            {product.unit} on
                                                            hand
                                                        </span>
                                                    )}
                                            </p>
                                        </button>
                                        <button
                                            type="button"
                                            onMouseDown={(e) => {
                                                e.preventDefault();
                                                pick(product, null);
                                            }}
                                            className="rounded-md px-2 py-1 text-sm font-medium tabular-nums hover:bg-white"
                                        >
                                            {formatMoney(product.price)}
                                            <span className="text-xs text-slate-500">
                                                /{product.unit}
                                            </span>
                                        </button>
                                        {product.units.map((unit) => (
                                            <button
                                                key={unit.id}
                                                type="button"
                                                onMouseDown={(e) => {
                                                    e.preventDefault();
                                                    pick(product, unit.id);
                                                }}
                                                className="rounded-md border border-slate-200 px-2 py-1 text-sm tabular-nums hover:bg-white"
                                            >
                                                {formatMoney(unit.price)}
                                                <span className="text-xs text-slate-500">
                                                    /{unit.unit}
                                                </span>
                                            </button>
                                        ))}
                                    </div>
                                </li>
                            ))}
                        </ul>
                    )}
                </div>
            )}
        </div>
    );
}
