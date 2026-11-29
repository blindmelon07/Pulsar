import { Link, router, useForm } from '@inertiajs/react';
import { CreditCard, PackageCheck, Pencil, Send, X } from 'lucide-react';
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
import { formatMoney, formatQuantity } from '@/lib/format';
import { cancel, edit, index, place } from '@/routes/purchase-orders';
import { store as storePayment } from '@/routes/purchase-orders/payments';
import { create as receive } from '@/routes/purchase-orders/receipts';
import { statement as supplierStatement } from '@/routes/suppliers';
import type { Option } from '@/types';

type Order = {
    id: number;
    number: string;
    status: string;
    status_label: string;
    supplier: {
        id: number;
        code: string;
        name: string;
        contact_person: string | null;
        phone: string | null;
        payment_terms_days: number;
    };
    warehouse: string;
    prepared_by: string;
    order_date: string;
    expected_date: string | null;
    subtotal: string;
    shipping_fee: string;
    total: string;
    received_total: string;
    amount_paid: string;
    balance: string;
    due_date: string | null;
    notes: string | null;
};

type Item = {
    id: number;
    sku: string;
    name: string;
    unit_name: string;
    quantity: number;
    received_quantity: number;
    unit_cost: string;
    line_total: string;
};
type Receipt = {
    id: number;
    number: string;
    received_date: string;
    supplier_invoice_number: string | null;
    supplier_invoice_date: string | null;
    shipping_fee: string;
    total: string;
    user: string;
};
type Payment = {
    id: number;
    number: string;
    method: string;
    amount: string;
    reference: string | null;
    paid_date: string;
    notes: string | null;
    user: string;
};

const statusTones: Record<string, BadgeTone> = {
    draft: 'gray',
    ordered: 'blue',
    partially_received: 'amber',
    received: 'green',
    cancelled: 'red',
};

export default function PurchaseOrderShow({
    order,
    items,
    receipts,
    payments,
    paymentMethods,
    can,
}: {
    order: Order;
    items: Item[];
    receipts: Receipt[];
    payments: Payment[];
    paymentMethods: Option[];
    can: {
        edit: boolean;
        place: boolean;
        cancel: boolean;
        receive: boolean;
        pay: boolean;
    };
}) {
    const [paying, setPaying] = useState(false);
    const remainingToPay =
        Math.max(Number(order.total), Number(order.received_total)) -
        Number(order.amount_paid);
    const paymentForm = useForm({
        method: 'bank_transfer',
        amount: Number(order.balance) > 0 ? order.balance : '',
        reference: '',
        paid_date: new Date().toISOString().slice(0, 10),
        notes: '',
    });
    const errorMap = paymentForm.errors as Record<string, string | undefined>;

    function submitPayment(event: FormEvent) {
        event.preventDefault();
        paymentForm.post(storePayment.url(order.id), {
            preserveScroll: true,
            onSuccess: () => {
                paymentForm.reset();
                setPaying(false);
            },
        });
    }

    return (
        <>
            <PageHeader
                title={`Purchase order ${order.number}`}
                description={`${order.supplier.name} · ordered ${order.order_date} · deliver to ${order.warehouse}`}
                backHref={index.url()}
                actions={
                    <>
                        <Badge tone={statusTones[order.status]}>
                            {order.status_label}
                        </Badge>
                        {can.edit && (
                            <Link
                                href={edit.url(order.id)}
                                className={buttonClasses('outline')}
                            >
                                <Pencil />
                                Edit
                            </Link>
                        )}
                        {can.cancel && (
                            <Button
                                variant="outline"
                                onClick={() =>
                                    window.confirm(
                                        'Cancel this purchase order?',
                                    ) &&
                                    router.post(
                                        cancel.url(order.id),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <X />
                                Cancel order
                            </Button>
                        )}
                        {can.place && (
                            <Button
                                onClick={() =>
                                    router.post(
                                        place.url(order.id),
                                        {},
                                        { preserveScroll: true },
                                    )
                                }
                            >
                                <Send />
                                Place order
                            </Button>
                        )}
                        {can.receive && (
                            <Link
                                href={receive.url(order.id)}
                                className={buttonClasses()}
                            >
                                <PackageCheck />
                                Receive goods
                            </Link>
                        )}
                        {can.pay && remainingToPay > 0 && (
                            <Button
                                variant="outline"
                                onClick={() => setPaying(true)}
                            >
                                <CreditCard />
                                Pay supplier
                            </Button>
                        )}
                    </>
                }
            />

            <div className="grid gap-6 lg:grid-cols-3">
                <div className="flex flex-col gap-6 lg:col-span-2">
                    <Card>
                        <CardHeader title="Items" />
                        <Table>
                            <THead>
                                <tr>
                                    <TH>Product</TH>
                                    <TH className="text-right">Ordered</TH>
                                    <TH className="text-right">Received</TH>
                                    <TH className="text-right">Unit cost</TH>
                                    <TH className="text-right">Total</TH>
                                </tr>
                            </THead>
                            <TBody>
                                {items.map((item) => {
                                    const complete =
                                        item.received_quantity >= item.quantity;

                                    return (
                                        <TR key={item.id}>
                                            <TD>
                                                <span className="font-medium text-slate-900">
                                                    {item.name}
                                                </span>
                                                <p className="text-xs text-slate-500">
                                                    {item.sku}
                                                </p>
                                            </TD>
                                            <TD className="text-right whitespace-nowrap tabular-nums">
                                                {formatQuantity(item.quantity)}{' '}
                                                {item.unit_name}
                                            </TD>
                                            <TD className="text-right whitespace-nowrap tabular-nums">
                                                <Badge
                                                    tone={
                                                        complete
                                                            ? 'green'
                                                            : item.received_quantity >
                                                                0
                                                              ? 'amber'
                                                              : 'gray'
                                                    }
                                                >
                                                    {formatQuantity(
                                                        item.received_quantity,
                                                    )}{' '}
                                                    /{' '}
                                                    {formatQuantity(
                                                        item.quantity,
                                                    )}
                                                </Badge>
                                            </TD>
                                            <TD className="text-right tabular-nums">
                                                {formatMoney(item.unit_cost)}
                                            </TD>
                                            <TD className="text-right font-medium tabular-nums">
                                                {formatMoney(item.line_total)}
                                            </TD>
                                        </TR>
                                    );
                                })}
                            </TBody>
                        </Table>
                    </Card>

                    <Card>
                        <CardHeader title="Deliveries received" />
                        {receipts.length === 0 ? (
                            <p className="p-5 text-sm text-slate-500">
                                Nothing received yet.
                            </p>
                        ) : (
                            <Table>
                                <THead>
                                    <tr>
                                        <TH>Receipt</TH>
                                        <TH>Date</TH>
                                        <TH>Supplier invoice (SI)</TH>
                                        <TH>By</TH>
                                        <TH className="text-right">Amount</TH>
                                    </tr>
                                </THead>
                                <TBody>
                                    {receipts.map((receipt) => (
                                        <TR key={receipt.id}>
                                            <TD className="font-medium text-slate-900">
                                                {receipt.number}
                                            </TD>
                                            <TD>{receipt.received_date}</TD>
                                            <TD>
                                                {receipt.supplier_invoice_number ??
                                                    '—'}
                                                {receipt.supplier_invoice_date && (
                                                    <p className="text-xs text-slate-500">
                                                        {
                                                            receipt.supplier_invoice_date
                                                        }
                                                    </p>
                                                )}
                                            </TD>
                                            <TD>{receipt.user}</TD>
                                            <TD className="text-right tabular-nums">
                                                {formatMoney(receipt.total)}
                                                {Number(receipt.shipping_fee) >
                                                    0 && (
                                                    <p className="text-xs text-slate-500">
                                                        incl.{' '}
                                                        {formatMoney(
                                                            receipt.shipping_fee,
                                                        )}{' '}
                                                        shipping
                                                    </p>
                                                )}
                                            </TD>
                                        </TR>
                                    ))}
                                </TBody>
                            </Table>
                        )}
                    </Card>

                    <Card>
                        <CardHeader title="Payments to supplier" />
                        {payments.length === 0 ? (
                            <p className="p-5 text-sm text-slate-500">
                                No payments yet.
                            </p>
                        ) : (
                            <Table>
                                <THead>
                                    <tr>
                                        <TH>Payment</TH>
                                        <TH>Date</TH>
                                        <TH>Method</TH>
                                        <TH>By</TH>
                                        <TH className="text-right">Amount</TH>
                                    </tr>
                                </THead>
                                <TBody>
                                    {payments.map((payment) => (
                                        <TR key={payment.id}>
                                            <TD className="font-medium text-slate-900">
                                                {payment.number}
                                            </TD>
                                            <TD>{payment.paid_date}</TD>
                                            <TD>
                                                {payment.method}
                                                {payment.reference && (
                                                    <p className="text-xs text-slate-500">
                                                        {payment.reference}
                                                    </p>
                                                )}
                                            </TD>
                                            <TD>{payment.user}</TD>
                                            <TD className="text-right tabular-nums">
                                                {formatMoney(payment.amount)}
                                            </TD>
                                        </TR>
                                    ))}
                                </TBody>
                            </Table>
                        )}
                    </Card>
                </div>

                <div className="flex flex-col gap-6">
                    <Card>
                        <CardBody className="flex flex-col gap-2 text-sm">
                            <div className="flex justify-between">
                                <span className="text-slate-500">
                                    Items ordered
                                </span>
                                <span className="tabular-nums">
                                    {formatMoney(order.subtotal)}
                                </span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-slate-500">Shipping</span>
                                <span className="tabular-nums">
                                    {formatMoney(order.shipping_fee)}
                                </span>
                            </div>
                            <div className="flex justify-between border-t border-slate-100 pt-2 font-semibold">
                                <span>Order total</span>
                                <span className="tabular-nums">
                                    {formatMoney(order.total)}
                                </span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-slate-500">
                                    Received (owed)
                                </span>
                                <span className="tabular-nums">
                                    {formatMoney(order.received_total)}
                                </span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-slate-500">Paid</span>
                                <span className="tabular-nums">
                                    {formatMoney(order.amount_paid)}
                                </span>
                            </div>
                            <div className="flex justify-between border-t border-slate-100 pt-2 font-semibold">
                                <span>
                                    {Number(order.balance) < 0
                                        ? 'Advance paid'
                                        : 'Balance'}
                                </span>
                                <span className="tabular-nums">
                                    {formatMoney(
                                        Math.abs(Number(order.balance)),
                                    )}
                                </span>
                            </div>
                            {order.due_date && Number(order.balance) > 0 && (
                                <p className="text-xs text-amber-700">
                                    Due {order.due_date}
                                </p>
                            )}
                        </CardBody>
                    </Card>
                    <Card>
                        <CardHeader title="Supplier" />
                        <CardBody className="text-sm">
                            <p className="font-medium">{order.supplier.name}</p>
                            <p className="text-slate-500">
                                {order.supplier.code}
                            </p>
                            {order.supplier.contact_person && (
                                <p className="text-slate-500">
                                    {order.supplier.contact_person}
                                </p>
                            )}
                            {order.supplier.phone && (
                                <p className="text-slate-500">
                                    {order.supplier.phone}
                                </p>
                            )}
                            <p className="text-slate-500">
                                {order.supplier.payment_terms_days > 0
                                    ? `${order.supplier.payment_terms_days}-day terms`
                                    : 'Cash terms'}
                            </p>
                            <Link
                                href={supplierStatement.url(order.supplier.id)}
                                className="mt-2 inline-block text-primary hover:underline"
                            >
                                Statement of account
                            </Link>
                            {order.notes && (
                                <p className="mt-3 whitespace-pre-line text-slate-600">
                                    {order.notes}
                                </p>
                            )}
                            <p className="mt-3 text-xs text-slate-500">
                                Prepared by {order.prepared_by}
                            </p>
                        </CardBody>
                    </Card>
                </div>
            </div>

            <Dialog
                open={paying}
                onClose={() => setPaying(false)}
                title="Pay supplier"
                description={`Up to ${formatMoney(remainingToPay)} can still be paid on this order.`}
            >
                <form
                    onSubmit={submitPayment}
                    className="grid gap-4 sm:grid-cols-2"
                >
                    <Field label="Method">
                        <Select
                            value={paymentForm.data.method}
                            onChange={(e) =>
                                paymentForm.setData('method', e.target.value)
                            }
                        >
                            {paymentMethods.map((method) => (
                                <option key={method.value} value={method.value}>
                                    {method.label}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    <Field label="Amount" error={errorMap.amount}>
                        <Input
                            type="number"
                            min="0"
                            step="0.01"
                            value={paymentForm.data.amount}
                            onChange={(e) =>
                                paymentForm.setData('amount', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Date paid" error={errorMap.paid_date}>
                        <Input
                            type="date"
                            value={paymentForm.data.paid_date}
                            onChange={(e) =>
                                paymentForm.setData('paid_date', e.target.value)
                            }
                        />
                    </Field>
                    <Field label="Reference" error={errorMap.reference}>
                        <Input
                            value={paymentForm.data.reference}
                            onChange={(e) =>
                                paymentForm.setData('reference', e.target.value)
                            }
                            placeholder="Cheque / transfer no."
                        />
                    </Field>
                    <Field label="Notes" className="sm:col-span-2">
                        <Input
                            value={paymentForm.data.notes}
                            onChange={(e) =>
                                paymentForm.setData('notes', e.target.value)
                            }
                        />
                    </Field>
                    {errorMap.order && (
                        <p className="text-sm text-red-600 sm:col-span-2">
                            {errorMap.order}
                        </p>
                    )}
                    <div className="flex justify-end gap-2 sm:col-span-2">
                        <Button
                            variant="outline"
                            onClick={() => setPaying(false)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={paymentForm.processing}>
                            Record payment
                        </Button>
                    </div>
                </form>
            </Dialog>
        </>
    );
}
