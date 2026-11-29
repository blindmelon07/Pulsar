import { useForm } from '@inertiajs/react';
import { Save, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { PageHeader } from '@/components/page-header';
import type { PurchaseProduct } from '@/components/purchasing/purchase-product-search';
import { PurchaseProductSearch } from '@/components/purchasing/purchase-product-search';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Input, Select, Textarea } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';
import { fromCents, toCents } from '@/lib/pricing';
import { index, show, store, update } from '@/routes/purchase-orders';
import type { IdName } from '@/types';

type Line = {
    key: string;
    product: PurchaseProduct;
    product_unit_id: number | null;
    quantity: string;
    unit_cost: string;
};

type EditableOrder = {
    id: number;
    number: string;
    supplier_id: number;
    warehouse_id: number;
    order_date: string;
    expected_date: string | null;
    shipping_fee: string;
    notes: string | null;
    items: {
        product_unit_id: number | null;
        quantity: number;
        unit_cost: string;
        product: PurchaseProduct;
    }[];
};

type OrderForm = {
    supplier_id: number | '';
    warehouse_id: number | '';
    order_date: string;
    expected_date: string;
    shipping_fee: string;
    notes: string;
    lines: Line[];
};

let counter = 0;

function newKey(): string {
    counter += 1;

    return `line-${Date.now()}-${counter}`;
}

/** Last cost from the chosen supplier for this unit, else product cost × units per pack. */
function suggestedCost(
    product: PurchaseProduct,
    productUnitId: number | null,
): string {
    const last = product.last_costs.find(
        (price) => price.product_unit_id === productUnitId,
    );

    if (last) {
        return Number(last.unit_cost).toFixed(2);
    }

    const factor =
        product.units.find((unit) => unit.id === productUnitId)
            ?.conversion_factor ?? 1;

    return (Number(product.cost) * factor).toFixed(2);
}

export default function PurchaseOrderForm({
    order,
    suppliers,
    warehouses,
    defaults,
}: {
    order: EditableOrder | null;
    suppliers: (IdName & { payment_terms_days: number })[];
    warehouses: IdName[];
    defaults: { supplier_id: number | null };
}) {
    const form = useForm<OrderForm>({
        supplier_id: order?.supplier_id ?? defaults.supplier_id ?? '',
        warehouse_id: order?.warehouse_id ?? warehouses[0]?.id ?? '',
        order_date: order?.order_date ?? new Date().toISOString().slice(0, 10),
        expected_date: order?.expected_date ?? '',
        shipping_fee:
            order && Number(order.shipping_fee) > 0 ? order.shipping_fee : '',
        notes: order?.notes ?? '',
        lines: (order?.items ?? []).map((item) => ({
            key: newKey(),
            product: item.product,
            product_unit_id: item.product_unit_id,
            quantity: String(item.quantity),
            unit_cost: item.unit_cost,
        })),
    });
    const { data, setData, processing, errors, transform } = form;
    const errorMap = errors as Record<string, string | undefined>;

    const lineTotals = data.lines.map((line) =>
        Math.round(toCents(line.unit_cost) * Number(line.quantity || 0)),
    );
    const subtotal = lineTotals.reduce((sum, total) => sum + total, 0);
    const total = subtotal + toCents(data.shipping_fee);

    function addProduct(product: PurchaseProduct) {
        setData('lines', [
            ...data.lines,
            {
                key: newKey(),
                product,
                product_unit_id: null,
                quantity: '1',
                unit_cost: suggestedCost(product, null),
            },
        ]);
    }

    function setLine(key: string, changes: Partial<Line>) {
        setData(
            'lines',
            data.lines.map((line) =>
                line.key === key ? { ...line, ...changes } : line,
            ),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        transform((current) => ({
            supplier_id: current.supplier_id,
            warehouse_id: current.warehouse_id,
            order_date: current.order_date,
            expected_date: current.expected_date || null,
            shipping_fee: current.shipping_fee || 0,
            notes: current.notes || null,
            items: current.lines.map((line) => ({
                product_id: line.product.id,
                product_unit_id: line.product_unit_id,
                quantity: line.quantity,
                unit_cost: line.unit_cost,
            })),
        }));

        if (order) {
            form.put(update.url(order.id));
        } else {
            form.post(store.url());
        }
    }

    return (
        <>
            <PageHeader
                title={order ? `Edit ${order.number}` : 'New purchase order'}
                description="Saved as a draft. Place it once it is sent to the supplier."
                backHref={order ? show.url(order.id) : index.url()}
            />
            <form onSubmit={submit} className="grid gap-6 lg:grid-cols-3">
                <div className="flex flex-col gap-6 lg:col-span-2">
                    <Card>
                        <CardBody className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="Supplier"
                                htmlFor="supplier_id"
                                error={errorMap.supplier_id}
                                required
                            >
                                <Select
                                    id="supplier_id"
                                    value={data.supplier_id}
                                    onChange={(e) =>
                                        setData(
                                            'supplier_id',
                                            e.target.value
                                                ? Number(e.target.value)
                                                : '',
                                        )
                                    }
                                >
                                    <option value="">Choose a supplier…</option>
                                    {suppliers.map((supplier) => (
                                        <option
                                            key={supplier.id}
                                            value={supplier.id}
                                        >
                                            {supplier.name}
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                            <Field
                                label="Deliver to"
                                htmlFor="warehouse_id"
                                error={errorMap.warehouse_id}
                                required
                            >
                                <Select
                                    id="warehouse_id"
                                    value={data.warehouse_id}
                                    onChange={(e) =>
                                        setData(
                                            'warehouse_id',
                                            Number(e.target.value),
                                        )
                                    }
                                >
                                    {warehouses.map((warehouse) => (
                                        <option
                                            key={warehouse.id}
                                            value={warehouse.id}
                                        >
                                            {warehouse.name}
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                            <Field
                                label="Order date"
                                htmlFor="order_date"
                                error={errorMap.order_date}
                                required
                            >
                                <Input
                                    id="order_date"
                                    type="date"
                                    value={data.order_date}
                                    onChange={(e) =>
                                        setData('order_date', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Expected delivery"
                                htmlFor="expected_date"
                                error={errorMap.expected_date}
                            >
                                <Input
                                    id="expected_date"
                                    type="date"
                                    value={data.expected_date}
                                    onChange={(e) =>
                                        setData('expected_date', e.target.value)
                                    }
                                />
                            </Field>
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader
                            title="Items"
                            description="Order in pieces or in packs; cost is per the unit you order in."
                        />
                        <div className="border-b border-slate-100 p-4">
                            <PurchaseProductSearch
                                supplierId={data.supplier_id}
                                onPick={addProduct}
                            />
                        </div>
                        {data.lines.length === 0 ? (
                            <p className="p-5 text-sm text-slate-500">
                                Search above to add products.
                            </p>
                        ) : (
                            <ul className="divide-y divide-slate-100">
                                {data.lines.map((line, position) => (
                                    <li
                                        key={line.key}
                                        className="flex flex-wrap items-start gap-3 px-4 py-3"
                                    >
                                        <div className="min-w-40 flex-1">
                                            <p className="font-medium text-slate-900">
                                                {line.product.name}
                                            </p>
                                            <p className="text-xs text-slate-500">
                                                {line.product.sku}
                                            </p>
                                            {[
                                                errorMap[
                                                    `items.${position}.product_unit_id`
                                                ],
                                                errorMap[
                                                    `items.${position}.quantity`
                                                ],
                                                errorMap[
                                                    `items.${position}.unit_cost`
                                                ],
                                            ]
                                                .filter(Boolean)
                                                .map((message) => (
                                                    <p
                                                        key={message}
                                                        className="text-xs text-red-600"
                                                    >
                                                        {message}
                                                    </p>
                                                ))}
                                        </div>
                                        {line.product.units.length > 0 && (
                                            <Select
                                                aria-label="Unit"
                                                className="h-9 w-28"
                                                value={
                                                    line.product_unit_id ?? ''
                                                }
                                                onChange={(e) => {
                                                    const unitId = e.target
                                                        .value
                                                        ? Number(e.target.value)
                                                        : null;
                                                    setLine(line.key, {
                                                        product_unit_id: unitId,
                                                        unit_cost:
                                                            suggestedCost(
                                                                line.product,
                                                                unitId,
                                                            ),
                                                    });
                                                }}
                                            >
                                                <option value="">
                                                    {line.product.unit}
                                                </option>
                                                {line.product.units.map(
                                                    (unit) => (
                                                        <option
                                                            key={unit.id}
                                                            value={unit.id}
                                                        >
                                                            {unit.unit} (
                                                            {
                                                                unit.conversion_factor
                                                            }
                                                            )
                                                        </option>
                                                    ),
                                                )}
                                            </Select>
                                        )}
                                        <Input
                                            aria-label="Quantity"
                                            type="number"
                                            min="0"
                                            step="any"
                                            className="h-9 w-24"
                                            value={line.quantity}
                                            onChange={(e) =>
                                                setLine(line.key, {
                                                    quantity: e.target.value,
                                                })
                                            }
                                        />
                                        <Input
                                            aria-label="Unit cost"
                                            type="number"
                                            min="0"
                                            step="0.01"
                                            className="h-9 w-28"
                                            value={line.unit_cost}
                                            onChange={(e) =>
                                                setLine(line.key, {
                                                    unit_cost: e.target.value,
                                                })
                                            }
                                        />
                                        <span className="w-28 pt-2 text-right font-medium tabular-nums">
                                            {formatMoney(
                                                fromCents(lineTotals[position]),
                                            )}
                                        </span>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Remove line"
                                            className="text-slate-400 hover:text-red-600"
                                            onClick={() =>
                                                setData(
                                                    'lines',
                                                    data.lines.filter(
                                                        (other) =>
                                                            other.key !==
                                                            line.key,
                                                    ),
                                                )
                                            }
                                        >
                                            <Trash2 />
                                        </Button>
                                    </li>
                                ))}
                            </ul>
                        )}
                        {errorMap.items && (
                            <p className="px-5 pb-4 text-sm text-red-600">
                                {errorMap.items}
                            </p>
                        )}
                    </Card>
                </div>

                <Card className="self-start">
                    <CardBody className="flex flex-col gap-4">
                        <Field
                            label="Shipping / freight"
                            error={errorMap.shipping_fee}
                            hint="Added to what you owe on the first delivery."
                        >
                            <Input
                                type="number"
                                min="0"
                                step="0.01"
                                value={data.shipping_fee}
                                onChange={(e) =>
                                    setData('shipping_fee', e.target.value)
                                }
                            />
                        </Field>
                        <Field label="Notes" error={errorMap.notes}>
                            <Textarea
                                value={data.notes}
                                onChange={(e) =>
                                    setData('notes', e.target.value)
                                }
                            />
                        </Field>
                        <div className="flex flex-col gap-1.5 rounded-lg bg-slate-50 p-3 text-sm">
                            <div className="flex justify-between">
                                <span className="text-slate-500">Items</span>
                                <span className="tabular-nums">
                                    {formatMoney(fromCents(subtotal))}
                                </span>
                            </div>
                            <div className="flex justify-between">
                                <span className="text-slate-500">Shipping</span>
                                <span className="tabular-nums">
                                    {formatMoney(data.shipping_fee || 0)}
                                </span>
                            </div>
                            <div className="flex justify-between border-t border-slate-200 pt-2 text-base font-semibold">
                                <span>Total</span>
                                <span className="tabular-nums">
                                    {formatMoney(fromCents(total))}
                                </span>
                            </div>
                        </div>
                        {errorMap.order && (
                            <p className="text-sm text-red-600">
                                {errorMap.order}
                            </p>
                        )}
                        <Button type="submit" disabled={processing}>
                            <Save />
                            {order ? 'Save changes' : 'Save draft'}
                        </Button>
                    </CardBody>
                </Card>
            </form>
        </>
    );
}
