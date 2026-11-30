import { useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Input, Select } from '@/components/ui/input';
import { useGeolocation } from '@/hooks/use-geolocation';
import { FieldLayout } from '@/layouts/field-layout';
import { formatMoney } from '@/lib/format';
import { store } from '@/routes/field/collect';
import type { Option } from '@/types';

type Invoice = {
    id: number;
    number: string;
    sold_at: string;
    due_date: string | null;
    is_overdue: boolean;
    balance: string;
};

type CollectForm = {
    method: string;
    reference: string;
    or_number: string;
    allocations: { sale_id: number; amount: string }[];
    cheque: { bank: string; cheque_number: string; cheque_date: string };
    latitude: string;
    longitude: string;
    return_to: string;
};

export default function FieldCollect({
    customer,
    invoices,
    methods,
    returnTo,
}: {
    customer: {
        id: number;
        code: string;
        name: string;
        address: string | null;
    };
    invoices: Invoice[];
    methods: Option[];
    returnTo: string;
    agentCode: string;
}) {
    const { locate, locating } = useGeolocation();
    const form = useForm<CollectForm>({
        method: 'cash',
        reference: '',
        or_number: '',
        allocations: invoices.map((invoice) => ({
            sale_id: invoice.id,
            amount: '',
        })),
        cheque: {
            bank: '',
            cheque_number: '',
            cheque_date: new Date().toISOString().slice(0, 10),
        },
        latitude: '',
        longitude: '',
        return_to: returnTo,
    });
    const { data, setData, processing, errors } = form;
    const errorMap = errors as Record<string, string | undefined>;
    const total = data.allocations.reduce(
        (sum, allocation) => sum + Number(allocation.amount || 0),
        0,
    );
    const owed = invoices.reduce(
        (sum, invoice) => sum + Number(invoice.balance),
        0,
    );

    function setAmount(index: number, amount: string) {
        setData(
            'allocations',
            data.allocations.map((allocation, position) =>
                position === index ? { ...allocation, amount } : allocation,
            ),
        );
    }

    /** Spread an amount across invoices, oldest first. */
    function applyAmount(value: string) {
        let remaining = Number(value || 0);
        setData(
            'allocations',
            invoices.map((invoice) => {
                const amount = Math.min(remaining, Number(invoice.balance));
                remaining = Math.round((remaining - amount) * 100) / 100;

                return {
                    sale_id: invoice.id,
                    amount: amount > 0 ? amount.toFixed(2) : '',
                };
            }),
        );
    }

    async function submit(event: FormEvent) {
        event.preventDefault();
        const point = await locate();
        form.transform((current) => ({
            ...current,
            latitude: point?.latitude ?? '',
            longitude: point?.longitude ?? '',
        }));
        form.post(store.url(customer.id));
    }

    return (
        <FieldLayout title={`Collect · ${customer.name}`} backHref={returnTo}>
            <Card className="p-4">
                <p className="font-semibold">{customer.name}</p>
                <p className="text-sm text-slate-500">
                    {customer.code} · owes{' '}
                    <span className="font-semibold text-amber-700">
                        {formatMoney(owed)}
                    </span>
                </p>
            </Card>

            {invoices.length === 0 ? (
                <Card className="p-6 text-center text-sm text-slate-500">
                    No open invoices. Nothing to collect.
                </Card>
            ) : (
                <form
                    onSubmit={(event) => void submit(event)}
                    className="flex flex-col gap-4"
                >
                    <Card className="flex flex-col gap-3 p-4">
                        <Field
                            label="Amount received"
                            hint="Applied to the oldest invoices first. Adjust per invoice below if needed."
                        >
                            <Input
                                type="number"
                                inputMode="decimal"
                                min="0"
                                step="0.01"
                                className="h-12 text-lg"
                                placeholder="0.00"
                                onChange={(e) => applyAmount(e.target.value)}
                            />
                        </Field>
                        <div className="divide-y divide-slate-100 rounded-lg border border-slate-200">
                            {invoices.map((invoice, index) => (
                                <label
                                    key={invoice.id}
                                    className="flex items-center gap-3 px-3 py-2"
                                >
                                    <span className="min-w-0 flex-1 text-sm">
                                        <span className="font-medium">
                                            {invoice.number}
                                        </span>
                                        {invoice.is_overdue && (
                                            <Badge tone="red" className="ml-1">
                                                Overdue
                                            </Badge>
                                        )}
                                        <span className="block text-xs text-slate-500">
                                            {invoice.sold_at}
                                            {invoice.due_date &&
                                                ` · due ${invoice.due_date}`}{' '}
                                            · balance{' '}
                                            {formatMoney(invoice.balance)}
                                        </span>
                                        {errorMap[
                                            `allocations.${index}.sale_id`
                                        ] && (
                                            <span className="block text-xs text-red-600">
                                                {
                                                    errorMap[
                                                        `allocations.${index}.sale_id`
                                                    ]
                                                }
                                            </span>
                                        )}
                                    </span>
                                    <Input
                                        type="number"
                                        inputMode="decimal"
                                        min="0"
                                        max={invoice.balance}
                                        step="0.01"
                                        className="h-10 w-28 text-right"
                                        value={data.allocations[index].amount}
                                        onChange={(e) =>
                                            setAmount(index, e.target.value)
                                        }
                                        aria-label={`Amount for ${invoice.number}`}
                                    />
                                </label>
                            ))}
                        </div>
                        {(errorMap.allocations || errorMap.amount) && (
                            <p className="text-sm text-red-600">
                                {errorMap.allocations ?? errorMap.amount}
                            </p>
                        )}
                    </Card>

                    <Card className="flex flex-col gap-3 p-4">
                        <div className="grid grid-cols-2 gap-3">
                            <Field label="Paid by">
                                <Select
                                    className="h-11"
                                    value={data.method}
                                    onChange={(e) =>
                                        setData('method', e.target.value)
                                    }
                                >
                                    {methods.map((method) => (
                                        <option
                                            key={method.value}
                                            value={method.value}
                                        >
                                            {method.label}
                                        </option>
                                    ))}
                                </Select>
                            </Field>
                            <Field
                                label="OR number"
                                error={errorMap.or_number}
                                required
                            >
                                <Input
                                    className="h-11"
                                    value={data.or_number}
                                    onChange={(e) =>
                                        setData('or_number', e.target.value)
                                    }
                                />
                            </Field>
                        </div>
                        {data.method === 'cheque' && (
                            <div className="grid grid-cols-2 gap-3">
                                <Field
                                    label="Bank"
                                    error={errorMap['cheque.bank']}
                                    required
                                >
                                    <Input
                                        value={data.cheque.bank}
                                        onChange={(e) =>
                                            setData('cheque', {
                                                ...data.cheque,
                                                bank: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Cheque no."
                                    error={errorMap['cheque.cheque_number']}
                                    required
                                >
                                    <Input
                                        value={data.cheque.cheque_number}
                                        onChange={(e) =>
                                            setData('cheque', {
                                                ...data.cheque,
                                                cheque_number: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Cheque date"
                                    error={errorMap['cheque.cheque_date']}
                                    hint="A future date makes it post-dated (PDC)."
                                    className="col-span-2"
                                    required
                                >
                                    <Input
                                        type="date"
                                        value={data.cheque.cheque_date}
                                        onChange={(e) =>
                                            setData('cheque', {
                                                ...data.cheque,
                                                cheque_date: e.target.value,
                                            })
                                        }
                                    />
                                </Field>
                            </div>
                        )}
                        {(data.method === 'gcash' ||
                            data.method === 'bank_transfer') && (
                            <Field
                                label="Reference no."
                                error={errorMap.reference}
                                required
                            >
                                <Input
                                    value={data.reference}
                                    onChange={(e) =>
                                        setData('reference', e.target.value)
                                    }
                                />
                            </Field>
                        )}
                    </Card>

                    <Button
                        type="submit"
                        className="h-14 text-base"
                        disabled={processing || locating || total <= 0}
                    >
                        {locating
                            ? 'Getting location…'
                            : `Record ${formatMoney(total)} collection`}
                    </Button>
                </form>
            )}
        </FieldLayout>
    );
}
