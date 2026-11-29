import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Input, Select } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatQuantity } from '@/lib/format';
import { index as stockIndex } from '@/routes/stock';
import { store } from '@/routes/stock-adjustments';
import type { IdName, Option } from '@/types';

type ProductOption = { id: number; sku: string; name: string; unit: string };

type Line = { product_id: number | ''; quantity: string };

type FormData = {
    warehouse_id: number | '';
    type: string;
    notes: string;
    items: Line[];
};

export default function StockAdjust({
    warehouses,
    products,
    onHand,
    types,
    defaults,
}: {
    warehouses: IdName[];
    products: ProductOption[];
    onHand: Record<string, number>;
    types: Option[];
    defaults: { warehouse_id: number | null; product_id: number | null };
}) {
    const { data, setData, post, processing, errors } = useForm<FormData>({
        warehouse_id: defaults.warehouse_id ?? warehouses[0]?.id ?? '',
        type: 'adjustment_in',
        notes: '',
        items: [{ product_id: defaults.product_id ?? '', quantity: '' }],
    });

    const fieldErrors = errors as Record<string, string | undefined>;
    const isOutbound = data.type === 'adjustment_out';
    const productsById = new Map(
        products.map((product) => [product.id, product]),
    );

    function currentQuantity(productId: number | ''): number {
        if (!productId || !data.warehouse_id) {
            return 0;
        }

        return onHand[`${data.warehouse_id}:${productId}`] ?? 0;
    }

    function setLine(position: number, changes: Partial<Line>) {
        setData(
            'items',
            data.items.map((line, index) =>
                index === position ? { ...line, ...changes } : line,
            ),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        post(store.url());
    }

    return (
        <>
            <PageHeader
                title="Adjust stock"
                description="Post opening balances and corrections. Every line is written to the stock ledger."
                backHref={stockIndex.url()}
            />

            <form onSubmit={submit} className="flex flex-col gap-6">
                <Card>
                    <CardBody className="grid gap-4 md:grid-cols-3">
                        <Field
                            label="Warehouse"
                            htmlFor="warehouse_id"
                            error={errors.warehouse_id}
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
                            label="Type"
                            htmlFor="type"
                            error={errors.type}
                            required
                        >
                            <Select
                                id="type"
                                value={data.type}
                                onChange={(e) =>
                                    setData('type', e.target.value)
                                }
                            >
                                {types.map((type) => (
                                    <option key={type.value} value={type.value}>
                                        {type.label}
                                    </option>
                                ))}
                            </Select>
                        </Field>
                        <Field
                            label="Reason"
                            htmlFor="notes"
                            error={errors.notes}
                            required
                        >
                            <Input
                                id="notes"
                                placeholder="e.g. Damaged in storage"
                                value={data.notes}
                                onChange={(e) =>
                                    setData('notes', e.target.value)
                                }
                            />
                        </Field>
                    </CardBody>
                </Card>

                <Card>
                    <CardHeader
                        title="Items"
                        description={
                            isOutbound
                                ? 'Quantities are removed from the warehouse.'
                                : 'Quantities are added to the warehouse.'
                        }
                        actions={
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() =>
                                    setData('items', [
                                        ...data.items,
                                        { product_id: '', quantity: '' },
                                    ])
                                }
                            >
                                <Plus />
                                Add line
                            </Button>
                        }
                    />
                    {errors.items && (
                        <p className="mx-5 mt-4 rounded-lg bg-red-50 p-3 text-sm text-red-700">
                            {errors.items}
                        </p>
                    )}
                    <Table>
                        <THead>
                            <tr>
                                <TH>Product</TH>
                                <TH className="w-36 text-right">On hand</TH>
                                <TH className="w-44">Quantity</TH>
                                <TH className="w-36 text-right">After</TH>
                                <TH className="w-14" />
                            </tr>
                        </THead>
                        <TBody>
                            {data.items.map((line, position) => {
                                const product = line.product_id
                                    ? productsById.get(line.product_id)
                                    : undefined;
                                const current = currentQuantity(
                                    line.product_id,
                                );
                                const quantity = Number(line.quantity) || 0;
                                const after = isOutbound
                                    ? current - quantity
                                    : current + quantity;

                                return (
                                    <TR key={position}>
                                        <TD>
                                            <Select
                                                aria-label="Product"
                                                value={line.product_id}
                                                onChange={(e) =>
                                                    setLine(position, {
                                                        product_id: e.target
                                                            .value
                                                            ? Number(
                                                                  e.target
                                                                      .value,
                                                              )
                                                            : '',
                                                    })
                                                }
                                                aria-invalid={
                                                    !!fieldErrors[
                                                        `items.${position}.product_id`
                                                    ]
                                                }
                                            >
                                                <option value="">
                                                    Choose a product…
                                                </option>
                                                {products.map((option) => (
                                                    <option
                                                        key={option.id}
                                                        value={option.id}
                                                    >
                                                        {option.name} (
                                                        {option.sku})
                                                    </option>
                                                ))}
                                            </Select>
                                            {fieldErrors[
                                                `items.${position}.product_id`
                                            ] && (
                                                <p className="mt-1 text-xs text-red-600">
                                                    {
                                                        fieldErrors[
                                                            `items.${position}.product_id`
                                                        ]
                                                    }
                                                </p>
                                            )}
                                        </TD>
                                        <TD className="text-right text-slate-500 tabular-nums">
                                            {product
                                                ? `${formatQuantity(current)} ${product.unit}`
                                                : '—'}
                                        </TD>
                                        <TD>
                                            <Input
                                                type="number"
                                                step="0.001"
                                                min="0"
                                                aria-label="Quantity"
                                                value={line.quantity}
                                                onChange={(e) =>
                                                    setLine(position, {
                                                        quantity:
                                                            e.target.value,
                                                    })
                                                }
                                                aria-invalid={
                                                    !!fieldErrors[
                                                        `items.${position}.quantity`
                                                    ]
                                                }
                                            />
                                            {fieldErrors[
                                                `items.${position}.quantity`
                                            ] && (
                                                <p className="mt-1 text-xs text-red-600">
                                                    {
                                                        fieldErrors[
                                                            `items.${position}.quantity`
                                                        ]
                                                    }
                                                </p>
                                            )}
                                        </TD>
                                        <TD
                                            className={
                                                after < 0
                                                    ? 'text-right font-medium text-red-600 tabular-nums'
                                                    : 'text-right font-medium tabular-nums'
                                            }
                                        >
                                            {product
                                                ? formatQuantity(after)
                                                : '—'}
                                        </TD>
                                        <TD>
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Remove line"
                                                disabled={
                                                    data.items.length === 1
                                                }
                                                className="text-slate-400 hover:text-red-600"
                                                onClick={() =>
                                                    setData(
                                                        'items',
                                                        data.items.filter(
                                                            (_, index) =>
                                                                index !==
                                                                position,
                                                        ),
                                                    )
                                                }
                                            >
                                                <Trash2 />
                                            </Button>
                                        </TD>
                                    </TR>
                                );
                            })}
                        </TBody>
                    </Table>
                    <div className="flex justify-end border-t border-slate-100 p-4">
                        <Button type="submit" disabled={processing}>
                            Post adjustment
                        </Button>
                    </div>
                </Card>
            </form>
        </>
    );
}
