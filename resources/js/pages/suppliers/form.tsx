import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Textarea } from '@/components/ui/input';
import { destroy, index, store, update } from '@/routes/suppliers';
import type { Supplier } from '@/types';

export default function SupplierForm({
    supplier,
}: {
    supplier: Supplier | null;
}) {
    const { data, setData, post, put, processing, errors } = useForm({
        code: supplier?.code ?? '',
        name: supplier?.name ?? '',
        contact_person: supplier?.contact_person ?? '',
        phone: supplier?.phone ?? '',
        email: supplier?.email ?? '',
        address: supplier?.address ?? '',
        tin: supplier?.tin ?? '',
        payment_terms_days: String(supplier?.payment_terms_days ?? 0),
        notes: supplier?.notes ?? '',
        is_active: supplier?.is_active ?? true,
    });

    function submit(event: FormEvent) {
        event.preventDefault();

        if (supplier) {
            put(update.url(supplier.id));
        } else {
            post(store.url());
        }
    }

    return (
        <>
            <PageHeader
                title={supplier ? supplier.name : 'New supplier'}
                description={supplier ? supplier.code : undefined}
                backHref={index.url()}
                actions={
                    supplier && (
                        <ConfirmDelete
                            url={destroy.url(supplier.id)}
                            title="Delete supplier?"
                            message="The supplier is archived and hidden from lists. Consider marking them inactive instead."
                        />
                    )
                }
            />

            <form onSubmit={submit} className="grid gap-6 lg:grid-cols-3">
                <Card className="lg:col-span-2">
                    <CardHeader title="Supplier details" />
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
                                supplier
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
                                onChange={(e) => setData('tin', e.target.value)}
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
                                    setData('contact_person', e.target.value)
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
                    </CardBody>
                </Card>

                <Card>
                    <CardBody className="flex flex-col gap-4">
                        <Field
                            label="Payment terms (days)"
                            htmlFor="payment_terms_days"
                            error={errors.payment_terms_days}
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
                            {supplier ? 'Save changes' : 'Create supplier'}
                        </Button>
                    </CardBody>
                </Card>
            </form>
        </>
    );
}
