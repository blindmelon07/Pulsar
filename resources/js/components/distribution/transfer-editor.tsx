import { useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Field } from '@/components/ui/field';
import { Input, Select, Textarea } from '@/components/ui/input';

export type TransferProduct = {
    id: number;
    sku: string;
    name: string;
    unit: string;
};
export type TransferWarehouse = { id: number; name: string; type: string };

type Line = { product_id: number | ''; quantity: string };

/**
 * Draft transfer form: source, destination and lines. Used to create and to edit a draft.
 */
export function TransferEditor({
    url,
    method,
    warehouses,
    products,
    initial,
}: {
    url: string;
    method: 'post' | 'put';
    warehouses: TransferWarehouse[];
    products: TransferProduct[];
    initial: {
        from_warehouse_id: number | '';
        to_warehouse_id: number | '';
        notes: string;
        items: Line[];
    };
}) {
    const form = useForm(initial);
    const { data, setData, processing, errors } = form;
    const errorMap = errors as Record<string, string | undefined>;

    function setLine(index: number, changes: Partial<Line>) {
        setData(
            'items',
            data.items.map((line, position) =>
                position === index ? { ...line, ...changes } : line,
            ),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        form.submit(method, url, { preserveScroll: true });
    }

    return (
        <form onSubmit={submit} className="flex flex-col gap-4">
            <div className="grid gap-4 sm:grid-cols-2">
                <Field label="From" error={errorMap.from_warehouse_id} required>
                    <Select
                        value={data.from_warehouse_id}
                        onChange={(e) =>
                            setData('from_warehouse_id', Number(e.target.value))
                        }
                    >
                        <option value="">Choose…</option>
                        {warehouses.map((warehouse) => (
                            <option key={warehouse.id} value={warehouse.id}>
                                {warehouse.name}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="To" error={errorMap.to_warehouse_id} required>
                    <Select
                        value={data.to_warehouse_id}
                        onChange={(e) =>
                            setData('to_warehouse_id', Number(e.target.value))
                        }
                    >
                        <option value="">Choose…</option>
                        {warehouses.map((warehouse) => (
                            <option key={warehouse.id} value={warehouse.id}>
                                {warehouse.name}
                                {warehouse.type === 'van' ? ' (van)' : ''}
                            </option>
                        ))}
                    </Select>
                </Field>
            </div>
            <div className="flex flex-col gap-2">
                {data.items.map((line, index) => (
                    <div key={index} className="flex items-start gap-2">
                        <div className="flex-1">
                            <Select
                                aria-label="Product"
                                value={line.product_id}
                                onChange={(e) =>
                                    setLine(index, {
                                        product_id: e.target.value
                                            ? Number(e.target.value)
                                            : '',
                                    })
                                }
                                aria-invalid={
                                    !!errorMap[`items.${index}.product_id`]
                                }
                            >
                                <option value="">Choose a product…</option>
                                {products.map((product) => (
                                    <option key={product.id} value={product.id}>
                                        {product.name} ({product.sku})
                                    </option>
                                ))}
                            </Select>
                            {(errorMap[`items.${index}.product_id`] ||
                                errorMap[`items.${index}`]) && (
                                <p className="mt-1 text-xs text-red-600">
                                    {errorMap[`items.${index}.product_id`] ??
                                        errorMap[`items.${index}`]}
                                </p>
                            )}
                        </div>
                        <Input
                            aria-label="Quantity"
                            type="number"
                            min="0"
                            step="any"
                            className="w-28"
                            placeholder="Qty"
                            value={line.quantity}
                            onChange={(e) =>
                                setLine(index, { quantity: e.target.value })
                            }
                        />
                        <span className="w-10 pt-2 text-xs text-slate-500">
                            {
                                products.find(
                                    (product) => product.id === line.product_id,
                                )?.unit
                            }
                        </span>
                        <Button
                            variant="ghost"
                            size="icon"
                            aria-label="Remove line"
                            disabled={data.items.length === 1}
                            onClick={() =>
                                setData(
                                    'items',
                                    data.items.filter(
                                        (_, position) => position !== index,
                                    ),
                                )
                            }
                        >
                            <Trash2 />
                        </Button>
                    </div>
                ))}
                <Button
                    variant="outline"
                    size="sm"
                    className="self-start"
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
                {errorMap.items && (
                    <p className="text-sm text-red-600">{errorMap.items}</p>
                )}
            </div>
            <Field label="Notes">
                <Textarea
                    rows={2}
                    value={data.notes}
                    onChange={(e) => setData('notes', e.target.value)}
                />
            </Field>
            {errorMap.transfer && (
                <p className="text-sm text-red-600">{errorMap.transfer}</p>
            )}
            <Button type="submit" disabled={processing} className="self-start">
                Save draft
            </Button>
        </form>
    );
}
