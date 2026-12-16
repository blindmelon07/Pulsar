import { useForm } from '@inertiajs/react';
import { ListPlus, Pencil, Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input, Select } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatMoney } from '@/lib/format';
import { destroy, store, update } from '@/routes/modifier-groups';

type ModifierOption = {
    id: number;
    name: string;
    price: string;
    ingredient_id: number | null;
    ingredient_quantity: number | null;
};

type ModifierGroup = {
    id: number;
    name: string;
    min_select: number;
    max_select: number;
    products_count: number;
    options: ModifierOption[];
};

type Ingredient = { id: number; name: string; unit: string };

type OptionRow = {
    id: number | null;
    name: string;
    price: string;
    ingredient_id: number | '';
    ingredient_quantity: string;
};

const emptyOption: OptionRow = {
    id: null,
    name: '',
    price: '0',
    ingredient_id: '',
    ingredient_quantity: '',
};

function ruleLabel(group: { min_select: number; max_select: number }): string {
    if (group.min_select === 0) {
        return `Optional, up to ${group.max_select}`;
    }

    return group.min_select === group.max_select
        ? `Choose ${group.min_select}`
        : `Choose ${group.min_select} to ${group.max_select}`;
}

function GroupDialog({
    group,
    ingredients,
    open,
    onClose,
}: {
    group: ModifierGroup | null;
    ingredients: Ingredient[];
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, put, processing, errors, transform } = useForm(
        {
            name: group?.name ?? '',
            min_select: String(group?.min_select ?? 0),
            max_select: String(group?.max_select ?? 1),
            options: group
                ? group.options.map((option): OptionRow => ({
                      id: option.id,
                      name: option.name,
                      price: option.price,
                      ingredient_id: option.ingredient_id ?? '',
                      ingredient_quantity: String(
                          option.ingredient_quantity ?? '',
                      ),
                  }))
                : [emptyOption],
        },
    );
    const fieldErrors = errors as Record<string, string | undefined>;

    function setOption(position: number, changes: Partial<OptionRow>) {
        setData(
            'options',
            data.options.map((option, index) =>
                index === position ? { ...option, ...changes } : option,
            ),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        transform((current) => ({
            ...current,
            options: current.options.map((option) => ({
                ...option,
                ingredient_id: option.ingredient_id || null,
                ingredient_quantity: option.ingredient_id
                    ? option.ingredient_quantity
                    : null,
            })),
        }));
        const options = { preserveScroll: true, onSuccess: onClose };

        if (group) {
            put(update.url(group.id), options);
        } else {
            post(store.url(), options);
        }
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={group ? 'Edit modifier group' : 'New modifier group'}
            className="max-w-3xl"
        >
            <form onSubmit={submit} className="flex flex-col gap-5">
                <div className="grid gap-4 sm:grid-cols-[2fr_1fr_1fr]">
                    <Field
                        label="Name"
                        htmlFor="name"
                        error={errors.name}
                        required
                    >
                        <Input
                            id="name"
                            placeholder="Size, Add-ons, Spice level"
                            value={data.name}
                            onChange={(e) => setData('name', e.target.value)}
                        />
                    </Field>
                    <Field
                        label="Choose at least"
                        htmlFor="min_select"
                        error={errors.min_select}
                        hint="0 = optional"
                    >
                        <Input
                            id="min_select"
                            type="number"
                            min="0"
                            value={data.min_select}
                            onChange={(e) =>
                                setData('min_select', e.target.value)
                            }
                        />
                    </Field>
                    <Field
                        label="Choose at most"
                        htmlFor="max_select"
                        error={errors.max_select}
                    >
                        <Input
                            id="max_select"
                            type="number"
                            min="1"
                            value={data.max_select}
                            onChange={(e) =>
                                setData('max_select', e.target.value)
                            }
                        />
                    </Field>
                </div>
                <div className="flex flex-col gap-3">
                    {data.options.map((option, position) => {
                        const unit = ingredients.find(
                            (row) => row.id === option.ingredient_id,
                        )?.unit;

                        return (
                            <div
                                key={position}
                                className="grid items-start gap-3 rounded-lg border border-slate-200 p-3 sm:grid-cols-[2fr_1fr_2fr_1fr_auto]"
                            >
                                <Field
                                    label="Choice"
                                    error={
                                        fieldErrors[`options.${position}.name`]
                                    }
                                >
                                    <Input
                                        value={option.name}
                                        placeholder="Large"
                                        onChange={(e) =>
                                            setOption(position, {
                                                name: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Extra price"
                                    error={
                                        fieldErrors[`options.${position}.price`]
                                    }
                                >
                                    <Input
                                        type="number"
                                        min="0"
                                        step="0.01"
                                        value={option.price}
                                        onChange={(e) =>
                                            setOption(position, {
                                                price: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Uses ingredient"
                                    error={
                                        fieldErrors[
                                            `options.${position}.ingredient_id`
                                        ]
                                    }
                                >
                                    <Select
                                        value={option.ingredient_id}
                                        onChange={(e) =>
                                            setOption(position, {
                                                ingredient_id: e.target.value
                                                    ? Number(e.target.value)
                                                    : '',
                                            })
                                        }
                                    >
                                        <option value="">None</option>
                                        {ingredients.map((ingredient) => (
                                            <option
                                                key={ingredient.id}
                                                value={ingredient.id}
                                            >
                                                {ingredient.name}
                                            </option>
                                        ))}
                                    </Select>
                                </Field>
                                <Field
                                    label={unit ? `Amount (${unit})` : 'Amount'}
                                    error={
                                        fieldErrors[
                                            `options.${position}.ingredient_quantity`
                                        ]
                                    }
                                >
                                    <Input
                                        type="number"
                                        min="0.001"
                                        step="0.001"
                                        disabled={!option.ingredient_id}
                                        value={option.ingredient_quantity}
                                        onChange={(e) =>
                                            setOption(position, {
                                                ingredient_quantity:
                                                    e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Button
                                    variant="ghost"
                                    size="icon"
                                    aria-label="Remove choice"
                                    className="sm:mt-6"
                                    disabled={data.options.length === 1}
                                    onClick={() =>
                                        setData(
                                            'options',
                                            data.options.filter(
                                                (_, index) =>
                                                    index !== position,
                                            ),
                                        )
                                    }
                                >
                                    <Trash2 />
                                </Button>
                            </div>
                        );
                    })}
                    <Button
                        variant="outline"
                        size="sm"
                        className="self-start"
                        onClick={() =>
                            setData('options', [...data.options, emptyOption])
                        }
                    >
                        <Plus />
                        Add choice
                    </Button>
                </div>
                <div className="flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Save
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

export default function ModifierGroupsIndex({
    groups,
    ingredients,
}: {
    groups: ModifierGroup[];
    ingredients: Ingredient[];
}) {
    const [editing, setEditing] = useState<ModifierGroup | null>(null);
    const [open, setOpen] = useState(false);
    const [dialogKey, setDialogKey] = useState(0);

    function openDialog(group: ModifierGroup | null) {
        setEditing(group);
        setDialogKey((key) => key + 1);
        setOpen(true);
    }

    return (
        <>
            <PageHeader
                title="Modifiers"
                description="Choices offered when ordering, such as size or add-ons. Attach them to products under Menu & recipes."
                actions={
                    <Button onClick={() => openDialog(null)}>
                        <Plus />
                        New group
                    </Button>
                }
            />
            <Card>
                {groups.length === 0 ? (
                    <EmptyState icon={ListPlus} title="No modifiers yet" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Group</TH>
                                <TH>Choices</TH>
                                <TH>Used by</TH>
                                <TH className="w-24" />
                            </tr>
                        </THead>
                        <TBody>
                            {groups.map((group) => (
                                <TR key={group.id}>
                                    <TD>
                                        <span className="font-medium text-slate-900">
                                            {group.name}
                                        </span>
                                        <p className="text-xs text-slate-500">
                                            {ruleLabel(group)}
                                        </p>
                                    </TD>
                                    <TD>
                                        {group.options
                                            .map((option) =>
                                                Number(option.price) > 0
                                                    ? `${option.name} (+${formatMoney(option.price)})`
                                                    : option.name,
                                            )
                                            .join(', ')}
                                    </TD>
                                    <TD className="whitespace-nowrap">
                                        {group.products_count} product
                                        {group.products_count === 1 ? '' : 's'}
                                    </TD>
                                    <TD>
                                        <div className="flex justify-end gap-1">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label={`Edit ${group.name}`}
                                                onClick={() =>
                                                    openDialog(group)
                                                }
                                            >
                                                <Pencil />
                                            </Button>
                                            <ConfirmDelete
                                                iconOnly
                                                url={destroy.url(group.id)}
                                                title={`Delete ${group.name}?`}
                                                message="It is removed from every product that offers it. Items already ordered keep their choices."
                                            />
                                        </div>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
            </Card>
            <GroupDialog
                key={dialogKey}
                group={editing}
                ingredients={ingredients}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}
