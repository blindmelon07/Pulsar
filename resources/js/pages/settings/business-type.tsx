import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { cn } from '@/lib/utils';
import { update } from '@/routes/settings/business-type';
import type { Option } from '@/types';

const descriptions: Record<string, string> = {
    retail: 'Sell at the counter, on quotation or by delivery.',
    restaurant:
        'Adds tables and tabs, kitchen and bar tickets, modifiers, recipes and a service charge. Everything else stays available.',
};

export default function BusinessTypeSettings({
    businessType,
    serviceChargePercent,
    businessTypes,
}: {
    businessType: string;
    serviceChargePercent: number;
    businessTypes: Option[];
}) {
    const { data, setData, put, processing, errors, isDirty } = useForm({
        business_type: businessType,
        service_charge_percent: String(serviceChargePercent),
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        put(update.url(), { preserveScroll: true });
    }

    return (
        <>
            <PageHeader
                title="Business type"
                description="Choose which tools your staff see."
            />
            <form onSubmit={submit} className="grid max-w-2xl gap-6">
                <Card>
                    <CardHeader title="What do you run?" />
                    <CardBody className="grid gap-3">
                        {businessTypes.map((type) => (
                            <label
                                key={type.value}
                                className={cn(
                                    'flex cursor-pointer items-start gap-3 rounded-lg border p-4',
                                    data.business_type === type.value
                                        ? 'border-primary bg-primary-soft'
                                        : 'border-slate-200 hover:bg-slate-50',
                                )}
                            >
                                <input
                                    type="radio"
                                    name="business_type"
                                    value={type.value}
                                    checked={data.business_type === type.value}
                                    onChange={() =>
                                        setData('business_type', type.value)
                                    }
                                    className="mt-1 accent-primary"
                                />
                                <span className="text-sm">
                                    <span className="font-medium text-slate-900">
                                        {type.label}
                                    </span>
                                    <span className="block text-slate-600">
                                        {descriptions[type.value]}
                                    </span>
                                </span>
                            </label>
                        ))}
                        {errors.business_type && (
                            <p className="text-sm text-red-600">
                                {errors.business_type}
                            </p>
                        )}
                    </CardBody>
                </Card>
                {data.business_type === 'restaurant' && (
                    <Card>
                        <CardHeader title="Service charge" />
                        <CardBody>
                            <Field
                                label="Percent of the bill"
                                htmlFor="service_charge_percent"
                                error={errors.service_charge_percent}
                                hint="Added to new dine-in orders after discounts. Staff can change it per order. Enter 0 for none."
                            >
                                <Input
                                    id="service_charge_percent"
                                    type="number"
                                    min="0"
                                    max="100"
                                    step="0.01"
                                    className="max-w-40"
                                    value={data.service_charge_percent}
                                    onChange={(e) =>
                                        setData(
                                            'service_charge_percent',
                                            e.target.value,
                                        )
                                    }
                                />
                            </Field>
                        </CardBody>
                    </Card>
                )}
                <Button
                    type="submit"
                    disabled={processing || !isDirty}
                    className="justify-self-start"
                >
                    Save
                </Button>
            </form>
        </>
    );
}
