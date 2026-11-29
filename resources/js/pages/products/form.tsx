import { Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { PageHeader } from '@/components/page-header';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select, Textarea } from '@/components/ui/input';
import { formatMoney, formatQuantity } from '@/lib/format';
import { destroy, index, store, update } from '@/routes/products';
import { create as adjustStock } from '@/routes/stock-adjustments';
import type { IdName, Product, ProductUnit, Unit } from '@/types';

type StockRow = { warehouse: string; type: string; quantity: number };

type SupplierPrice = {
    id: number;
    supplier: string;
    unit: string;
    unit_cost: string;
    last_purchased_on: string;
};

type FormData = {
    sku: string;
    barcode: string;
    name: string;
    description: string;
    category_id: number | '';
    unit_id: number | '';
    cost: string;
    price: string;
    reorder_level: string;
    is_active: boolean;
    units: ProductUnit[];
};

export default function ProductForm({
    product,
    categories,
    units,
    stocks = [],
    supplierPrices = [],
}: {
    product: Product | null;
    categories: IdName[];
    units: Unit[];
    stocks?: StockRow[];
    supplierPrices?: SupplierPrice[];
}) {
    const { data, setData, post, put, processing, errors, transform } =
        useForm<FormData>({
            sku: product?.sku ?? '',
            barcode: product?.barcode ?? '',
            name: product?.name ?? '',
            description: product?.description ?? '',
            category_id: product?.category_id ?? '',
            unit_id: product?.unit_id ?? units[0]?.id ?? '',
            cost: product?.cost ?? '0.00',
            price: product?.price ?? '0.00',
            reorder_level: product?.reorder_level ?? '0',
            is_active: product?.is_active ?? true,
            units: (product?.units ?? []).map((unit) => ({
                unit_id: unit.unit_id,
                conversion_factor: unit.conversion_factor,
                price: unit.price,
                barcode: unit.barcode ?? '',
            })),
        });

    const fieldErrors = errors as Record<string, string | undefined>;
    const baseUnit = units.find((unit) => unit.id === data.unit_id);
    const margin =
        Number(data.price) > 0
            ? ((Number(data.price) - Number(data.cost)) / Number(data.price)) *
              100
            : 0;

    function submit(event: FormEvent) {
        event.preventDefault();
        transform((current) => ({
            ...current,
            barcode: current.barcode || null,
            category_id: current.category_id || null,
            units: current.units.map((unit) => ({
                ...unit,
                barcode: unit.barcode || null,
            })),
        }));

        if (product) {
            put(update.url(product.id), { preserveScroll: true });
        } else {
            post(store.url());
        }
    }

    function setUnit(position: number, changes: Partial<ProductUnit>) {
        setData(
            'units',
            data.units.map((unit, index) =>
                index === position ? { ...unit, ...changes } : unit,
            ),
        );
    }

    return (
        <>
            <PageHeader
                title={product ? product.name : 'New product'}
                description={product ? `SKU ${product.sku}` : undefined}
                backHref={index.url()}
                actions={
                    product && (
                        <ConfirmDelete
                            url={destroy.url(product.id)}
                            title="Delete product?"
                            message="The product is removed from the catalog. Its stock history is kept. Products that still have stock cannot be deleted."
                        />
                    )
                }
            />

            <form onSubmit={submit} className="grid gap-6 lg:grid-cols-3">
                <div className="flex flex-col gap-6 lg:col-span-2">
                    <Card>
                        <CardHeader title="Details" />
                        <CardBody className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="Name"
                                htmlFor="name"
                                error={errors.name}
                                required
                                className="sm:col-span-2"
                            >
                                <Input
                                    id="name"
                                    value={data.name}
                                    onChange={(e) =>
                                        setData('name', e.target.value)
                                    }
                                    aria-invalid={!!errors.name}
                                />
                            </Field>
                            <Field
                                label="SKU"
                                htmlFor="sku"
                                error={errors.sku}
                                required
                            >
                                <Input
                                    id="sku"
                                    value={data.sku}
                                    onChange={(e) =>
                                        setData('sku', e.target.value)
                                    }
                                    aria-invalid={!!errors.sku}
                                />
                            </Field>
                            <Field
                                label="Barcode"
                                htmlFor="barcode"
                                error={errors.barcode}
                            >
                                <Input
                                    id="barcode"
                                    value={data.barcode}
                                    onChange={(e) =>
                                        setData('barcode', e.target.value)
                                    }
                                    aria-invalid={!!errors.barcode}
                                />
                            </Field>
                            <Field
                                label="Category"
                                htmlFor="category_id"
                                error={errors.category_id}
                            >
                                <Select
                                    id="category_id"
                                    value={data.category_id}
                                    onChange={(e) =>
                                        setData(
                                            'category_id',
                                            e.target.value
                                                ? Number(e.target.value)
                                                : '',
                                        )
                                    }
                                >
                                    <option value="">Uncategorized</option>
                                    {categories.map((category) => (
                                        <option
                                            key={category.id}
                                            value={category.id}
                                        >
                                            {category.name}
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                            <Field
                                label="Base unit"
                                htmlFor="unit_id"
                                error={errors.unit_id}
                                hint="Stock is counted in this unit."
                                required
                            >
                                <Select
                                    id="unit_id"
                                    value={data.unit_id}
                                    onChange={(e) =>
                                        setData(
                                            'unit_id',
                                            Number(e.target.value),
                                        )
                                    }
                                >
                                    {units.map((unit) => (
                                        <option key={unit.id} value={unit.id}>
                                            {unit.name} ({unit.abbreviation})
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                            <Field
                                label="Description"
                                htmlFor="description"
                                error={errors.description}
                                className="sm:col-span-2"
                            >
                                <Textarea
                                    id="description"
                                    value={data.description}
                                    onChange={(e) =>
                                        setData('description', e.target.value)
                                    }
                                />
                            </Field>
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader
                            title="Pricing"
                            description={`Prices are per ${baseUnit?.name.toLowerCase() ?? 'base unit'}.`}
                        />
                        <CardBody className="grid gap-4 sm:grid-cols-3">
                            <Field
                                label="Cost"
                                htmlFor="cost"
                                error={errors.cost}
                                required
                            >
                                <Input
                                    id="cost"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    value={data.cost}
                                    onChange={(e) =>
                                        setData('cost', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Selling price"
                                htmlFor="price"
                                error={errors.price}
                                hint={`Margin ${margin.toFixed(1)}%`}
                                required
                            >
                                <Input
                                    id="price"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    value={data.price}
                                    onChange={(e) =>
                                        setData('price', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Reorder level"
                                htmlFor="reorder_level"
                                error={errors.reorder_level}
                                hint="Flag as low stock at or below this."
                            >
                                <Input
                                    id="reorder_level"
                                    type="number"
                                    step="0.001"
                                    min="0"
                                    value={data.reorder_level}
                                    onChange={(e) =>
                                        setData('reorder_level', e.target.value)
                                    }
                                />
                            </Field>
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader
                            title="Other selling units"
                            description="For example a box of 24 sold at its own price."
                            actions={
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        setData('units', [
                                            ...data.units,
                                            {
                                                unit_id: '',
                                                conversion_factor: '1',
                                                price: '0.00',
                                                barcode: '',
                                            },
                                        ])
                                    }
                                >
                                    <Plus />
                                    Add unit
                                </Button>
                            }
                        />
                        <CardBody className="flex flex-col gap-3">
                            {data.units.length === 0 && (
                                <p className="text-sm text-slate-500">
                                    Sold in the base unit only.
                                </p>
                            )}
                            {data.units.map((unit, position) => (
                                <div
                                    key={position}
                                    className="grid items-start gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-[1fr_1fr_1fr_1fr_auto]"
                                >
                                    <Field
                                        label="Unit"
                                        error={
                                            fieldErrors[
                                                `units.${position}.unit_id`
                                            ]
                                        }
                                    >
                                        <Select
                                            value={unit.unit_id}
                                            onChange={(e) =>
                                                setUnit(position, {
                                                    unit_id: e.target.value
                                                        ? Number(e.target.value)
                                                        : '',
                                                })
                                            }
                                        >
                                            <option value="">Choose…</option>
                                            {units.map((option) => (
                                                <option
                                                    key={option.id}
                                                    value={option.id}
                                                >
                                                    {option.name}
                                                </option>
                                            ))}
                                        </Select>
                                    </Field>
                                    <Field
                                        label={`${baseUnit?.abbreviation ?? 'base'} per unit`}
                                        error={
                                            fieldErrors[
                                                `units.${position}.conversion_factor`
                                            ]
                                        }
                                    >
                                        <Input
                                            type="number"
                                            step="0.001"
                                            min="0"
                                            value={unit.conversion_factor}
                                            onChange={(e) =>
                                                setUnit(position, {
                                                    conversion_factor:
                                                        e.target.value,
                                                })
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Price"
                                        error={
                                            fieldErrors[
                                                `units.${position}.price`
                                            ]
                                        }
                                        hint={`List: ${formatMoney(Number(data.price) * Number(unit.conversion_factor))}`}
                                    >
                                        <Input
                                            type="number"
                                            step="0.01"
                                            min="0"
                                            value={unit.price}
                                            onChange={(e) =>
                                                setUnit(position, {
                                                    price: e.target.value,
                                                })
                                            }
                                        />
                                    </Field>
                                    <Field
                                        label="Barcode"
                                        error={
                                            fieldErrors[
                                                `units.${position}.barcode`
                                            ]
                                        }
                                    >
                                        <Input
                                            value={unit.barcode ?? ''}
                                            onChange={(e) =>
                                                setUnit(position, {
                                                    barcode: e.target.value,
                                                })
                                            }
                                        />
                                    </Field>
                                    <Button
                                        variant="ghost"
                                        size="icon"
                                        aria-label="Remove unit"
                                        className="mt-6 text-slate-400 hover:text-red-600"
                                        onClick={() =>
                                            setData(
                                                'units',
                                                data.units.filter(
                                                    (_, index) =>
                                                        index !== position,
                                                ),
                                            )
                                        }
                                    >
                                        <Trash2 />
                                    </Button>
                                </div>
                            ))}
                        </CardBody>
                    </Card>
                </div>

                <div className="flex flex-col gap-6">
                    <Card>
                        <CardBody className="flex flex-col gap-4">
                            <Checkbox
                                id="is_active"
                                label="Active"
                                description="Inactive products are hidden from selling and stock adjustments."
                                checked={data.is_active}
                                onChange={(e) =>
                                    setData('is_active', e.target.checked)
                                }
                            />
                            <Button type="submit" disabled={processing}>
                                {product ? 'Save changes' : 'Create product'}
                            </Button>
                        </CardBody>
                    </Card>

                    {product && (
                        <Card>
                            <CardHeader
                                title="Stock by warehouse"
                                actions={
                                    <Link
                                        href={adjustStock.url({
                                            query: { product: product.id },
                                        })}
                                        className={buttonClasses(
                                            'outline',
                                            'sm',
                                        )}
                                    >
                                        Adjust
                                    </Link>
                                }
                            />
                            <ul className="divide-y divide-slate-100">
                                {stocks.map((stock) => (
                                    <li
                                        key={stock.warehouse}
                                        className="flex items-center justify-between px-5 py-2.5 text-sm"
                                    >
                                        <span>
                                            {stock.warehouse}
                                            <span className="block text-xs text-slate-500">
                                                {stock.type}
                                            </span>
                                        </span>
                                        <span className="font-medium tabular-nums">
                                            {formatQuantity(stock.quantity)}{' '}
                                            {baseUnit?.abbreviation}
                                        </span>
                                    </li>
                                ))}
                                <li className="flex items-center justify-between bg-slate-50 px-5 py-2.5 text-sm font-semibold">
                                    <span>Total</span>
                                    <span className="tabular-nums">
                                        {formatQuantity(
                                            stocks.reduce(
                                                (sum, stock) =>
                                                    sum + stock.quantity,
                                                0,
                                            ),
                                        )}{' '}
                                        {baseUnit?.abbreviation}
                                    </span>
                                </li>
                            </ul>
                        </Card>
                    )}

                    {product && supplierPrices.length > 0 && (
                        <Card>
                            <CardHeader
                                title="Supplier prices"
                                description="Last cost from each supplier, cheapest first."
                            />
                            <ul className="divide-y divide-slate-100">
                                {supplierPrices.map((price) => (
                                    <li
                                        key={price.id}
                                        className="flex items-center justify-between px-5 py-2.5 text-sm"
                                    >
                                        <span>
                                            {price.supplier}
                                            <span className="block text-xs text-slate-500">
                                                {price.last_purchased_on}
                                            </span>
                                        </span>
                                        <span className="font-medium tabular-nums">
                                            {formatMoney(price.unit_cost)}/
                                            {price.unit}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </Card>
                    )}
                </div>
            </form>
        </>
    );
}
