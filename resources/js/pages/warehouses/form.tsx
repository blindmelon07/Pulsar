import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardBody } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select, Textarea } from '@/components/ui/input';
import { index, store, update } from '@/routes/warehouses';
import type { Option, Warehouse, WarehouseType } from '@/types';

export default function WarehouseForm({
    warehouse,
    types,
}: {
    warehouse: Warehouse | null;
    types: Option[];
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        code: warehouse?.code ?? '',
        name: warehouse?.name ?? '',
        type: warehouse?.type ?? ('main' as WarehouseType),
        address: warehouse?.address ?? '',
        is_active: warehouse?.is_active ?? true,
    });

    function submit(event: FormEvent) {
        event.preventDefault();

        if (warehouse) {
            put(update.url(warehouse.id));
        } else {
            post(store.url());
        }
    }

    return (
        <>
            <PageHeader
                title={warehouse ? warehouse.name : 'New warehouse'}
                backHref={index.url()}
            />

            <Card className="max-w-2xl">
                <CardBody>
                    <form
                        onSubmit={submit}
                        className="grid gap-4 sm:grid-cols-2"
                    >
                        <Field
                            label="Code"
                            htmlFor="code"
                            error={errors.code}
                            required
                        >
                            <Input
                                id="code"
                                placeholder="WH-MAIN"
                                value={data.code}
                                onChange={(e) =>
                                    setData('code', e.target.value)
                                }
                            />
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
                                    setData(
                                        'type',
                                        e.target.value as WarehouseType,
                                    )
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
                            />
                        </Field>
                        {data.type !== 'van' && (
                            <Field
                                label="Address"
                                htmlFor="address"
                                error={errors.address}
                                className="sm:col-span-2"
                            >
                                <Textarea
                                    id="address"
                                    value={data.address}
                                    onChange={(e) =>
                                        setData('address', e.target.value)
                                    }
                                />
                            </Field>
                        )}
                        {data.type === 'van' && (
                            <p className="rounded-lg bg-amber-50 p-3 text-sm text-amber-800 sm:col-span-2">
                                Linking a van to a vehicle and driver comes with
                                the fleet and routing module.
                            </p>
                        )}
                        <Checkbox
                            id="is_active"
                            label="Active"
                            description="Inactive warehouses cannot receive stock adjustments."
                            checked={data.is_active}
                            onChange={(e) =>
                                setData('is_active', e.target.checked)
                            }
                            className="sm:col-span-2"
                        />
                        <div className="sm:col-span-2">
                            <Button type="submit" disabled={processing}>
                                {warehouse
                                    ? 'Save changes'
                                    : 'Create warehouse'}
                            </Button>
                        </div>
                    </form>
                </CardBody>
            </Card>
        </>
    );
}
