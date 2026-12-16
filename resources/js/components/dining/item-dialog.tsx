import { router } from '@inertiajs/react';
import { useState } from 'react';
import { QuantityStepper } from '@/components/dining/quantity-stepper';
import { Button } from '@/components/ui/button';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';
import { fromCents, toCents } from '@/lib/pricing';
import { cn } from '@/lib/utils';
import { store } from '@/routes/orders/items';
import type { MenuItem } from '@/types/dining';

function Choice({
    selected,
    onClick,
    label,
    price,
}: {
    selected: boolean;
    onClick: () => void;
    label: string;
    price: string | null;
}) {
    return (
        <button
            type="button"
            aria-pressed={selected}
            onClick={onClick}
            className={cn(
                'min-h-11 rounded-lg border px-3 py-2 text-left text-sm',
                selected
                    ? 'border-primary bg-primary text-white'
                    : 'border-slate-300 bg-white text-slate-800 hover:bg-slate-50',
            )}
        >
            {label}
            {price && <span className="ml-1.5 opacity-80">{price}</span>}
        </button>
    );
}

/**
 * Asks for the unit, modifiers, quantity and note of an item before adding it to the order.
 */
export function ItemDialog({
    orderId,
    item,
    onClose,
}: {
    orderId: number;
    item: MenuItem;
    onClose: () => void;
}) {
    const [unitId, setUnitId] = useState<number | null>(null);
    const [options, setOptions] = useState<number[]>([]);
    const [quantity, setQuantity] = useState(1);
    const [notes, setNotes] = useState('');
    const [processing, setProcessing] = useState(false);
    const [errors, setErrors] = useState<string[]>([]);

    const unit = item.units.find((row) => row.id === unitId);
    const extras = item.modifier_groups
        .flatMap((group) => group.options)
        .filter((option) => options.includes(option.id))
        .reduce((sum, option) => sum + toCents(option.price), 0);
    const total = (toCents(unit?.price ?? item.price) + extras) * quantity;
    const incomplete = item.modifier_groups.find(
        (group) =>
            group.options.filter((option) => options.includes(option.id))
                .length < group.min_select,
    );

    function toggle(group: MenuItem['modifier_groups'][number], id: number) {
        const ids = group.options.map((option) => option.id);
        const picked = options.filter((option) => ids.includes(option));

        if (picked.includes(id)) {
            setOptions(options.filter((option) => option !== id));
        } else if (group.max_select === 1) {
            setOptions([
                ...options.filter((option) => !ids.includes(option)),
                id,
            ]);
        } else if (picked.length < group.max_select) {
            setOptions([...options, id]);
        }
    }

    function add() {
        router.post(
            store.url(orderId),
            {
                product_id: item.id,
                product_unit_id: unitId,
                quantity,
                modifier_option_ids: options,
                notes: notes.trim() || null,
            },
            {
                only: ['order'],
                preserveScroll: true,
                preserveState: true,
                onStart: () => setProcessing(true),
                onFinish: () => setProcessing(false),
                onSuccess: onClose,
                onError: (messages) => setErrors(Object.values(messages)),
            },
        );
    }

    return (
        <Dialog open onClose={onClose} title={item.name}>
            <div className="flex flex-col gap-5">
                {item.units.length > 0 && (
                    <fieldset>
                        <legend className="mb-2 text-sm font-medium text-slate-700">
                            Sold per
                        </legend>
                        <div className="flex flex-wrap gap-2">
                            <Choice
                                selected={unitId === null}
                                onClick={() => setUnitId(null)}
                                label={item.unit}
                                price={formatMoney(item.price)}
                            />
                            {item.units.map((row) => (
                                <Choice
                                    key={row.id}
                                    selected={unitId === row.id}
                                    onClick={() => setUnitId(row.id)}
                                    label={row.unit}
                                    price={formatMoney(row.price)}
                                />
                            ))}
                        </div>
                    </fieldset>
                )}
                {item.modifier_groups.map((group) => (
                    <fieldset key={group.id}>
                        <legend className="mb-2 text-sm font-medium text-slate-700">
                            {group.name}
                            <span className="ml-2 font-normal text-slate-500">
                                {group.min_select > 0
                                    ? `choose ${group.min_select === group.max_select ? group.min_select : `${group.min_select} to ${group.max_select}`}`
                                    : `optional, up to ${group.max_select}`}
                            </span>
                        </legend>
                        <div className="flex flex-wrap gap-2">
                            {group.options.map((option) => (
                                <Choice
                                    key={option.id}
                                    selected={options.includes(option.id)}
                                    onClick={() => toggle(group, option.id)}
                                    label={option.name}
                                    price={
                                        Number(option.price) > 0
                                            ? `+${formatMoney(option.price)}`
                                            : null
                                    }
                                />
                            ))}
                        </div>
                    </fieldset>
                ))}
                <Field label="Note to the kitchen or bar" htmlFor="item-notes">
                    <Input
                        id="item-notes"
                        maxLength={200}
                        placeholder="No onions, extra ice"
                        value={notes}
                        onChange={(e) => setNotes(e.target.value)}
                    />
                </Field>
                {errors.map((message) => (
                    <p key={message} className="text-sm text-red-600">
                        {message}
                    </p>
                ))}
                <div className="flex items-center gap-3">
                    <QuantityStepper
                        label={item.name}
                        value={quantity}
                        min={1}
                        onChange={setQuantity}
                    />
                    <Button
                        className="h-11 flex-1"
                        disabled={processing || incomplete !== undefined}
                        onClick={add}
                    >
                        {incomplete
                            ? `Choose ${incomplete.name.toLowerCase()}`
                            : `Add · ${formatMoney(fromCents(total))}`}
                    </Button>
                </div>
            </div>
        </Dialog>
    );
}
