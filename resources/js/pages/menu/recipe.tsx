import { Link, useForm } from '@inertiajs/react';
import { Plus, Trash2 } from 'lucide-react';
import type { FormEvent } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select } from '@/components/ui/input';
import { formatMoney } from '@/lib/format';
import { index } from '@/routes/menu';
import { update } from '@/routes/menu/recipe';
import { index as modifierGroupsIndex } from '@/routes/modifier-groups';

type IngredientRow = { ingredient_id: number | ''; quantity: string };

export default function Recipe({
    product,
    ingredients,
    modifierGroups,
}: {
    product: {
        id: number;
        name: string;
        price: string;
        unit: string;
        ingredients: IngredientRow[];
        modifier_group_ids: number[];
    };
    ingredients: { id: number; name: string; unit: string; cost: string }[];
    modifierGroups: { id: number; name: string; options: string }[];
}) {
    const { data, setData, put, processing, errors } = useForm({
        ingredients: product.ingredients,
        modifier_group_ids: product.modifier_group_ids,
    });
    const fieldErrors = errors as Record<string, string | undefined>;

    const cost = data.ingredients.reduce((sum, row) => {
        const ingredient = ingredients.find(
            (option) => option.id === row.ingredient_id,
        );

        return sum + Number(ingredient?.cost ?? 0) * Number(row.quantity || 0);
    }, 0);
    const price = Number(product.price);

    function setRow(position: number, changes: Partial<IngredientRow>) {
        setData(
            'ingredients',
            data.ingredients.map((row, rowIndex) =>
                rowIndex === position ? { ...row, ...changes } : row,
            ),
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        put(update.url(product.id), { preserveScroll: true });
    }

    return (
        <>
            <PageHeader
                title={product.name}
                description={`Sells for ${formatMoney(product.price)} per ${product.unit.toLowerCase()}`}
                backHref={index.url()}
            />
            <form onSubmit={submit} className="grid gap-6 lg:grid-cols-3">
                <div className="flex flex-col gap-6 lg:col-span-2">
                    <Card>
                        <CardHeader
                            title="Recipe"
                            description={`What goes into one ${product.unit.toLowerCase()}. Selling it takes these out of stock. Leave empty if it is sold as bought, like bottled beer.`}
                            actions={
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={() =>
                                        setData('ingredients', [
                                            ...data.ingredients,
                                            { ingredient_id: '', quantity: '' },
                                        ])
                                    }
                                >
                                    <Plus />
                                    Add ingredient
                                </Button>
                            }
                        />
                        <CardBody className="flex flex-col gap-3">
                            {errors.ingredients && (
                                <p className="text-sm text-red-600">
                                    {errors.ingredients}
                                </p>
                            )}
                            {data.ingredients.length === 0 && (
                                <p className="text-sm text-slate-500">
                                    No recipe.
                                </p>
                            )}
                            {data.ingredients.map((row, position) => {
                                const ingredient = ingredients.find(
                                    (option) => option.id === row.ingredient_id,
                                );

                                return (
                                    <div
                                        key={position}
                                        className="grid grid-cols-[1fr_auto] items-start gap-3 sm:grid-cols-[2fr_1fr_6rem_auto]"
                                    >
                                        <Field
                                            label="Ingredient"
                                            error={
                                                fieldErrors[
                                                    `ingredients.${position}.ingredient_id`
                                                ]
                                            }
                                        >
                                            <Select
                                                value={row.ingredient_id}
                                                onChange={(e) =>
                                                    setRow(position, {
                                                        ingredient_id: e.target
                                                            .value
                                                            ? Number(
                                                                  e.target
                                                                      .value,
                                                              )
                                                            : '',
                                                    })
                                                }
                                            >
                                                <option value="">
                                                    Choose…
                                                </option>
                                                {ingredients.map((option) => (
                                                    <option
                                                        key={option.id}
                                                        value={option.id}
                                                    >
                                                        {option.name} (
                                                        {option.unit})
                                                    </option>
                                                ))}
                                            </Select>
                                        </Field>
                                        <Field
                                            label={`Amount${ingredient ? ` (${ingredient.unit})` : ''}`}
                                            error={
                                                fieldErrors[
                                                    `ingredients.${position}.quantity`
                                                ]
                                            }
                                        >
                                            <Input
                                                type="number"
                                                min="0.001"
                                                step="0.001"
                                                value={row.quantity}
                                                onChange={(e) =>
                                                    setRow(position, {
                                                        quantity:
                                                            e.target.value,
                                                    })
                                                }
                                            />
                                        </Field>
                                        <p className="text-sm text-slate-500 tabular-nums sm:mt-8 sm:text-right">
                                            {formatMoney(
                                                Number(ingredient?.cost ?? 0) *
                                                    Number(row.quantity || 0),
                                            )}
                                        </p>
                                        <Button
                                            variant="ghost"
                                            size="icon"
                                            aria-label="Remove ingredient"
                                            className="sm:mt-6"
                                            onClick={() =>
                                                setData(
                                                    'ingredients',
                                                    data.ingredients.filter(
                                                        (_, rowIndex) =>
                                                            rowIndex !==
                                                            position,
                                                    ),
                                                )
                                            }
                                        >
                                            <Trash2 />
                                        </Button>
                                    </div>
                                );
                            })}
                            <p className="text-xs text-slate-500">
                                Count liquids in litres and dry goods in
                                kilograms: 0.045 L is a 45 ml shot, 0.150 kg is
                                150 g.
                            </p>
                        </CardBody>
                    </Card>
                    <Card>
                        <CardHeader
                            title="Modifiers"
                            description="Choices the staff are asked for when this is ordered."
                        />
                        <CardBody className="flex flex-col gap-3">
                            {modifierGroups.length === 0 && (
                                <p className="text-sm text-slate-500">
                                    No modifier groups yet.{' '}
                                    <Link
                                        href={modifierGroupsIndex.url()}
                                        className="text-primary hover:underline"
                                    >
                                        Create one
                                    </Link>
                                </p>
                            )}
                            {modifierGroups.map((group) => (
                                <Checkbox
                                    key={group.id}
                                    id={`group-${group.id}`}
                                    label={group.name}
                                    description={group.options}
                                    checked={data.modifier_group_ids.includes(
                                        group.id,
                                    )}
                                    onChange={(e) =>
                                        setData(
                                            'modifier_group_ids',
                                            e.target.checked
                                                ? [
                                                      ...data.modifier_group_ids,
                                                      group.id,
                                                  ]
                                                : data.modifier_group_ids.filter(
                                                      (id) => id !== group.id,
                                                  ),
                                        )
                                    }
                                />
                            ))}
                        </CardBody>
                    </Card>
                </div>
                <Card className="self-start">
                    <CardBody className="flex flex-col gap-3 text-sm">
                        <div className="flex justify-between">
                            <span className="text-slate-500">Price</span>
                            <span className="tabular-nums">
                                {formatMoney(price)}
                            </span>
                        </div>
                        <div className="flex justify-between">
                            <span className="text-slate-500">Recipe cost</span>
                            <span className="tabular-nums">
                                {formatMoney(cost)}
                            </span>
                        </div>
                        {price > 0 && data.ingredients.length > 0 && (
                            <div className="flex justify-between font-medium">
                                <span>Food cost</span>
                                <span className="tabular-nums">
                                    {((cost / price) * 100).toFixed(1)}%
                                </span>
                            </div>
                        )}
                        <Button type="submit" disabled={processing}>
                            Save
                        </Button>
                    </CardBody>
                </Card>
            </form>
        </>
    );
}
