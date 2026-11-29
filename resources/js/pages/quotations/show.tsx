import { Link, router, useForm } from '@inertiajs/react';
import { Check, CreditCard, Pencil, ShoppingCart, X } from 'lucide-react';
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
import { approve, convert, edit, index, reject } from '@/routes/quotations';
import { store as storePayment } from '@/routes/quotations/payments';
import { show as showSale } from '@/routes/sales';
import type { IdName, Option } from '@/types';

type Quotation = {
    id: number;
    number: string;
    status: string;
    status_label: string;
    customer: {
        id: number;
        code: string;
        name: string;
        phone: string | null;
        address: string | null;
    };
    prepared_by: string | null;
    approved_by: string | null;
    approved_at: string | null;
    sale: { id: number; number: string } | null;
    valid_until: string | null;
    subtotal: string;
    discount_total: string;
    delivery_fee: string;
    total: string;
    down_payment: string;
    remaining: string;
    notes: string | null;
    created_at: string | null;
    items: {
        id: number;
        sku: string;
        name: string;
        unit_name: string;
        quantity: number;
        unit_price: string;
        discount_amount: string;
        line_total: string;
    }[];
};

const tones: Record<string, BadgeTone> = {
    draft: 'amber',
    approved: 'blue',
    rejected: 'red',
    converted: 'green',
};

export default function QuotationShow({
    quotation,
    payments,
    warehouses,
    paymentMethods,
    can,
}: {
    quotation: Quotation;
    payments: {
        id: number;
        method: string;
        amount: string;
        reference: string | null;
        user: string;
        paid_at: string;
    }[];
    warehouses: IdName[];
    paymentMethods: Option[];
    can: {
        edit: boolean;
        approve: boolean;
        collect: boolean;
        convert: boolean;
    };
}) {
    const [dialog, setDialog] = useState<'pay' | 'convert' | null>(null);
    const paymentForm = useForm({ method: 'cash', amount: '', reference: '' });
    const convertForm = useForm({ warehouse_id: warehouses[0]?.id ?? '' });
    const convertErrors = convertForm.errors as Record<
        string,
        string | undefined
    >;

    function submitPayment(event: FormEvent) {
        event.preventDefault();
        paymentForm.post(storePayment.url(quotation.id), {
            preserveScroll: true,
            onSuccess: () => {
                paymentForm.reset();
                setDialog(null);
            },
        });
    }

    function submitConvert(event: FormEvent) {
        event.preventDefault();
        convertForm.post(convert.url(quotation.id));
    }

    return (
        <>
            <PageHeader
                title={`Quotation ${quotation.number}`}
                description={`${quotation.customer.name} · prepared by ${quotation.prepared_by ?? '—'} · ${formatDateTime(quotation.created_at)}`}
                backHref={index.url()}
                actions={
                    <>
                        <Badge tone={tones[quotation.status]}>
                            {quotation.status_label}
                        </Badge>
                        {can.edit && (
                            <Link
                                href={edit.url(quotation.id)}
                                className={buttonClasses('outline')}
                            >
                                <Pencil />
                                Edit
                            </Link>
                        )}
                        {can.approve && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        router.post(
                                            reject.url(quotation.id),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <X />
                                    Reject
                                </Button>
                                <Button
                                    onClick={() =>
                                        router.post(
                                            approve.url(quotation.id),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    <Check />
                                    Approve
                                </Button>
                            </>
                        )}
                        {can.collect && (
                            <Button
                                variant="outline"
                                onClick={() => setDialog('pay')}
                            >
                                <CreditCard />
                                Down payment
                            </Button>
                        )}
                        {can.convert && (
                            <Button onClick={() => setDialog('convert')}>
                                <ShoppingCart />
                                Convert to sale
                            </Button>
                        )}
                        {quotation.sale && (
                            <Link
                                href={showSale.url(quotation.sale.id)}
                                className={buttonClasses()}
                            >
                                View sale {quotation.sale.number}
                            </Link>
                        )}
                    </>
                }
            />

            <div className="grid gap-6 lg:grid-cols-3">
                <Card className="lg:col-span-2">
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
                            {quotation.items.map((item) => (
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

                <div className="flex flex-col gap-6">
                    <Card>
                        <CardBody className="flex flex-col gap-2 text-sm">
                            <div className="flex justify-between">
                                <span className="text-slate-500">Subtotal</span>
                                <span className="tabular-nums">
                                    {formatMoney(quotation.subtotal)}
                                </span>
                            </div>
                            {Number(quotation.discount_total) > 0 && (
                                <div className="flex justify-between text-emerald-700">
                                    <span>Discounts</span>
                                    <span className="tabular-nums">
                                        −{formatMoney(quotation.discount_total)}
                                    </span>
                                </div>
                            )}
                            {Number(quotation.delivery_fee) > 0 && (
                                <div className="flex justify-between">
                                    <span className="text-slate-500">
                                        Delivery
                                    </span>
                                    <span className="tabular-nums">
                                        {formatMoney(quotation.delivery_fee)}
                                    </span>
                                </div>
                            )}
                            <div className="flex justify-between border-t border-slate-100 pt-2 text-base font-semibold">
                                <span>Total</span>
                                <span className="tabular-nums">
                                    {formatMoney(quotation.total)}
                                </span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-slate-500">
                                    Down payment
                                </span>
                                <span className="tabular-nums">
                                    {formatMoney(quotation.down_payment)}
                                </span>
                            </div>
                            <div className="flex justify-between font-medium">
                                <span>Remaining</span>
                                <span className="tabular-nums">
                                    {formatMoney(quotation.remaining)}
                                </span>
                            </div>
                            {quotation.valid_until && (
                                <p className="text-xs text-slate-500">
                                    Valid until {quotation.valid_until}
                                </p>
                            )}
                            {quotation.approved_by && (
                                <p className="text-xs text-slate-500">
                                    {quotation.status === 'rejected'
                                        ? 'Rejected'
                                        : 'Approved'}{' '}
                                    by {quotation.approved_by} ·{' '}
                                    {formatDateTime(quotation.approved_at)}
                                </p>
                            )}
                        </CardBody>
                    </Card>
                    <Card>
                        <CardHeader title="Customer" />
                        <CardBody className="text-sm">
                            <p className="font-medium">
                                {quotation.customer.name}
                            </p>
                            <p className="text-slate-500">
                                {quotation.customer.code}
                            </p>
                            {quotation.customer.phone && (
                                <p className="text-slate-500">
                                    {quotation.customer.phone}
                                </p>
                            )}
                            {quotation.notes && (
                                <p className="mt-3 whitespace-pre-line text-slate-600">
                                    {quotation.notes}
                                </p>
                            )}
                        </CardBody>
                    </Card>
                    {payments.length > 0 && (
                        <Card>
                            <CardHeader title="Down payments" />
                            <ul className="divide-y divide-slate-100 text-sm">
                                {payments.map((payment) => (
                                    <li
                                        key={payment.id}
                                        className="flex justify-between px-5 py-2.5"
                                    >
                                        <span>
                                            {payment.method}
                                            {payment.reference && (
                                                <span className="text-slate-500">
                                                    {' '}
                                                    · {payment.reference}
                                                </span>
                                            )}
                                            <span className="block text-xs text-slate-500">
                                                {payment.user} ·{' '}
                                                {formatDateTime(
                                                    payment.paid_at,
                                                )}
                                            </span>
                                        </span>
                                        <span className="tabular-nums">
                                            {formatMoney(payment.amount)}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}
                </div>
            </div>

            <Dialog
                open={dialog === 'pay'}
                onClose={() => setDialog(null)}
                title="Record down payment"
                description={`Remaining ${formatMoney(quotation.remaining)}`}
            >
                <form onSubmit={submitPayment} className="flex flex-col gap-4">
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
                    <Field label="Amount" error={paymentForm.errors.amount}>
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
                    {paymentForm.data.method !== 'cash' && (
                        <Field
                            label="Reference no."
                            error={paymentForm.errors.reference}
                        >
                            <Input
                                value={paymentForm.data.reference}
                                onChange={(e) =>
                                    paymentForm.setData(
                                        'reference',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                    )}
                    <div className="flex justify-end gap-2">
                        <Button
                            variant="outline"
                            onClick={() => setDialog(null)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={paymentForm.processing}>
                            Record
                        </Button>
                    </div>
                </form>
            </Dialog>

            <Dialog
                open={dialog === 'convert'}
                onClose={() => setDialog(null)}
                title="Convert to sale"
                description="Creates an invoice at the quoted prices and takes the stock out. Down payments carry over; the rest is charged to the customer."
            >
                <form onSubmit={submitConvert} className="flex flex-col gap-4">
                    <Field
                        label="Take stock from"
                        error={convertErrors.warehouse_id}
                    >
                        <Select
                            value={convertForm.data.warehouse_id}
                            onChange={(e) =>
                                convertForm.setData(
                                    'warehouse_id',
                                    Number(e.target.value),
                                )
                            }
                        >
                            {warehouses.map((warehouse) => (
                                <option key={warehouse.id} value={warehouse.id}>
                                    {warehouse.name}
                                </option>
                            ))}
                        </Select>
                    </Field>
                    {Object.entries(convertErrors)
                        .filter(([key]) => key !== 'warehouse_id')
                        .map(([key, message]) => (
                            <p key={key} className="text-sm text-red-600">
                                {message}
                            </p>
                        ))}
                    <div className="flex justify-end gap-2">
                        <Button
                            variant="outline"
                            onClick={() => setDialog(null)}
                        >
                            Cancel
                        </Button>
                        <Button type="submit" disabled={convertForm.processing}>
                            Create sale
                        </Button>
                    </div>
                </form>
            </Dialog>
        </>
    );
}
