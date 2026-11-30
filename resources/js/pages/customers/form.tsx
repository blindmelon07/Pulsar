import { useForm } from '@inertiajs/react';
import { LocateFixed } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { LocationPicker } from '@/components/maps/location-picker';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select, Textarea } from '@/components/ui/input';
import { destroy, index, store, update } from '@/routes/customers';
import type { Customer, IdName } from '@/types';

export default function CustomerForm({
    customer,
    areas,
}: {
    customer: Customer | null;
    areas: IdName[];
}) {
    const { data, setData, post, put, processing, errors, transform } = useForm(
        {
            code: customer?.code ?? '',
            name: customer?.name ?? '',
            contact_person: customer?.contact_person ?? '',
            phone: customer?.phone ?? '',
            email: customer?.email ?? '',
            address: customer?.address ?? '',
            area_id: customer?.area_id ?? ('' as number | ''),
            tin: customer?.tin ?? '',
            payment_terms_days: String(customer?.payment_terms_days ?? 0),
            credit_limit: customer?.credit_limit ?? '0.00',
            latitude: customer?.latitude ?? '',
            longitude: customer?.longitude ?? '',
            notes: customer?.notes ?? '',
            is_active: customer?.is_active ?? true,
        },
    );
    const [locating, setLocating] = useState(false);

    function fillFromCurrentLocation() {
        if (!navigator.geolocation) {
            return;
        }

        setLocating(true);
        navigator.geolocation.getCurrentPosition(
            (position) => {
                setData((current) => ({
                    ...current,
                    latitude: position.coords.latitude.toFixed(7),
                    longitude: position.coords.longitude.toFixed(7),
                }));
                setLocating(false);
            },
            () => setLocating(false),
            { enableHighAccuracy: true, timeout: 10000 },
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        transform((current) => ({
            ...current,
            latitude: current.latitude || null,
            longitude: current.longitude || null,
        }));

        if (customer) {
            put(update.url(customer.id));
        } else {
            post(store.url());
        }
    }

    return (
        <>
            <PageHeader
                title={customer ? customer.name : 'New customer'}
                description={customer ? customer.code : undefined}
                backHref={index.url()}
                actions={
                    customer && (
                        <ConfirmDelete
                            url={destroy.url(customer.id)}
                            title="Delete customer?"
                            message="The customer is archived and hidden from lists. Consider marking them inactive instead."
                        />
                    )
                }
            />

            <form onSubmit={submit} className="grid gap-6 lg:grid-cols-3">
                <div className="flex flex-col gap-6 lg:col-span-2">
                    <Card>
                        <CardHeader title="Account" />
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
                                />
                            </Field>
                            <Field
                                label="Code"
                                htmlFor="code"
                                error={errors.code}
                                hint={
                                    customer
                                        ? undefined
                                        : 'Leave blank to generate one.'
                                }
                            >
                                <Input
                                    id="code"
                                    value={data.code}
                                    onChange={(e) =>
                                        setData('code', e.target.value)
                                    }
                                />
                            </Field>
                            <Field label="TIN" htmlFor="tin" error={errors.tin}>
                                <Input
                                    id="tin"
                                    value={data.tin}
                                    onChange={(e) =>
                                        setData('tin', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Contact person"
                                htmlFor="contact_person"
                                error={errors.contact_person}
                            >
                                <Input
                                    id="contact_person"
                                    value={data.contact_person}
                                    onChange={(e) =>
                                        setData(
                                            'contact_person',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Phone"
                                htmlFor="phone"
                                error={errors.phone}
                            >
                                <Input
                                    id="phone"
                                    type="tel"
                                    value={data.phone}
                                    onChange={(e) =>
                                        setData('phone', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Email"
                                htmlFor="email"
                                error={errors.email}
                                className="sm:col-span-2"
                            >
                                <Input
                                    id="email"
                                    type="email"
                                    value={data.email}
                                    onChange={(e) =>
                                        setData('email', e.target.value)
                                    }
                                />
                            </Field>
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
                            <Field
                                label="Area"
                                htmlFor="area_id"
                                error={
                                    (
                                        errors as Record<
                                            string,
                                            string | undefined
                                        >
                                    ).area_id
                                }
                                hint="Groups customers by territory for routes and agents."
                                className="sm:col-span-2"
                            >
                                <Select
                                    id="area_id"
                                    value={data.area_id}
                                    onChange={(e) =>
                                        setData(
                                            'area_id',
                                            e.target.value
                                                ? Number(e.target.value)
                                                : '',
                                        )
                                    }
                                >
                                    <option value="">No area</option>
                                    {areas.map((area) => (
                                        <option key={area.id} value={area.id}>
                                            {area.name}
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader
                            title="Map location"
                            description="Used to pin the customer on routes and to sort delivery stops."
                            actions={
                                <Button
                                    variant="outline"
                                    size="sm"
                                    onClick={fillFromCurrentLocation}
                                    disabled={locating}
                                >
                                    <LocateFixed />
                                    {locating ? 'Locating…' : 'Use my location'}
                                </Button>
                            }
                        />
                        <CardBody className="grid gap-4 sm:grid-cols-2">
                            <Field
                                label="Latitude"
                                htmlFor="latitude"
                                error={errors.latitude}
                            >
                                <Input
                                    id="latitude"
                                    inputMode="decimal"
                                    value={data.latitude}
                                    onChange={(e) =>
                                        setData('latitude', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Longitude"
                                htmlFor="longitude"
                                error={errors.longitude}
                            >
                                <Input
                                    id="longitude"
                                    inputMode="decimal"
                                    value={data.longitude}
                                    onChange={(e) =>
                                        setData('longitude', e.target.value)
                                    }
                                />
                            </Field>
                            <div className="sm:col-span-2">
                                <LocationPicker
                                    latitude={data.latitude}
                                    longitude={data.longitude}
                                    onChange={(latitude, longitude) =>
                                        setData((current) => ({
                                            ...current,
                                            latitude,
                                            longitude,
                                        }))
                                    }
                                />
                            </div>
                        </CardBody>
                    </Card>
                </div>

                <div className="flex flex-col gap-6">
                    <Card>
                        <CardHeader title="Credit" />
                        <CardBody className="flex flex-col gap-4">
                            <Field
                                label="Payment terms (days)"
                                htmlFor="payment_terms_days"
                                error={errors.payment_terms_days}
                                hint="0 means cash on delivery."
                            >
                                <Input
                                    id="payment_terms_days"
                                    type="number"
                                    min="0"
                                    max="365"
                                    value={data.payment_terms_days}
                                    onChange={(e) =>
                                        setData(
                                            'payment_terms_days',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                            <Field
                                label="Credit limit"
                                htmlFor="credit_limit"
                                error={errors.credit_limit}
                                hint="0 means no limit is enforced."
                            >
                                <Input
                                    id="credit_limit"
                                    type="number"
                                    step="0.01"
                                    min="0"
                                    value={data.credit_limit}
                                    onChange={(e) =>
                                        setData('credit_limit', e.target.value)
                                    }
                                />
                            </Field>
                            <Field
                                label="Notes"
                                htmlFor="notes"
                                error={errors.notes}
                            >
                                <Textarea
                                    id="notes"
                                    value={data.notes}
                                    onChange={(e) =>
                                        setData('notes', e.target.value)
                                    }
                                />
                            </Field>
                            <Checkbox
                                id="is_active"
                                label="Active"
                                checked={data.is_active}
                                onChange={(e) =>
                                    setData('is_active', e.target.checked)
                                }
                            />
                            <Button type="submit" disabled={processing}>
                                {customer ? 'Save changes' : 'Create customer'}
                            </Button>
                        </CardBody>
                    </Card>
                </div>
            </form>
        </>
    );
}
