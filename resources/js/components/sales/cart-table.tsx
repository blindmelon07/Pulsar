import { Minus, Plus, Tag, Trash2 } from 'lucide-react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Input, Select } from '@/components/ui/input';
import { formatMoney, formatQuantity } from '@/lib/format';
import {
    conversionFactor,
    fromCents,
    priceLine,
    unitLabel,
} from '@/lib/pricing';
import { cn } from '@/lib/utils';
import type { CartLine } from '@/types/sales';

type CartTableProps = {
    lines: CartLine[];
    onChange: (lines: CartLine[]) => void;
    errors?: Record<string, string | undefined>;
    showStock?: boolean;
};

/**
 * Editable cart: unit, quantity, line discount and remove. Used by the POS and the quotation form.
 */
export function CartTable({
    lines,
    onChange,
    errors = {},
    showStock = false,
}: CartTableProps) {
    const [discountOpen, setDiscountOpen] = useState<string | null>(null);

    function update(key: string, changes: Partial<CartLine>) {
        onChange(
            lines.map((line) =>
                line.key === key ? { ...line, ...changes } : line,
            ),
        );
    }

    function step(line: CartLine, delta: number) {
        const next = Math.max(
            0.001,
            Math.round((Number(line.quantity || 0) + delta) * 1000) / 1000,
        );
        update(line.key, { quantity: String(next) });
    }

    return (
        <ul className="divide-y divide-slate-100">
            {lines.map((line, index) => {
                const priced = priceLine(line);
                const baseNeeded =
                    Number(line.quantity || 0) *
                    conversionFactor(line.product, line.product_unit_id);
                const onHand = line.product.on_hand;
                const short =
                    showStock &&
                    onHand !== null &&
                    onHand !== undefined &&
                    baseNeeded > onHand;
                const lineErrors = [
                    errors[`items.${index}.product_id`],
                    errors[`items.${index}.product_unit_id`],
                    errors[`items.${index}.quantity`],
                    errors[`items.${index}.discount_value`],
                ].filter(Boolean);

                return (
                    <li key={line.key} className="px-4 py-3">
                        <div className="flex flex-wrap items-center gap-3">
                            <div className="min-w-40 flex-1">
                                <p className="font-medium text-slate-900">
                                    {line.product.name}
                                </p>
                                <p className="text-xs text-slate-500">
                                    {line.product.sku} ·{' '}
                                    {formatMoney(fromCents(priced.unitPrice))}/
                                    {unitLabel(
                                        line.product,
                                        line.product_unit_id,
                                    )}
                                    {showStock &&
                                        onHand !== null &&
                                        onHand !== undefined && (
                                            <span
                                                className={cn(
                                                    'ml-2',
                                                    short &&
                                                        'font-medium text-red-600',
                                                )}
                                            >
                                                {formatQuantity(onHand)}{' '}
                                                {line.product.unit} on hand
                                            </span>
                                        )}
                                </p>
                            </div>

                            {line.product.units.length > 0 && (
                                <Select
                                    aria-label="Unit"
                                    className="h-9 w-24"
                                    value={line.product_unit_id ?? ''}
                                    onChange={(e) =>
                                        update(line.key, {
                                            product_unit_id: e.target.value
                                                ? Number(e.target.value)
                                                : null,
                                        })
                                    }
                                >
                                    <option value="">
                                        {line.product.unit}
                                    </option>
                                    {line.product.units.map((unit) => (
                                        <option key={unit.id} value={unit.id}>
                                            {unit.unit}
                                        </option>
                                    ))}
                                </Select>
                            )}

                            <div className="flex items-center">
                                <Button
                                    variant="outline"
                                    size="icon"
                                    className="rounded-r-none"
                                    aria-label="Decrease quantity"
                                    onClick={() => step(line, -1)}
                                >
                                    <Minus />
                                </Button>
                                <Input
                                    aria-label="Quantity"
                                    type="number"
                                    min="0"
                                    step="any"
                                    className="h-9 w-20 rounded-none text-center tabular-nums"
                                    value={line.quantity}
                                    onChange={(e) =>
                                        update(line.key, {
                                            quantity: e.target.value,
                                        })
                                    }
                                    aria-invalid={short || undefined}
                                />
                                <Button
                                    variant="outline"
                                    size="icon"
                                    className="rounded-l-none"
                                    aria-label="Increase quantity"
                                    onClick={() => step(line, 1)}
                                >
                                    <Plus />
                                </Button>
                            </div>

                            <div className="w-28 text-right">
                                <p className="font-semibold text-slate-900 tabular-nums">
                                    {formatMoney(fromCents(priced.total))}
                                </p>
                                {priced.discount > 0 && (
                                    <p className="text-xs text-emerald-700 tabular-nums">
                                        −
                                        {formatMoney(
                                            fromCents(priced.discount),
                                        )}
                                    </p>
                                )}
                            </div>

                            <div className="flex">
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label="Line discount"
                                    className={cn(
                                        line.discount_type &&
                                            'text-emerald-700',
                                    )}
                                    onClick={() =>
                                        setDiscountOpen(
                                            discountOpen === line.key
                                                ? null
                                                : line.key,
                                        )
                                    }
                                >
                                    <Tag />
                                </Button>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label="Remove line"
                                    className="text-slate-400 hover:text-red-600"
                                    onClick={() =>
                                        onChange(
                                            lines.filter(
                                                (other) =>
                                                    other.key !== line.key,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                        </div>

                        {discountOpen === line.key && (
                            <div className="mt-2 flex items-center gap-2 rounded-lg bg-slate-50 p-2">
                                <span className="text-xs font-medium text-slate-600">
                                    Line discount
                                </span>
                                <Select
                                    aria-label="Discount type"
                                    className="h-8 w-32 text-xs"
                                    value={line.discount_type}
                                    onChange={(e) =>
                                        update(line.key, {
                                            discount_type: e.target
                                                .value as CartLine['discount_type'],
                                        })
                                    }
                                >
                                    <option value="">None</option>
                                    <option value="flat">Amount (₱)</option>
                                    <option value="percent">Percent (%)</option>
                                </Select>
                                {line.discount_type && (
                                    <Input
                                        aria-label="Discount value"
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        className="h-8 w-28 text-xs"
                                        value={line.discount_value}
                                        onChange={(e) =>
                                            update(line.key, {
                                                discount_value: e.target.value,
                                            })
                                        }
                                    />
                                )}
                            </div>
                        )}

                        {lineErrors.length > 0 && (
                            <p className="mt-1 text-xs text-red-600">
                                {lineErrors.join(' ')}
                            </p>
                        )}
                    </li>
                );
            })}
        </ul>
    );
}
