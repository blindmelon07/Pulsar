import { useForm } from '@inertiajs/react';
import { PackageCheck } from 'lucide-react';
import type { FormEvent } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Input, Textarea } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatMoney, formatQuantity } from '@/lib/format';
import { fromCents, toCents } from '@/lib/pricing';
import { show } from '@/routes/purchase-orders';
import { store } from '@/routes/purchase-orders/receipts';

type Item = {
    id: number;
    sku: string;
    name: string;
    unit_name: string;
    ordered: number;
    received: number;
    remaining: number;
    unit_cost: string;
};

export default function ReceiveGoods({
    order,
    items,
}: {
    order: {
        id: number;
        number: string;
        supplier: string;
        warehouse: string;
        shipping_fee: string;
        is_first_receipt: boolean;
    };
    items: Item[];
}) {
    const { data, setData, post, processing, errors } = useForm({
        received_date: new Date().toISOString().slice(0, 10),
        supplier_invoice_number: '',
        supplier_invoice_date: '',
        notes: '',
        items: items.map((item) => ({
            purchase_order_item_id: item.id,
            quantity: String(item.remaining),
            unit_cost: item.unit_cost,
        })),
    });
    const errorMap = errors as Record<string, string | undefined>;
    const goods = data.items.reduce(
        (sum, line) =>
            sum +
            Math.round(toCents(line.unit_cost) * Number(line.quantity || 0)),
        0,
    );
    const shipping = order.is_first_receipt ? toCents(order.shipping_fee) : 0;

    function setLine(
        index: number,
        changes: Partial<(typeof data.items)[number]>,
    ) {
        setData(
            'items',
            data.items.map((line, position) =>
                position === index ? { ...line, ...changes } : line,
            ),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        post(store.url(order.id));
    }

    return (
        <>
            <PageHeader
                title={`Receive goods for ${order.number}`}
                description={`${order.supplier} → ${order.warehouse}. Enter what actually arrived; leave 0 for items not in this delivery.`}
                backHref={show.url(order.id)}
            />
            <form onSubmit={submit} className="flex flex-col gap-6">
                <Card>
                    <CardBody className="grid gap-4 md:grid-cols-3">
                        <Field
                            label="Date received"
                            error={errorMap.received_date}
                            required
                        >
                            <Input
                                type="date"
                                value={data.received_date}
                                onChange={(e) =>
                                    setData('received_date', e.target.value)
                                }
                            />
                        </Field>
                        <Field
                            label="Supplier invoice (SI) no."
                            error={errorMap.supplier_invoice_number}
                        >
                            <Input
                                value={data.supplier_invoice_number}
                                onChange={(e) =>
                                    setData(
                                        'supplier_invoice_number',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                        <Field
                            label="Invoice date"
                            error={errorMap.supplier_invoice_date}
                        >
                            <Input
                                type="date"
                                value={data.supplier_invoice_date}
                                onChange={(e) =>
                                    setData(
                                        'supplier_invoice_date',
                                        e.target.value,
                                    )
                                }
                            />
                        </Field>
                    </CardBody>
                </Card>

                <Card>
                    <CardHeader
                        title="Items in this delivery"
                        description="Changing the unit cost here updates the product cost and the supplier's price."
                    />
                    {(errorMap.items || errorMap.order) && (
                        <p className="mx-5 mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">
                            {errorMap.items ?? errorMap.order}
                        </p>
                    )}
                    <Table>
                        <THead>
                            <tr>
                                <TH>Product</TH>
                                <TH className="text-right">Ordered</TH>
                                <TH className="text-right">Already received</TH>
                                <TH className="w-36">Receiving now</TH>
                                <TH className="w-36">Unit cost</TH>
                                <TH className="text-right">Amount</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {items.map((item, index) => {
                                const line = data.items[index];
                                const lineError =
                                    errorMap[`items.${index}.quantity`] ??
                                    errorMap[`items.${index}.unit_cost`];

                                return (
                                    <TR key={item.id}>
                                        <TD>
                                            <span className="font-medium text-slate-900">
                                                {item.name}
                                            </span>
                                            <p className="text-xs text-slate-500">
                                                {item.sku}
                                            </p>
                                            {lineError && (
                                                <p className="text-xs text-red-600">
                                                    {lineError}
                                                </p>
                                            )}
                                        </TD>
                                        <TD className="text-right whitespace-nowrap tabular-nums">
                                            {formatQuantity(item.ordered)}{' '}
                                            {item.unit_name}
                                        </TD>
                                        <TD className="text-right tabular-nums">
                                            {formatQuantity(item.received)}
                                        </TD>
                                        <TD>
                                            <Input
                                                aria-label={`Quantity received of ${item.name}`}
                                                type="number"
                                                min="0"
                                                max={item.remaining}
                                                step="any"
                                                className="h-9"
                                                value={line.quantity}
                                                onChange={(e) =>
                                                    setLine(index, {
                                                        quantity:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </TD>
                                        <TD>
                                            <Input
                                                aria-label={`Unit cost of ${item.name}`}
                                                type="number"
                                                min="0"
                                                step="0.01"
                                                className="h-9"
                                                value={line.unit_cost}
                                                onChange={(e) =>
                                                    setLine(index, {
                                                        unit_cost:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </TD>
                                        <TD className="text-right font-medium tabular-nums">
                                            {formatMoney(
                                                fromCents(
                                                    Math.round(
                                                        toCents(
                                                            line.unit_cost,
                                                        ) *
                                                            Number(
                                                                line.quantity ||
                                                                    0,
                                                            ),
                                                    ),
                                                ),
                                            )}
                                        </TD>
                                    </TR>
                                );
                            })}
                        </TBody>
                    </Table>
                    <div className="flex flex-col items-end gap-1 border-t border-slate-100 p-4 text-sm">
                        <p>
                            Goods{' '}
                            <span className="ml-2 font-medium tabular-nums">
                                {formatMoney(fromCents(goods))}
                            </span>
                        </p>
                        {shipping > 0 && (
                            <p>
                                Shipping (first delivery){' '}
                                <span className="ml-2 font-medium tabular-nums">
                                    {formatMoney(fromCents(shipping))}
                                </span>
                            </p>
                        )}
                        <p className="text-base font-semibold">
                            Added to payable{' '}
                            <span className="ml-2 tabular-nums">
                                {formatMoney(fromCents(goods + shipping))}
                            </span>
                        </p>
                    </div>
                </Card>

                <Card>
                    <CardBody className="flex flex-col gap-4 sm:flex-row sm:items-end">
                        <Field label="Notes" className="flex-1">
                            <Textarea
                                rows={2}
                                value={data.notes}
                                onChange={(e) =>
                                    setData('notes', e.target.value)
                                }
                            />
                        </Field>
                        <Button type="submit" disabled={processing}>
                            <PackageCheck />
                            Post receipt
                        </Button>
                    </CardBody>
                </Card>
            </form>
        </>
    );
}
