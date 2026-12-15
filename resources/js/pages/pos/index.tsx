import { Head, Link, useForm, usePage } from '@inertiajs/react';
import {
    ArrowLeft,
    Banknote,
    CircleAlert,
    Plus,
    Printer,
    Receipt,
    CloudOff,
    RefreshCw,
    ShoppingCart,
    Store,
    Trash2,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useEffect, useRef, useState } from 'react';
import { CartTable } from '@/components/sales/cart-table';
import { CustomerPicker } from '@/components/sales/customer-picker';
import { ProductSearch } from '@/components/sales/product-search';
import { Toaster } from '@/components/toaster';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input, Select } from '@/components/ui/input';
import { useOnline } from '@/hooks/use-online';
import { formatDateTime, formatMoney } from '@/lib/format';
import type { QueuedSale } from '@/lib/offline-pos';
import {
    discardQueuedSale,
    queuedSales,
    queueSale,
    refreshCatalog,
    registerPosServiceWorker,
    searchCatalog,
    syncQueue,
} from '@/lib/offline-pos';
import {
    cartItemsPayload,
    fromCents,
    newCartLine,
    priceCart,
    toCents,
} from '@/lib/pricing';
import { dashboard } from '@/routes';
import { store as storeSale } from '@/routes/pos/sales';
import {
    show as showSession,
    store as openSession,
} from '@/routes/register-sessions';
import { receipt as saleReceipt, show as showSale } from '@/routes/sales';
import type { Option } from '@/types';
import type {
    CartLine,
    CompletedSale,
    DiscountTypeValue,
    LookupCustomer,
    LookupProduct,
} from '@/types/sales';

type Session = {
    id: number;
    register: string;
    warehouse_id: number;
    warehouse: string;
    opened_at: string;
};

type RegisterOption = { id: number; name: string; warehouse: string };

type TenderRow = { method: string; amount: string; reference: string };

type PosForm = {
    lines: CartLine[];
    customer: LookupCustomer | null;
    order_discount_type: DiscountTypeValue | '';
    order_discount_value: string;
    delivery_fee: string;
    surcharge: string;
    withholding_tax: string;
    reference_number: string;
    notes: string;
    payments: TenderRow[];
    override_email: string;
    override_password: string;
};

const emptySale: PosForm = {
    lines: [],
    customer: null,
    order_discount_type: '',
    order_discount_value: '',
    delivery_fee: '',
    surcharge: '',
    withholding_tax: '',
    reference_number: '',
    notes: '',
    payments: [{ method: 'cash', amount: '', reference: '' }],
    override_email: '',
    override_password: '',
};

/** The sale as the server expects it, online or queued offline. */
function salePayload(current: PosForm, needsOverride: boolean) {
    return {
        items: cartItemsPayload(current.lines),
        customer_id: current.customer?.id ?? null,
        order_discount_type: current.order_discount_type || null,
        order_discount_value: current.order_discount_value || 0,
        delivery_fee: current.delivery_fee || 0,
        surcharge: current.surcharge || 0,
        withholding_tax: current.withholding_tax || 0,
        reference_number: current.reference_number || null,
        notes: current.notes || null,
        payments: current.payments
            .filter((row) => toCents(row.amount) > 0)
            .map((row) => ({
                method: row.method,
                amount: row.amount,
                reference: row.reference || null,
            })),
        override: needsOverride
            ? {
                  email: current.override_email,
                  password: current.override_password,
              }
            : null,
    };
}

/**
 * Offline status and the sales waiting on this device: send now, and retry or discard any the server refused.
 */
function OfflineBar({
    online,
    queue,
    syncing,
    message,
    onSync,
    onDiscard,
}: {
    online: boolean;
    queue: QueuedSale[];
    syncing: boolean;
    message: string | null;
    onSync: (includeFailed: boolean) => void;
    onDiscard: (sale: QueuedSale) => void;
}) {
    const pending = queue.filter((sale) => sale.status === 'pending');
    const failed = queue.filter((sale) => sale.status === 'failed');

    if (online && queue.length === 0 && !message) {
        return null;
    }

    return (
        <div className="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900">
            <div className="flex flex-wrap items-center gap-3">
                {!online && (
                    <span className="flex items-center gap-2 font-medium">
                        <CloudOff className="size-4" />
                        Offline. Sales are saved on this device and sent when
                        the connection is back.
                    </span>
                )}
                {pending.length > 0 && (
                    <span>
                        {pending.length} sale
                        {pending.length === 1 ? '' : 's'} waiting to send.
                    </span>
                )}
                {online && queue.length > 0 && (
                    <Button
                        size="sm"
                        variant="outline"
                        disabled={syncing}
                        onClick={() => onSync(true)}
                    >
                        <RefreshCw className={syncing ? 'animate-spin' : ''} />
                        Send now
                    </Button>
                )}
                {message && <span className="text-amber-800">{message}</span>}
            </div>
            {failed.length > 0 && (
                <ul className="flex flex-col gap-1">
                    {failed.map((sale) => (
                        <li
                            key={sale.client_uuid}
                            className="flex flex-wrap items-center gap-2 text-red-700"
                        >
                            <span>
                                {formatDateTime(sale.sold_at)} ·{' '}
                                {formatMoney(sale.amount_due)}: {sale.error}
                            </span>
                            <button
                                type="button"
                                className="text-xs underline"
                                onClick={() => onDiscard(sale)}
                            >
                                Discard
                            </button>
                        </li>
                    ))}
                </ul>
            )}
        </div>
    );
}

function OpenRegister({ registers }: { registers: RegisterOption[] }) {
    const { data, setData, post, processing, errors } = useForm({
        cash_register_id: registers[0]?.id ?? '',
        opening_float: '1000',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(openSession.url());
    }

    return (
        <div className="flex min-h-[calc(100vh-3.5rem)] items-center justify-center p-4">
            <Card className="w-full max-w-md">
                <CardHeader
                    title="Open a register"
                    description="Count the change fund in the drawer before you start selling."
                />
                <CardBody>
                    {registers.length === 0 ? (
                        <p className="text-sm text-slate-600">
                            Every active register is already open, or none has
                            been set up yet. Ask a manager to add one under
                            Registers.
                        </p>
                    ) : (
                        <form onSubmit={submit} className="flex flex-col gap-4">
                            <Field
                                label="Register"
                                htmlFor="cash_register_id"
                                error={errors.cash_register_id}
                            >
                                <Select
                                    id="cash_register_id"
                                    value={data.cash_register_id}
                                    onChange={(e) =>
                                        setData(
                                            'cash_register_id',
                                            Number(e.target.value),
                                        )
                                    }
                                >
                                    {registers.map((register) => (
                                        <option
                                            key={register.id}
                                            value={register.id}
                                        >
                                            {register.name} —{' '}
                                            {register.warehouse}
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                            <Field
                                label="Opening cash (change fund)"
                                htmlFor="opening_float"
                                error={errors.opening_float}
                            >
                                <Input
                                    id="opening_float"
                                    type="number"
                                    min="0"
                                    step="0.01"
                                    value={data.opening_float}
                                    onChange={(e) =>
                                        setData('opening_float', e.target.value)
                                    }
                                />
                            </Field>
                            <Button type="submit" disabled={processing}>
                                <Store />
                                Open register
                            </Button>
                        </form>
                    )}
                </CardBody>
            </Card>
        </div>
    );
}

function Register({
    session,
    paymentMethods,
    maxDiscountPercent,
    canOverrideDiscount,
}: {
    session: Session;
    paymentMethods: Option[];
    maxDiscountPercent: number;
    canOverrideDiscount: boolean;
}) {
    const searchRef = useRef<HTMLInputElement>(null);
    const [showMore, setShowMore] = useState(false);
    const [completed, setCompleted] = useState<CompletedSale | null>(null);
    const { flash } = usePage();
    const form = useForm<PosForm>(emptySale);
    const { data, setData, processing, errors, transform, reset, clearErrors } =
        form;
    const errorMap = errors as Record<string, string | undefined>;

    const cart = priceCart(data.lines, data);
    const tendered = data.payments.reduce(
        (sum, row) => sum + toCents(row.amount),
        0,
    );
    const nonCash = data.payments
        .filter((row) => row.method !== 'cash')
        .reduce((sum, row) => sum + toCents(row.amount), 0);
    const cash = tendered - nonCash;
    const change = Math.max(0, cash - Math.max(0, cart.amountDue - nonCash));
    const balance = Math.max(0, cart.amountDue - (tendered - change));
    const needsOverride =
        !canOverrideDiscount && cart.discountPercent > maxDiscountPercent;
    const online = useOnline();
    const [completedOffline, setCompletedOffline] = useState(false);
    const [queue, setQueue] = useState<QueuedSale[]>([]);
    const [syncing, setSyncing] = useState(false);
    const [syncMessage, setSyncMessage] = useState<string | null>(null);
    const [offlineError, setOfflineError] = useState<string | null>(null);

    function reloadQueue() {
        void queuedSales()
            .then(setQueue)
            .catch(() => setQueue([]));
    }

    async function sync(includeFailed = false) {
        if (syncing) {
            return;
        }

        setSyncing(true);

        try {
            const result = await syncQueue(includeFailed);
            const parts = [
                result.synced > 0
                    ? `${result.synced} offline sale${result.synced === 1 ? '' : 's'} sent.`
                    : null,
                result.stopped === 'signed_out'
                    ? 'Your sign-in expired. Sign in again to send the rest.'
                    : null,
                result.failed > 0
                    ? `${result.failed} could not be recorded; see below.`
                    : null,
                ...result.warnings,
            ].filter(Boolean);
            setSyncMessage(parts.length > 0 ? parts.join(' ') : null);
        } catch {
            setSyncMessage('Could not read the offline sales on this device.');
        } finally {
            setSyncing(false);
            reloadQueue();
        }
    }

    useEffect(() => {
        if (flash.completedSale) {
            setCompleted(flash.completedSale);
            setCompletedOffline(false);
        }
    }, [flash.completedSale]);

    useEffect(() => {
        registerPosServiceWorker();
        reloadQueue();

        if (navigator.onLine) {
            void refreshCatalog(session.warehouse_id).catch(() => undefined);
        }
    }, [session.warehouse_id]);

    useEffect(() => {
        if (!online) {
            return;
        }

        void sync();
        const timer = setInterval(() => void sync(), 60_000);

        return () => clearInterval(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [online]);

    useEffect(() => {
        function onKeyDown(event: KeyboardEvent) {
            if (event.key === 'F2') {
                event.preventDefault();
                searchRef.current?.focus();
            }

            if (event.key === 'F9') {
                event.preventDefault();
                document
                    .getElementById('complete-sale')
                    ?.dispatchEvent(new MouseEvent('click', { bubbles: true }));
            }
        }

        window.addEventListener('keydown', onKeyDown);

        return () => window.removeEventListener('keydown', onKeyDown);
    }, []);

    function addProduct(product: LookupProduct, productUnitId: number | null) {
        const existing = data.lines.find(
            (line) =>
                line.product.id === product.id &&
                line.product_unit_id === productUnitId &&
                !line.discount_type,
        );

        if (existing) {
            setData(
                'lines',
                data.lines.map((line) =>
                    line.key === existing.key
                        ? {
                              ...line,
                              quantity: String(Number(line.quantity || 0) + 1),
                          }
                        : line,
                ),
            );
        } else {
            setData('lines', [
                ...data.lines,
                newCartLine(product, productUnitId),
            ]);
        }
    }

    function setPayment(index: number, changes: Partial<TenderRow>) {
        setData(
            'payments',
            data.payments.map((row, position) =>
                position === index ? { ...row, ...changes } : row,
            ),
        );
    }

    function quickCash(amount: number) {
        const cashIndex = data.payments.findIndex(
            (row) => row.method === 'cash',
        );
        const value = amount.toFixed(2);

        if (cashIndex >= 0) {
            setPayment(cashIndex, { amount: value });
        } else {
            setData('payments', [
                ...data.payments,
                { method: 'cash', amount: value, reference: '' },
            ]);
        }
    }

    function newSale() {
        reset();
        clearErrors();
        setCompleted(null);
        setCompletedOffline(false);
        setOfflineError(null);
        setShowMore(false);
        setTimeout(() => searchRef.current?.focus(), 0);
    }

    async function saveOffline() {
        if (needsOverride) {
            setOfflineError(
                'A manager discount approval needs a connection. Remove the discount or wait until you are back online.',
            );

            return;
        }

        if (balance > 0) {
            setOfflineError(
                'Offline sales must be paid in full; charging to an account needs a connection.',
            );

            return;
        }

        if (
            data.payments.some(
                (row) =>
                    row.method !== 'cash' &&
                    toCents(row.amount) > 0 &&
                    row.reference.trim() === '',
            )
        ) {
            setOfflineError(
                'Enter the reference number of each non-cash payment.',
            );

            return;
        }

        const clientUuid = crypto.randomUUID();

        try {
            await queueSale({
                client_uuid: clientUuid,
                register_session_id: session.id,
                sold_at: new Date().toISOString(),
                payload: salePayload(data, false),
                amount_due: fromCents(cart.amountDue).toFixed(2),
                status: 'pending',
            });
        } catch {
            setOfflineError(
                'This device could not save the sale. Check that the browser allows site storage.',
            );

            return;
        }

        setCompleted({
            id: 0,
            number: `offline ${clientUuid.slice(0, 8)}`,
            total: fromCents(cart.amountDue).toFixed(2),
            change: fromCents(change).toFixed(2),
            balance: '0',
        });
        setCompletedOffline(true);
        setOfflineError(null);
        reset();
        setShowMore(false);
        reloadQueue();
    }

    function submit(event?: FormEvent) {
        event?.preventDefault();

        if (data.lines.length === 0 || processing) {
            return;
        }

        if (!navigator.onLine) {
            void saveOffline();

            return;
        }

        transform((current) => salePayload(current, needsOverride));

        form.post(storeSale.url(), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                setShowMore(false);
            },
            onNetworkError: () => {
                void saveOffline();
            },
        });
    }

    const generalErrors = Object.entries(errorMap)
        .filter(([key]) => !key.startsWith('items.'))
        .map(([, message]) => message)
        .filter(Boolean);

    return (
        <form
            onSubmit={submit}
            className="grid gap-4 p-4 lg:grid-cols-[1fr_400px] lg:p-6"
        >
            <div className="flex min-w-0 flex-col gap-4">
                <OfflineBar
                    online={online}
                    queue={queue}
                    syncing={syncing}
                    message={syncMessage}
                    onSync={(includeFailed) => void sync(includeFailed)}
                    onDiscard={(sale) => {
                        if (
                            window.confirm(
                                `Discard this ${formatMoney(sale.amount_due)} sale? It will not be recorded and its stock will not be deducted.`,
                            )
                        ) {
                            void discardQueuedSale(sale.client_uuid).then(
                                reloadQueue,
                            );
                        }
                    }}
                />
                <ProductSearch
                    inputRef={searchRef}
                    autoFocus
                    warehouseId={session.warehouse_id}
                    onPick={addProduct}
                    fallbackSearch={searchCatalog}
                />
                <Card className="flex-1">
                    <div className="flex items-center justify-between border-b border-slate-100 px-4 py-3">
                        <h2 className="flex items-center gap-2 font-semibold text-slate-900">
                            <ShoppingCart className="size-4" />
                            Cart
                            <span className="text-sm font-normal text-slate-500">
                                ({data.lines.length} item
                                {data.lines.length === 1 ? '' : 's'})
                            </span>
                        </h2>
                        {data.lines.length > 0 && (
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() => setData('lines', [])}
                            >
                                <Trash2 />
                                Clear
                            </Button>
                        )}
                    </div>
                    {data.lines.length === 0 ? (
                        <div className="flex flex-col items-center px-6 py-20 text-center text-slate-500">
                            <ShoppingCart className="mb-3 size-10 text-slate-300" />
                            <p className="font-medium text-slate-700">
                                Cart is empty
                            </p>
                            <p className="text-sm">
                                Scan a barcode or search to add products.
                            </p>
                        </div>
                    ) : (
                        <CartTable
                            lines={data.lines}
                            onChange={(lines) => setData('lines', lines)}
                            errors={errorMap}
                            showStock
                        />
                    )}
                </Card>
            </div>

            <div className="flex flex-col gap-4">
                <Card>
                    <CardBody className="flex flex-col gap-3">
                        <Field
                            label="Customer"
                            error={errorMap.customer_id}
                            hint="Leave empty for a walk-in sale."
                        >
                            <CustomerPicker
                                value={data.customer}
                                onChange={(customer) =>
                                    setData('customer', customer)
                                }
                            />
                        </Field>
                    </CardBody>
                </Card>

                <Card>
                    <CardBody className="flex flex-col gap-2 text-sm">
                        <div className="flex justify-between">
                            <span className="text-slate-500">Subtotal</span>
                            <span className="tabular-nums">
                                {formatMoney(fromCents(cart.subtotal))}
                            </span>
                        </div>
                        {cart.discountTotal > 0 && (
                            <div className="flex justify-between text-emerald-700">
                                <span>
                                    Discounts ({cart.discountPercent.toFixed(1)}
                                    %)
                                </span>
                                <span className="tabular-nums">
                                    −
                                    {formatMoney(fromCents(cart.discountTotal))}
                                </span>
                            </div>
                        )}
                        {cart.deliveryFee > 0 && (
                            <div className="flex justify-between">
                                <span className="text-slate-500">Delivery</span>
                                <span className="tabular-nums">
                                    {formatMoney(fromCents(cart.deliveryFee))}
                                </span>
                            </div>
                        )}
                        {cart.surcharge > 0 && (
                            <div className="flex justify-between">
                                <span className="text-slate-500">
                                    Surcharge
                                </span>
                                <span className="tabular-nums">
                                    {formatMoney(fromCents(cart.surcharge))}
                                </span>
                            </div>
                        )}
                        {cart.withholding > 0 && (
                            <div className="flex justify-between">
                                <span className="text-slate-500">
                                    Withholding tax
                                </span>
                                <span className="tabular-nums">
                                    −{formatMoney(fromCents(cart.withholding))}
                                </span>
                            </div>
                        )}
                        <div className="mt-1 flex items-end justify-between border-t border-slate-100 pt-3">
                            <span className="font-medium text-slate-700">
                                Amount due
                            </span>
                            <span className="text-3xl font-bold text-slate-900 tabular-nums">
                                {formatMoney(fromCents(cart.amountDue))}
                            </span>
                        </div>

                        <button
                            type="button"
                            onClick={() => setShowMore(!showMore)}
                            className="self-start text-xs font-medium text-primary hover:underline"
                        >
                            {showMore
                                ? 'Hide discount and fees'
                                : 'Order discount, fees, withholding, reference…'}
                        </button>

                        {showMore && (
                            <div className="grid grid-cols-2 gap-3 rounded-lg bg-slate-50 p-3">
                                <Field
                                    label="Order discount"
                                    className="col-span-2"
                                >
                                    <div className="flex gap-2">
                                        <Select
                                            aria-label="Order discount type"
                                            className="w-36"
                                            value={data.order_discount_type}
                                            onChange={(e) =>
                                                setData(
                                                    'order_discount_type',
                                                    e.target
                                                        .value as PosForm['order_discount_type'],
                                                )
                                            }
                                        >
                                            <option value="">None</option>
                                            <option value="flat">
                                                Amount (₱)
                                            </option>
                                            <option value="percent">
                                                Percent (%)
                                            </option>
                                        </Select>
                                        <Input
                                            aria-label="Order discount value"
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            disabled={!data.order_discount_type}
                                            value={data.order_discount_value}
                                            onChange={(e) =>
                                                setData(
                                                    'order_discount_value',
                                                    e.target.value,
                                                )
                                            }
                                        />
                                    </div>
                                </Field>
                                <Field label="Delivery fee">
                                    <Input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={data.delivery_fee}
                                        onChange={(e) =>
                                            setData(
                                                'delivery_fee',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field label="Surcharge">
                                    <Input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={data.surcharge}
                                        onChange={(e) =>
                                            setData('surcharge', e.target.value)
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Withholding tax"
                                    error={errorMap.withholding_tax}
                                >
                                    <Input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={data.withholding_tax}
                                        onChange={(e) =>
                                            setData(
                                                'withholding_tax',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field label="Reference / PO no.">
                                    <Input
                                        value={data.reference_number}
                                        onChange={(e) =>
                                            setData(
                                                'reference_number',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field label="Notes" className="col-span-2">
                                    <Input
                                        value={data.notes}
                                        onChange={(e) =>
                                            setData('notes', e.target.value)
                                        }
                                    />
                                </Field>
                            </div>
                        )}
                    </CardBody>
                </Card>

                <Card>
                    <CardBody className="flex flex-col gap-3">
                        <div className="flex items-center justify-between">
                            <h3 className="text-sm font-semibold text-slate-900">
                                Payment
                            </h3>
                            <Button
                                variant="ghost"
                                size="sm"
                                onClick={() =>
                                    setData('payments', [
                                        ...data.payments,
                                        {
                                            method: 'gcash',
                                            amount: '',
                                            reference: '',
                                        },
                                    ])
                                }
                            >
                                <Plus />
                                Split
                            </Button>
                        </div>
                        {data.payments.map((row, index) => (
                            <div key={index} className="flex flex-col gap-1.5">
                                <div className="flex gap-2">
                                    <Select
                                        aria-label="Payment method"
                                        className="w-36"
                                        value={row.method}
                                        onChange={(e) =>
                                            setPayment(index, {
                                                method: e.target.value,
                                            })
                                        }
                                    >
                                        {paymentMethods.map((method) => (
                                            <option
                                                key={method.value}
                                                value={method.value}
                                            >
                                                {method.label}
                                            </option>
                                        ))}
                                    </Select>
                                    <Input
                                        aria-label="Amount"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        placeholder="0.00"
                                        className="text-right tabular-nums"
                                        value={row.amount}
                                        onChange={(e) =>
                                            setPayment(index, {
                                                amount: e.target.value,
                                            })
                                        }
                                    />
                                    {data.payments.length > 1 && (
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Remove payment"
                                            onClick={() =>
                                                setData(
                                                    'payments',
                                                    data.payments.filter(
                                                        (_, position) =>
                                                            position !== index,
                                                    ),
                                                )
                                            }
                                        >
                                            <Trash2 />
                                        </Button>
                                    )}
                                </div>
                                {row.method !== 'cash' && (
                                    <Input
                                        aria-label="Reference"
                                        placeholder="Reference no."
                                        value={row.reference}
                                        onChange={(e) =>
                                            setPayment(index, {
                                                reference: e.target.value,
                                            })
                                        }
                                        aria-invalid={
                                            !!errorMap[
                                                `payments.${index}.reference`
                                            ]
                                        }
                                    />
                                )}
                            </div>
                        ))}
                        <div className="grid grid-cols-4 gap-2">
                            <Button
                                variant="secondary"
                                size="sm"
                                onClick={() =>
                                    quickCash(
                                        fromCents(
                                            Math.max(
                                                0,
                                                cart.amountDue - nonCash,
                                            ),
                                        ),
                                    )
                                }
                            >
                                Exact
                            </Button>
                            {[100, 500, 1000].map((amount) => (
                                <Button
                                    key={amount}
                                    variant="secondary"
                                    size="sm"
                                    onClick={() => quickCash(amount)}
                                >
                                    ₱{amount}
                                </Button>
                            ))}
                        </div>

                        <div className="flex flex-col gap-1 rounded-lg bg-slate-50 p-3 text-sm">
                            <div className="flex justify-between">
                                <span className="text-slate-500">Tendered</span>
                                <span className="tabular-nums">
                                    {formatMoney(fromCents(tendered))}
                                </span>
                            </div>
                            <div className="flex justify-between text-base font-semibold">
                                <span>Change</span>
                                <span className="text-emerald-700 tabular-nums">
                                    {formatMoney(fromCents(change))}
                                </span>
                            </div>
                            {balance > 0 && cart.amountDue > 0 && (
                                <div className="flex justify-between font-medium text-amber-700">
                                    <span>
                                        {data.customer
                                            ? 'Charge to account'
                                            : 'Still owed'}
                                    </span>
                                    <span className="tabular-nums">
                                        {formatMoney(fromCents(balance))}
                                    </span>
                                </div>
                            )}
                        </div>

                        {needsOverride && (
                            <div className="flex flex-col gap-2 rounded-lg border border-amber-200 bg-amber-50 p-3">
                                <p className="text-xs font-medium text-amber-800">
                                    Discount is above your {maxDiscountPercent}%
                                    limit. A manager must approve it.
                                </p>
                                <Input
                                    type="email"
                                    placeholder="Manager email"
                                    autoComplete="off"
                                    value={data.override_email}
                                    onChange={(e) =>
                                        setData(
                                            'override_email',
                                            e.target.value,
                                        )
                                    }
                                />
                                <Input
                                    type="password"
                                    placeholder="Manager password"
                                    autoComplete="new-password"
                                    value={data.override_password}
                                    onChange={(e) =>
                                        setData(
                                            'override_password',
                                            e.target.value,
                                        )
                                    }
                                />
                            </div>
                        )}

                        {offlineError && (
                            <div className="flex gap-2 rounded-lg bg-red-50 p-3 text-sm text-red-700">
                                <CircleAlert className="mt-0.5 size-4 shrink-0" />
                                <p>{offlineError}</p>
                            </div>
                        )}

                        {generalErrors.length > 0 && (
                            <div className="flex gap-2 rounded-lg bg-red-50 p-3 text-sm text-red-700">
                                <CircleAlert className="mt-0.5 size-4 shrink-0" />
                                <div className="flex flex-col gap-1">
                                    {generalErrors.map((message) => (
                                        <p key={message}>{message}</p>
                                    ))}
                                </div>
                            </div>
                        )}

                        <Button
                            id="complete-sale"
                            type="submit"
                            className="h-14 text-base"
                            disabled={processing || data.lines.length === 0}
                        >
                            <Banknote />
                            {processing ? 'Processing…' : 'Complete sale (F9)'}
                        </Button>
                    </CardBody>
                </Card>
            </div>

            <Dialog
                open={completed !== null}
                onClose={newSale}
                title={
                    completedOffline
                        ? 'Sale saved on this device'
                        : `Sale ${completed?.number ?? ''} completed`
                }
            >
                {completed && (
                    <div className="flex flex-col gap-5">
                        <div className="rounded-xl bg-emerald-50 p-5 text-center">
                            <p className="text-sm text-emerald-800">Change</p>
                            <p className="text-4xl font-bold text-emerald-700 tabular-nums">
                                {formatMoney(completed.change)}
                            </p>
                            <p className="mt-1 text-sm text-emerald-800">
                                Total {formatMoney(completed.total)}
                                {Number(completed.balance) > 0 &&
                                    ` · ${formatMoney(completed.balance)} charged to account`}
                            </p>
                        </div>
                        {completedOffline ? (
                            <>
                                <p className="text-sm text-slate-600">
                                    You are offline. The sale gets its number
                                    and receipt when it is sent, automatically,
                                    once the connection is back.
                                </p>
                                <Button autoFocus onClick={newSale}>
                                    <Receipt />
                                    New sale
                                </Button>
                            </>
                        ) : (
                            <>
                                <div className="grid grid-cols-2 gap-2">
                                    <a
                                        href={saleReceipt.url(completed.id)}
                                        target="_blank"
                                        rel="noreferrer"
                                        className={buttonClasses('outline')}
                                    >
                                        <Printer />
                                        Print receipt
                                    </a>
                                    <Button autoFocus onClick={newSale}>
                                        <Receipt />
                                        New sale
                                    </Button>
                                </div>
                                <Link
                                    href={showSale.url(completed.id)}
                                    className="text-center text-sm text-primary hover:underline"
                                >
                                    View sale details
                                </Link>
                            </>
                        )}
                    </div>
                )}
            </Dialog>
        </form>
    );
}

export default function Pos({
    session,
    registers,
    paymentMethods,
    maxDiscountPercent,
    canOverrideDiscount,
}: {
    session: Session | null;
    registers: RegisterOption[];
    paymentMethods: Option[];
    maxDiscountPercent: number;
    canOverrideDiscount: boolean;
}) {
    return (
        <div className="min-h-screen bg-slate-100">
            <Head title="POS" />
            <header className="sticky top-0 z-20 flex h-14 items-center gap-3 bg-sidebar px-4 text-white">
                <Link
                    href={dashboard.url()}
                    className="flex items-center gap-2 rounded-md px-2 py-1 text-sm text-slate-300 hover:bg-sidebar-hover hover:text-white"
                >
                    <ArrowLeft className="size-4" />
                    Back
                </Link>
                <span className="font-semibold">Pulsar POS</span>
                {session && (
                    <>
                        <span className="hidden text-sm text-slate-400 sm:inline">
                            {session.register} · {session.warehouse} · since{' '}
                            {formatDateTime(session.opened_at)}
                        </span>
                        <Link
                            href={showSession.url(session.id)}
                            className="ml-auto rounded-md border border-white/20 px-3 py-1.5 text-sm hover:bg-sidebar-hover"
                        >
                            Session &amp; close register
                        </Link>
                    </>
                )}
            </header>
            {session ? (
                <Register
                    session={session}
                    paymentMethods={paymentMethods}
                    maxDiscountPercent={maxDiscountPercent}
                    canOverrideDiscount={canOverrideDiscount}
                />
            ) : (
                <OpenRegister registers={registers} />
            )}
            <Toaster />
        </div>
    );
}
