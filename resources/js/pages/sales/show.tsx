import { Link, router, useForm } from '@inertiajs/react';
import {
    ArrowLeftRight,
    Ban,
    CalendarClock,
    CreditCard,
    Printer,
    Truck,
    Undo2,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input, Select } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatDateTime, formatMoney, formatQuantity } from '@/lib/format';
import {
    approve as approveDateChange,
    reject as rejectDateChange,
} from '@/routes/date-change-requests';
import { show as showDelivery } from '@/routes/deliveries';
import { index, receipt, show as showSale } from '@/routes/sales';
import { store as storeDateChange } from '@/routes/sales/date-change-requests';
import { store as storeDelivery } from '@/routes/sales/deliveries';
import { create as createExchange } from '@/routes/sales/exchanges';
import { store as storePayment } from '@/routes/sales/payments';
import { store as storeReturn } from '@/routes/sales/returns';
import { store as storeVoidRequest } from '@/routes/sales/void-requests';
import {
    approve as approveVoid,
    reject as rejectVoid,
} from '@/routes/void-requests';
import type { Option } from '@/types';

type Sale = {
    id: number;
    number: string;
    sold_at: string;
    status: string;
    status_label: string;
    payment_status: string;
    payment_status_label: string;
    customer: {
        id: number;
        name: string;
        code: string;
        phone: string | null;
        address: string | null;
    } | null;
    warehouse: string | null;
    cashier: string;
    discount_approved_by: string | null;
    reference_number: string | null;
    subtotal: string;
    discount_total: string;
    delivery_fee: string;
    surcharge: string;
    service_charge: string;
    dining_order: string | null;
    total: string;
    withholding_tax: string;
    amount_due: string;
    returned_total: string;
    amount_paid: string;
    balance: string;
    cash_tendered: string | null;
    change_given: string;
    due_date: string | null;
    notes: string | null;
    voided_at: string | null;
    void_reason: string | null;
};

type Item = {
    id: number;
    sku: string;
    name: string;
    unit_name: string;
    quantity: number;
    returned_quantity: number;
    modifiers: string[];
    returnable_quantity: number;
    unit_price: string;
    discount_amount: string;
    line_total: string;
};

type PaymentRow = {
    id: number;
    method: string;
    amount: string;
    reference: string | null;
    notes: string | null;
    user: string;
    paid_at: string;
};

type ReturnRow = {
    id: number;
    number: string;
    refund_mode: string;
    total: string;
    reason: string;
    user: string;
    created_at: string | null;
    exchange_sale: { id: number; number: string } | null;
    items: {
        name: string;
        quantity: number;
        unit_name: string;
        amount: string;
    }[];
};

type VoidRequestRow = {
    id: number;
    reason: string;
    status: string;
    status_label: string;
    requested_by: string;
    reviewed_by: string | null;
    review_notes: string | null;
    created_at: string | null;
};

type DateChangeRow = {
    id: number;
    requested_date: string;
    current_sold_at: string;
    reason: string;
    status: string;
    status_label: string;
    requested_by: string;
    reviewed_by: string | null;
    review_notes: string | null;
};

const paymentTones: Record<string, BadgeTone> = {
    paid: 'green',
    partial: 'amber',
    unpaid: 'red',
};
const voidTones: Record<string, BadgeTone> = {
    pending: 'amber',
    approved: 'green',
    rejected: 'red',
};

function Line({
    label,
    value,
    negative = false,
    strong = false,
}: {
    label: string;
    value: string;
    negative?: boolean;
    strong?: boolean;
}) {
    if (!strong && Number(value) === 0) {
        return null;
    }

    return (
        <div
            className={
                strong
                    ? 'flex justify-between border-t border-slate-100 pt-2 font-semibold'
                    : 'flex justify-between text-sm'
            }
        >
            <span className={strong ? '' : 'text-slate-500'}>{label}</span>
            <span className="tabular-nums">
                {negative ? '−' : ''}
                {formatMoney(value)}
            </span>
        </div>
    );
}

function PaymentDialog({
    sale,
    methods,
    open,
    onClose,
}: {
    sale: Sale;
    methods: Option[];
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        method: 'cash',
        amount: sale.balance,
        reference: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(storePayment.url(sale.id), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title="Record payment"
            description={`Balance ${formatMoney(sale.balance)}`}
        >
            <form onSubmit={submit} className="flex flex-col gap-4">
                <Field label="Method">
                    <Select
                        value={data.method}
                        onChange={(e) => setData('method', e.target.value)}
                    >
                        {methods.map((method) => (
                            <option key={method.value} value={method.value}>
                                {method.label}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Amount" error={errors.amount}>
                    <Input
                        type="number"
                        min="0"
                        step="0.01"
                        value={data.amount}
                        onChange={(e) => setData('amount', e.target.value)}
                    />
                </Field>
                {data.method !== 'cash' && (
                    <Field label="Reference no." error={errors.reference}>
                        <Input
                            value={data.reference}
                            onChange={(e) =>
                                setData('reference', e.target.value)
                            }
                        />
                    </Field>
                )}
                <p className="text-xs text-slate-500">
                    Cash goes into your open register session, if you have one.
                </p>
                {(errors as Record<string, string | undefined>).sale && (
                    <p className="text-sm text-red-600">
                        {(errors as Record<string, string | undefined>).sale}
                    </p>
                )}
                <div className="flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Record payment
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

function ReturnDialog({
    sale,
    items,
    modes,
    open,
    onClose,
}: {
    sale: Sale;
    items: Item[];
    modes: Option[];
    open: boolean;
    onClose: () => void;
}) {
    const returnable = items.filter((item) => item.returnable_quantity > 0);
    const { data, setData, post, processing, errors, reset } = useForm({
        refund_mode: Number(sale.balance) > 0 ? 'credit' : 'cash',
        reason: '',
        items: returnable.map((item) => ({
            sale_item_id: item.id,
            quantity: '',
        })),
    });
    const errorMap = errors as Record<string, string | undefined>;

    function submit(event: FormEvent) {
        event.preventDefault();
        post(storeReturn.url(sale.id), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title="Return items"
            className="max-w-2xl"
            description="Returned stock goes back to the warehouse it was sold from."
        >
            <form onSubmit={submit} className="flex flex-col gap-4">
                <div className="divide-y divide-slate-100 rounded-lg border border-slate-200">
                    {returnable.map((item, index) => (
                        <div
                            key={item.id}
                            className="flex items-center gap-3 px-3 py-2"
                        >
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-sm font-medium">
                                    {item.name}
                                </p>
                                <p className="text-xs text-slate-500">
                                    Up to{' '}
                                    {formatQuantity(item.returnable_quantity)}{' '}
                                    {item.unit_name}
                                </p>
                                {errorMap[`items.${index}.quantity`] && (
                                    <p className="text-xs text-red-600">
                                        {errorMap[`items.${index}.quantity`]}
                                    </p>
                                )}
                            </div>
                            <Input
                                type="number"
                                min="0"
                                max={item.returnable_quantity}
                                step="any"
                                className="h-9 w-24"
                                placeholder="0"
                                aria-label={`Return quantity for ${item.name}`}
                                value={data.items[index].quantity}
                                onChange={(e) =>
                                    setData(
                                        'items',
                                        data.items.map((line, position) =>
                                            position === index
                                                ? {
                                                      ...line,
                                                      quantity: e.target.value,
                                                  }
                                                : line,
                                        ),
                                    )
                                }
                            />
                        </div>
                    ))}
                </div>
                {errorMap.items && (
                    <p className="text-sm text-red-600">{errorMap.items}</p>
                )}
                <div className="grid gap-4 sm:grid-cols-2">
                    <Field label="Refund as" error={errors.refund_mode}>
                        <Select
                            value={data.refund_mode}
                            onChange={(e) =>
                                setData('refund_mode', e.target.value)
                            }
                        >
                            {modes.map((mode) => (
                                <option key={mode.value} value={mode.value}>
                                    {mode.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Reason" error={errors.reason}>
                        <Input
                            value={data.reason}
                            onChange={(e) => setData('reason', e.target.value)}
                        />
                    </Field>
                </div>
                <div className="flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Process return
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

function VoidDialog({
    sale,
    open,
    onClose,
}: {
    sale: Sale;
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        reason: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(storeVoidRequest.url(sale.id), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={`Request void of ${sale.number}`}
            description="A manager must approve. When approved, stock is returned and payments are refunded."
        >
            <form onSubmit={submit} className="flex flex-col gap-4">
                <Field label="Reason" error={errors.reason}>
                    <Input
                        autoFocus
                        value={data.reason}
                        onChange={(e) => setData('reason', e.target.value)}
                        placeholder="e.g. Wrong item rung up"
                    />
                </Field>
                <div className="flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button
                        type="submit"
                        variant="danger"
                        disabled={processing}
                    >
                        Send request
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

function DateChangeDialog({
    sale,
    open,
    onClose,
}: {
    sale: Sale;
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors, reset } = useForm({
        requested_date: '',
        reason: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(storeDateChange.url(sale.id), {
            preserveScroll: true,
            onSuccess: () => {
                reset();
                onClose();
            },
        });
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={`Change the date of ${sale.number}`}
            description={`Now dated ${formatDateTime(sale.sold_at)}. A manager must approve; payments and stock keep their real dates.`}
        >
            <form onSubmit={submit} className="flex flex-col gap-4">
                <Field label="New date" error={errors.requested_date}>
                    <Input
                        type="date"
                        max={new Date().toISOString().slice(0, 10)}
                        value={data.requested_date}
                        onChange={(e) =>
                            setData('requested_date', e.target.value)
                        }
                    />
                </Field>
                <Field label="Reason" error={errors.reason}>
                    <Input
                        value={data.reason}
                        onChange={(e) => setData('reason', e.target.value)}
                        placeholder="e.g. Rung up the morning after"
                    />
                </Field>
                <div className="flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Send request
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

export default function SaleShow({
    sale,
    items,
    payments,
    returns,
    voidRequests,
    dateChangeRequests,
    exchangeOf,
    can,
    deliveries,
    paymentMethods,
    refundModes,
}: {
    sale: Sale;
    items: Item[];
    payments: PaymentRow[];
    returns: ReturnRow[];
    voidRequests: VoidRequestRow[];
    dateChangeRequests: DateChangeRow[];
    exchangeOf: {
        return_number: string;
        sale_id: number;
        sale_number: string;
    } | null;
    can: {
        pay: boolean;
        return: boolean;
        requestVoid: boolean;
        approveVoid: boolean;
        exchange: boolean;
        requestDateChange: boolean;
        approveDateChange: boolean;
        deliver: boolean;
    };
    deliveries: {
        id: number;
        number: string;
        status_label: string;
        trip: string | null;
    }[];
    paymentMethods: Option[];
    refundModes: Option[];
}) {
    const [dialog, setDialog] = useState<
        'pay' | 'return' | 'void' | 'date' | null
    >(null);
    const [dialogKey, setDialogKey] = useState(0);
    const isVoided = sale.status === 'voided';

    function openDialog(name: 'pay' | 'return' | 'void' | 'date') {
        setDialogKey((key) => key + 1);
        setDialog(name);
    }

    function reviewDateChange(requestId: number, approve: boolean) {
        const notes =
            window.prompt(
                approve
                    ? 'Approval notes (optional)'
                    : 'Why is this date change rejected?',
            ) ?? '';

        if (!approve && notes.trim() === '') {
            return;
        }

        router.post(
            approve
                ? approveDateChange.url(requestId)
                : rejectDateChange.url(requestId),
            { review_notes: notes },
            { preserveScroll: true },
        );
    }

    function review(requestId: number, approve: boolean) {
        const notes =
            window.prompt(
                approve
                    ? 'Approval notes (optional)'
                    : 'Why is this request rejected?',
            ) ?? '';

        if (!approve && notes.trim() === '') {
            return;
        }

        router.post(
            approve ? approveVoid.url(requestId) : rejectVoid.url(requestId),
            { review_notes: notes },
            { preserveScroll: true },
        );
    }

    return (
        <>
            <PageHeader
                title={`Sale ${sale.number}`}
                description={`${formatDateTime(sale.sold_at)} · ${sale.cashier}${sale.warehouse ? ` · ${sale.warehouse}` : ''}${sale.dining_order ? ` · ${sale.dining_order}` : ''}`}
                backHref={index.url()}
                actions={
                    <>
                        {isVoided ? (
                            <Badge tone="gray">Voided</Badge>
                        ) : (
                            <Badge tone={paymentTones[sale.payment_status]}>
                                {sale.payment_status_label}
                            </Badge>
                        )}
                        <a
                            href={receipt.url(sale.id)}
                            target="_blank"
                            rel="noreferrer"
                            className={buttonClasses('outline')}
                        >
                            <Printer />
                            Receipt
                        </a>
                        {can.pay && (
                            <Button onClick={() => openDialog('pay')}>
                                <CreditCard />
                                Record payment
                            </Button>
                        )}
                        {can.return &&
                            items.some(
                                (item) => item.returnable_quantity > 0,
                            ) && (
                                <Button
                                    variant="outline"
                                    onClick={() => openDialog('return')}
                                >
                                    <Undo2 />
                                    Return
                                </Button>
                            )}
                        {can.exchange && (
                            <Link
                                href={createExchange.url(sale.id)}
                                className={buttonClasses('outline')}
                            >
                                <ArrowLeftRight />
                                Exchange
                            </Link>
                        )}
                        {can.requestDateChange && (
                            <Button
                                variant="outline"
                                onClick={() => openDialog('date')}
                            >
                                <CalendarClock />
                                Change date
                            </Button>
                        )}
                        {can.requestVoid && (
                            <Button
                                variant="outline"
                                onClick={() => openDialog('void')}
                            >
                                <Ban />
                                Request void
                            </Button>
                        )}
                        {can.deliver && (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    router.post(storeDelivery.url(sale.id))
                                }
                            >
                                <Truck />
                                Create delivery
                            </Button>
                        )}
                    </>
                }
            />

            {isVoided && (
                <div className="mb-6 rounded-lg border border-slate-200 bg-slate-100 p-4 text-sm text-slate-700">
                    Voided {formatDateTime(sale.voided_at)}: {sale.void_reason}
                </div>
            )}

            {exchangeOf && (
                <div className="mb-6 rounded-lg border border-blue-100 bg-blue-50 p-4 text-sm text-blue-800">
                    Exchange for return {exchangeOf.return_number} of{' '}
                    <Link
                        href={showSale.url(exchangeOf.sale_id)}
                        className="font-medium underline"
                    >
                        {exchangeOf.sale_number}
                    </Link>
                    .
                </div>
            )}

            <div className="grid gap-6 lg:grid-cols-3">
                <div className="flex flex-col gap-6 lg:col-span-2">
                    <Card>
                        <CardHeader title="Items" />
                        <Table>
                            <THead>
                                <tr>
                                    <TH>Product</TH>
                                    <TH className="text-right">Qty</TH>
                                    <TH className="text-right">Price</TH>
                                    <TH className="text-right">Discount</TH>
                                    <TH className="text-right">Total</TH>
                                </tr>
                            </THead>
                            <TBody>
                                {items.map((item) => (
                                    <TR key={item.id}>
                                        <TD>
                                            <span className="font-medium text-slate-900">
                                                {item.name}
                                            </span>
                                            <p className="text-xs text-slate-500">
                                                {item.sku}
                                                {item.modifiers.length > 0 &&
                                                    ` · ${item.modifiers.join(', ')}`}
                                                {item.returned_quantity > 0 && (
                                                    <span className="ml-2 text-amber-700">
                                                        {formatQuantity(
                                                            item.returned_quantity,
                                                        )}{' '}
                                                        returned
                                                    </span>
                                                )}
                                            </p>
                                        </TD>
                                        <TD className="text-right whitespace-nowrap tabular-nums">
                                            {formatQuantity(item.quantity)}{' '}
                                            {item.unit_name}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {formatMoney(item.unit_price)}
                                        </TD>
                                        <TD className="text-right text-emerald-700 tabular-nums">
                                            {Number(item.discount_amount) > 0
                                                ? `−${formatMoney(item.discount_amount)}`
                                                : '—'}
                                        </TD>
                                        <TD className="text-right font-medium tabular-nums">
                                            {formatMoney(item.line_total)}
                                        </TD>
                                    </TR>
                                ))}
                            </TBody>
                        </Table>
                    </Card>

                    <Card>
                        <CardHeader title="Payments and refunds" />
                        {payments.length === 0 ? (
                            <p className="p-5 text-sm text-slate-500">
                                No payments yet.
                            </p>
                        ) : (
                            <Table>
                                <THead>
                                    <tr>
                                        <TH>Date</TH>
                                        <TH>Method</TH>
                                        <TH>Reference / notes</TH>
                                        <TH>By</TH>
                                        <TH className="text-right">Amount</TH>
                                    </tr>
                                </THead>
                                <TBody>
                                    {payments.map((payment) => (
                                        <TR key={payment.id}>
                                            <TD className="whitespace-nowrap text-slate-500">
                                                {formatDateTime(
                                                    payment.paid_at,
                                                )}
                                            </TD>
                                            <TD>{payment.method}</TD>
                                            <TD>
                                                {[
                                                    payment.reference,
                                                    payment.notes,
                                                ]
                                                    .filter(Boolean)
                                                    .join(' · ') || '—'}
                                            </TD>
                                            <TD>{payment.user}</TD>
                                            <TD
                                                className={
                                                    Number(payment.amount) < 0
                                                        ? 'text-right text-red-600 tabular-nums'
                                                        : 'text-right tabular-nums'
                                                }
                                            >
                                                {formatMoney(payment.amount)}
                                            </TD>
                                        </TR>
                                    ))}
                                </TBody>
                            </Table>
                        )}
                    </Card>

                    {returns.length > 0 && (
                        <Card>
                            <CardHeader title="Returns" />
                            <ul className="divide-y divide-slate-100">
                                {returns.map((saleReturn) => (
                                    <li
                                        key={saleReturn.id}
                                        className="px-5 py-3 text-sm"
                                    >
                                        <div className="flex justify-between">
                                            <span className="font-medium">
                                                {saleReturn.number} ·{' '}
                                                {saleReturn.refund_mode}
                                            </span>
                                            <span className="font-medium tabular-nums">
                                                {formatMoney(saleReturn.total)}
                                            </span>
                                        </div>
                                        <p className="text-slate-500">
                                            {saleReturn.items
                                                .map(
                                                    (item) =>
                                                        `${formatQuantity(item.quantity)} ${item.unit_name} ${item.name}`,
                                                )
                                                .join(', ')}
                                        </p>
                                        {saleReturn.exchange_sale && (
                                            <p className="text-blue-700">
                                                Exchanged for{' '}
                                                <Link
                                                    href={showSale.url(
                                                        saleReturn.exchange_sale
                                                            .id,
                                                    )}
                                                    className="font-medium underline"
                                                >
                                                    {
                                                        saleReturn.exchange_sale
                                                            .number
                                                    }
                                                </Link>
                                            </p>
                                        )}
                                        <p className="text-xs text-slate-500">
                                            {saleReturn.reason} ·{' '}
                                            {saleReturn.user} ·{' '}
                                            {formatDateTime(
                                                saleReturn.created_at,
                                            )}
                                        </p>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}
                </div>

                <div className="flex flex-col gap-6">
                    <Card>
                        <CardBody className="flex flex-col gap-2">
                            <Line label="Subtotal" value={sale.subtotal} />
                            <Line
                                label="Discounts"
                                value={sale.discount_total}
                                negative
                            />
                            <Line
                                label="Delivery fee"
                                value={sale.delivery_fee}
                            />
                            <Line label="Surcharge" value={sale.surcharge} />
                            <Line
                                label="Service charge"
                                value={sale.service_charge}
                            />
                            <Line
                                label="Withholding tax"
                                value={sale.withholding_tax}
                                negative
                            />
                            <Line
                                label="Amount due"
                                value={sale.amount_due}
                                strong
                            />
                            <Line
                                label="Returned"
                                value={sale.returned_total}
                                negative
                            />
                            <Line
                                label="Paid (net of refunds)"
                                value={sale.amount_paid}
                            />
                            <Line label="Balance" value={sale.balance} strong />
                            {sale.due_date && Number(sale.balance) > 0 && (
                                <p className="text-xs text-amber-700">
                                    Due {sale.due_date}
                                </p>
                            )}
                            {Number(sale.change_given) > 0 && (
                                <p className="text-xs text-slate-500">
                                    Cash tendered{' '}
                                    {formatMoney(sale.cash_tendered)}, change{' '}
                                    {formatMoney(sale.change_given)}
                                </p>
                            )}
                            {sale.discount_approved_by && (
                                <p className="text-xs text-slate-500">
                                    Discount approved by{' '}
                                    {sale.discount_approved_by}
                                </p>
                            )}
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader title="Customer" />
                        <CardBody className="text-sm">
                            {sale.customer ? (
                                <>
                                    <p className="font-medium">
                                        {sale.customer.name}
                                    </p>
                                    <p className="text-slate-500">
                                        {sale.customer.code}
                                    </p>
                                    {sale.customer.phone && (
                                        <p className="text-slate-500">
                                            {sale.customer.phone}
                                        </p>
                                    )}
                                    {sale.customer.address && (
                                        <p className="text-slate-500">
                                            {sale.customer.address}
                                        </p>
                                    )}
                                </>
                            ) : (
                                <p className="text-slate-500">
                                    Walk-in customer
                                </p>
                            )}
                            {sale.reference_number && (
                                <p className="mt-2 text-slate-500">
                                    Ref: {sale.reference_number}
                                </p>
                            )}
                            {sale.notes && (
                                <p className="mt-2 text-slate-500">
                                    {sale.notes}
                                </p>
                            )}
                        </CardBody>
                    </Card>

                    {deliveries.length > 0 && (
                        <Card>
                            <CardHeader title="Deliveries" />
                            <ul className="divide-y divide-slate-100 text-sm">
                                {deliveries.map((delivery) => (
                                    <li
                                        key={delivery.id}
                                        className="flex items-center justify-between px-5 py-2.5"
                                    >
                                        <Link
                                            href={showDelivery.url(delivery.id)}
                                            className="font-medium text-primary hover:underline"
                                        >
                                            {delivery.number}
                                        </Link>
                                        <span className="text-slate-500">
                                            {delivery.status_label}
                                            {delivery.trip &&
                                                ` · ${delivery.trip}`}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}

                    {dateChangeRequests.length > 0 && (
                        <Card>
                            <CardHeader title="Date changes" />
                            <ul className="divide-y divide-slate-100">
                                {dateChangeRequests.map((dateChange) => (
                                    <li
                                        key={dateChange.id}
                                        className="flex flex-col gap-1 px-5 py-3 text-sm"
                                    >
                                        <div className="flex items-center justify-between">
                                            <span className="font-medium">
                                                To {dateChange.requested_date}
                                            </span>
                                            <Badge
                                                tone={
                                                    voidTones[dateChange.status]
                                                }
                                            >
                                                {dateChange.status_label}
                                            </Badge>
                                        </div>
                                        <p className="text-slate-600">
                                            {dateChange.reason}
                                        </p>
                                        <p className="text-xs text-slate-500">
                                            Asked by {dateChange.requested_by};
                                            was{' '}
                                            {formatDateTime(
                                                dateChange.current_sold_at,
                                            )}
                                        </p>
                                        {dateChange.reviewed_by && (
                                            <p className="text-xs text-slate-500">
                                                {dateChange.reviewed_by}
                                                {dateChange.review_notes
                                                    ? `: ${dateChange.review_notes}`
                                                    : ''}
                                            </p>
                                        )}
                                        {can.approveDateChange &&
                                            dateChange.status === 'pending' && (
                                                <div className="mt-1 flex gap-2">
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            reviewDateChange(
                                                                dateChange.id,
                                                                true,
                                                            )
                                                        }
                                                    >
                                                        Approve
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            reviewDateChange(
                                                                dateChange.id,
                                                                false,
                                                            )
                                                        }
                                                    >
                                                        Reject
                                                    </Button>
                                                </div>
                                            )}
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}

                    {voidRequests.length > 0 && (
                        <Card>
                            <CardHeader title="Void requests" />
                            <ul className="divide-y divide-slate-100">
                                {voidRequests.map((voidRequest) => (
                                    <li
                                        key={voidRequest.id}
                                        className="flex flex-col gap-1 px-5 py-3 text-sm"
                                    >
                                        <div className="flex items-center justify-between">
                                            <span className="font-medium">
                                                {voidRequest.requested_by}
                                            </span>
                                            <Badge
                                                tone={
                                                    voidTones[
                                                        voidRequest.status
                                                    ]
                                                }
                                            >
                                                {voidRequest.status_label}
                                            </Badge>
                                        </div>
                                        <p className="text-slate-600">
                                            {voidRequest.reason}
                                        </p>
                                        {voidRequest.reviewed_by && (
                                            <p className="text-xs text-slate-500">
                                                {voidRequest.reviewed_by}
                                                {voidRequest.review_notes
                                                    ? `: ${voidRequest.review_notes}`
                                                    : ''}
                                            </p>
                                        )}
                                        {can.approveVoid &&
                                            voidRequest.status ===
                                                'pending' && (
                                                <div className="mt-1 flex gap-2">
                                                    <Button
                                                        size="sm"
                                                        variant="danger"
                                                        onClick={() =>
                                                            review(
                                                                voidRequest.id,
                                                                true,
                                                            )
                                                        }
                                                    >
                                                        Approve void
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            review(
                                                                voidRequest.id,
                                                                false,
                                                            )
                                                        }
                                                    >
                                                        Reject
                                                    </Button>
                                                </div>
                                            )}
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}
                </div>
            </div>

            {dialog === 'pay' && (
                <PaymentDialog
                    key={dialogKey}
                    sale={sale}
                    methods={paymentMethods}
                    open
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'return' && (
                <ReturnDialog
                    key={dialogKey}
                    sale={sale}
                    items={items}
                    modes={refundModes}
                    open
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'date' && (
                <DateChangeDialog
                    key={dialogKey}
                    sale={sale}
                    open
                    onClose={() => setDialog(null)}
                />
            )}
            {dialog === 'void' && (
                <VoidDialog
                    key={dialogKey}
                    sale={sale}
                    open
                    onClose={() => setDialog(null)}
                />
            )}
        </>
    );
}
