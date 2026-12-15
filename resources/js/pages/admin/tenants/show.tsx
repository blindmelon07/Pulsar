import { router, useForm } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { SubscriptionStatusBadge } from '@/components/billing/status-badge';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Field } from '@/components/ui/field';
import { Input, Select } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatDateTime, formatMoney } from '@/lib/format';
import { download as downloadBackup } from '@/routes/admin/backups';
import {
    destroy,
    index,
    suspend,
    unsuspend,
    update,
} from '@/routes/admin/tenants';
import { store as storeBackup } from '@/routes/admin/tenants/backups';
import { store as storePayment } from '@/routes/admin/tenants/payments';

type Tenant = {
    id: string;
    name: string;
    owner_email: string;
    status: string;
    status_label: string;
    plan_label: string;
    ends_at: string | null;
    days_left: number | null;
    created_at: string;
    domains: string[];
    database: string;
    paid_plan: string | null;
    trial_ends_at: string | null;
    paid_until: string | null;
    suspended_at: string | null;
    suspension_reason: string | null;
};

type PlanRow = {
    value: string;
    label: string;
    monthly_price: string;
    yearly_price: string;
};

type Payment = {
    id: number;
    plan: string;
    months: number;
    amount: string;
    status: string;
    method: string;
    reference: string | null;
    notes: string | null;
    period_start: string | null;
    period_end: string | null;
    paid_at: string | null;
    created_at: string;
};

type Backup = {
    id: number;
    kind: string;
    file: string;
    size: number;
    created_at: string;
};

function formatSize(bytes: number): string {
    return bytes >= 1048576
        ? `${(bytes / 1048576).toFixed(1)} MB`
        : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}

export default function TenantShow({
    tenant,
    plans,
    payments,
    backups,
    keepDays,
}: {
    tenant: Tenant;
    plans: PlanRow[];
    payments: Payment[];
    backups: Backup[];
    keepDays: number;
}) {
    const [backingUp, setBackingUp] = useState(false);
    const deleteForm = useForm({ confirm: '' });

    function deleteBusiness(event: FormEvent) {
        event.preventDefault();
        deleteForm.delete(destroy.url(tenant.id), { preserveScroll: true });
    }

    const subscriptionForm = useForm({
        plan: tenant.paid_plan ?? '',
        trial_ends_at: tenant.trial_ends_at ?? '',
        paid_until: tenant.paid_until ?? '',
    });
    const paymentForm = useForm({
        plan: tenant.paid_plan ?? plans[0]?.value ?? '',
        months: '1',
        amount:
            plans.find((plan) => plan.value === tenant.paid_plan)
                ?.monthly_price ??
            plans[0]?.monthly_price ??
            '0',
        reference: '',
        notes: '',
    });
    const [reason, setReason] = useState('');

    function priceFor(plan: string, months: string): string {
        const row = plans.find((candidate) => candidate.value === plan);

        if (!row) {
            return paymentForm.data.amount;
        }

        return months === '12'
            ? row.yearly_price
            : (Number(row.monthly_price) * Number(months || 1)).toFixed(2);
    }

    function saveSubscription(event: FormEvent) {
        event.preventDefault();
        subscriptionForm.transform((data) => ({
            plan: data.plan || null,
            trial_ends_at: data.trial_ends_at || null,
            paid_until: data.paid_until || null,
        }));
        subscriptionForm.put(update.url(tenant.id), { preserveScroll: true });
    }

    function recordPayment(event: FormEvent) {
        event.preventDefault();
        paymentForm.post(storePayment.url(tenant.id), {
            preserveScroll: true,
            onSuccess: () => paymentForm.reset('reference', 'notes'),
        });
    }

    return (
        <>
            <PageHeader
                title={tenant.name}
                description={`${tenant.domains.join(', ')} · database ${tenant.database} · signed up ${tenant.created_at}`}
                backHref={index.url()}
            />

            <div className="grid gap-6 lg:grid-cols-3">
                <div className="flex flex-col gap-6 lg:col-span-2">
                    <Card>
                        <CardBody className="flex flex-wrap gap-x-8 gap-y-3">
                            <div>
                                <p className="text-xs text-slate-500 uppercase">
                                    Status
                                </p>
                                <SubscriptionStatusBadge
                                    status={tenant.status}
                                    label={tenant.status_label}
                                />
                            </div>
                            <div>
                                <p className="text-xs text-slate-500 uppercase">
                                    Plan in use
                                </p>
                                <p className="font-medium">
                                    {tenant.plan_label}
                                </p>
                            </div>
                            <div>
                                <p className="text-xs text-slate-500 uppercase">
                                    Access ends
                                </p>
                                <p className="font-medium">
                                    {tenant.ends_at ?? '—'}
                                </p>
                            </div>
                            <div>
                                <p className="text-xs text-slate-500 uppercase">
                                    Owner
                                </p>
                                <p className="font-medium">
                                    {tenant.owner_email || '—'}
                                </p>
                            </div>
                        </CardBody>
                    </Card>

                    <Card>
                        <CardHeader
                            title="Payments"
                            description="PayMongo checkouts and payments recorded here."
                        />
                        {payments.length === 0 ? (
                            <CardBody className="text-sm text-slate-500">
                                No payments yet.
                            </CardBody>
                        ) : (
                            <Table>
                                <THead>
                                    <TR>
                                        <TH>Date</TH>
                                        <TH>Plan</TH>
                                        <TH>Status</TH>
                                        <TH>Covers</TH>
                                        <TH>Reference</TH>
                                        <TH className="text-right">Amount</TH>
                                    </TR>
                                </THead>
                                <TBody>
                                    {payments.map((payment) => (
                                        <TR key={payment.id}>
                                            <TD>
                                                {formatDateTime(
                                                    payment.paid_at ??
                                                        payment.created_at,
                                                )}
                                            </TD>
                                            <TD>
                                                {payment.plan} ·{' '}
                                                {payment.months} mo
                                            </TD>
                                            <TD>
                                                <Badge
                                                    tone={
                                                        payment.status ===
                                                        'paid'
                                                            ? 'green'
                                                            : 'gray'
                                                    }
                                                >
                                                    {payment.status}
                                                </Badge>{' '}
                                                <span className="text-xs text-slate-500">
                                                    {payment.method}
                                                </span>
                                            </TD>
                                            <TD>
                                                {payment.period_start
                                                    ? `${payment.period_start} to ${payment.period_end}`
                                                    : '—'}
                                            </TD>
                                            <TD className="text-slate-500">
                                                {payment.reference ?? '—'}
                                                {payment.notes && (
                                                    <p className="text-xs">
                                                        {payment.notes}
                                                    </p>
                                                )}
                                            </TD>
                                            <TD className="text-right">
                                                {formatMoney(payment.amount)}
                                            </TD>
                                        </TR>
                                    ))}
                                </TBody>
                            </Table>
                        )}
                    </Card>

                    <Card>
                        <CardHeader
                            title="Backups"
                            description={`Database and uploaded files, zipped. Taken nightly; kept ${keepDays} days.`}
                            actions={
                                <Button
                                    size="sm"
                                    variant="outline"
                                    disabled={backingUp}
                                    onClick={() =>
                                        router.post(
                                            storeBackup.url(tenant.id),
                                            {},
                                            {
                                                preserveScroll: true,
                                                onStart: () =>
                                                    setBackingUp(true),
                                                onFinish: () =>
                                                    setBackingUp(false),
                                            },
                                        )
                                    }
                                >
                                    {backingUp ? 'Backing up…' : 'Back up now'}
                                </Button>
                            }
                        />
                        {backups.length === 0 ? (
                            <CardBody className="text-sm text-slate-500">
                                No backups yet.
                            </CardBody>
                        ) : (
                            <Table>
                                <THead>
                                    <TR>
                                        <TH>Taken</TH>
                                        <TH>Kind</TH>
                                        <TH className="text-right">Size</TH>
                                        <TH />
                                    </TR>
                                </THead>
                                <TBody>
                                    {backups.map((backup) => (
                                        <TR key={backup.id}>
                                            <TD>
                                                {formatDateTime(
                                                    backup.created_at,
                                                )}
                                            </TD>
                                            <TD className="capitalize">
                                                {backup.kind}
                                            </TD>
                                            <TD className="text-right">
                                                {formatSize(backup.size)}
                                            </TD>
                                            <TD className="text-right">
                                                <a
                                                    href={downloadBackup.url(
                                                        backup.id,
                                                    )}
                                                    className="font-medium text-primary hover:underline"
                                                >
                                                    Download
                                                </a>
                                            </TD>
                                        </TR>
                                    ))}
                                </TBody>
                            </Table>
                        )}
                    </Card>
                </div>

                <div className="flex flex-col gap-6">
                    <Card>
                        <CardHeader
                            title="Record a payment"
                            description="Bank transfer or cash. Adds the months after the current period."
                        />
                        <form onSubmit={recordPayment}>
                            <CardBody className="flex flex-col gap-3">
                                <div className="grid grid-cols-2 gap-3">
                                    <Field
                                        label="Plan"
                                        htmlFor="payment_plan"
                                        error={paymentForm.errors.plan}
                                    >
                                        <Select
                                            id="payment_plan"
                                            value={paymentForm.data.plan}
                                            onChange={(e) =>
                                                paymentForm.setData((data) => ({
                                                    ...data,
                                                    plan: e.target.value,
                                                    amount: priceFor(
                                                        e.target.value,
                                                        data.months,
                                                    ),
                                                }))
                                            }
                                        >
                                            {plans.map((plan) => (
                                                <option
                                                    key={plan.value}
                                                    value={plan.value}
                                                >
                                                    {plan.label}
                                                </option>
                                            ))}
                                        </Select>
                                    </Field>
                                    <Field
                                        label="Months"
                                        htmlFor="payment_months"
                                        error={paymentForm.errors.months}
                                    >
                                        <Input
                                            id="payment_months"
                                            type="number"
                                            min={1}
                                            max={36}
                                            value={paymentForm.data.months}
                                            onChange={(e) =>
                                                paymentForm.setData((data) => ({
                                                    ...data,
                                                    months: e.target.value,
                                                    amount: priceFor(
                                                        data.plan,
                                                        e.target.value,
                                                    ),
                                                }))
                                            }
                                        />
                                    </Field>
                                </div>
                                <Field
                                    label="Amount received"
                                    htmlFor="payment_amount"
                                    error={paymentForm.errors.amount}
                                >
                                    <Input
                                        id="payment_amount"
                                        type="number"
                                        step="0.01"
                                        min={0}
                                        value={paymentForm.data.amount}
                                        onChange={(e) =>
                                            paymentForm.setData(
                                                'amount',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Reference"
                                    htmlFor="payment_reference"
                                    error={paymentForm.errors.reference}
                                >
                                    <Input
                                        id="payment_reference"
                                        placeholder="Bank reference or OR no."
                                        value={paymentForm.data.reference}
                                        onChange={(e) =>
                                            paymentForm.setData(
                                                'reference',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Notes"
                                    htmlFor="payment_notes"
                                    error={paymentForm.errors.notes}
                                >
                                    <Input
                                        id="payment_notes"
                                        value={paymentForm.data.notes}
                                        onChange={(e) =>
                                            paymentForm.setData(
                                                'notes',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Button
                                    type="submit"
                                    disabled={paymentForm.processing}
                                >
                                    Record payment
                                </Button>
                            </CardBody>
                        </form>
                    </Card>

                    <Card>
                        <CardHeader
                            title="Adjust subscription"
                            description="Set dates directly for free time or corrections. Leave blank to clear."
                        />
                        <form onSubmit={saveSubscription}>
                            <CardBody className="flex flex-col gap-3">
                                <Field
                                    label="Paid plan"
                                    htmlFor="plan"
                                    error={subscriptionForm.errors.plan}
                                >
                                    <Select
                                        id="plan"
                                        value={subscriptionForm.data.plan}
                                        onChange={(e) =>
                                            subscriptionForm.setData(
                                                'plan',
                                                e.target.value,
                                            )
                                        }
                                    >
                                        <option value="">
                                            None (trial only)
                                        </option>
                                        {plans.map((plan) => (
                                            <option
                                                key={plan.value}
                                                value={plan.value}
                                            >
                                                {plan.label}
                                            </option>
                                        ))}
                                    </Select>
                                </Field>
                                <Field
                                    label="Paid until"
                                    htmlFor="paid_until"
                                    error={subscriptionForm.errors.paid_until}
                                >
                                    <Input
                                        id="paid_until"
                                        type="date"
                                        value={subscriptionForm.data.paid_until}
                                        onChange={(e) =>
                                            subscriptionForm.setData(
                                                'paid_until',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Field
                                    label="Trial ends"
                                    htmlFor="trial_ends_at"
                                    error={
                                        subscriptionForm.errors.trial_ends_at
                                    }
                                >
                                    <Input
                                        id="trial_ends_at"
                                        type="date"
                                        value={
                                            subscriptionForm.data.trial_ends_at
                                        }
                                        onChange={(e) =>
                                            subscriptionForm.setData(
                                                'trial_ends_at',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Button
                                    type="submit"
                                    variant="outline"
                                    disabled={subscriptionForm.processing}
                                >
                                    Save
                                </Button>
                            </CardBody>
                        </form>
                    </Card>

                    <Card>
                        <CardHeader
                            title={
                                tenant.suspended_at
                                    ? 'Suspended'
                                    : 'Suspend access'
                            }
                            description={
                                tenant.suspended_at
                                    ? `Since ${formatDateTime(tenant.suspended_at)}${tenant.suspension_reason ? `: ${tenant.suspension_reason}` : ''}`
                                    : 'Blocks every user of this business. Data is kept.'
                            }
                        />
                        <CardBody className="flex flex-col gap-3">
                            {tenant.suspended_at ? (
                                <Button
                                    variant="outline"
                                    onClick={() =>
                                        router.post(
                                            unsuspend.url(tenant.id),
                                            {},
                                            { preserveScroll: true },
                                        )
                                    }
                                >
                                    Restore access
                                </Button>
                            ) : (
                                <>
                                    <Input
                                        aria-label="Reason shown to the business"
                                        placeholder="Reason shown to the business (optional)"
                                        value={reason}
                                        onChange={(e) =>
                                            setReason(e.target.value)
                                        }
                                    />
                                    <Button
                                        variant="danger"
                                        onClick={() => {
                                            if (
                                                window.confirm(
                                                    `Suspend ${tenant.name}? Its users will be locked out.`,
                                                )
                                            ) {
                                                router.post(
                                                    suspend.url(tenant.id),
                                                    { reason },
                                                    { preserveScroll: true },
                                                );
                                            }
                                        }}
                                    >
                                        Suspend
                                    </Button>
                                </>
                            )}
                        </CardBody>
                    </Card>

                    <Card className="border-red-200">
                        <CardHeader
                            title="Delete business"
                            description="Takes a final backup, then permanently deletes the business, its database, files and payment records."
                        />
                        <form onSubmit={deleteBusiness}>
                            <CardBody className="flex flex-col gap-3">
                                <Field
                                    label={`Type ${tenant.id} to confirm`}
                                    htmlFor="confirm"
                                    error={deleteForm.errors.confirm}
                                >
                                    <Input
                                        id="confirm"
                                        autoComplete="off"
                                        value={deleteForm.data.confirm}
                                        onChange={(e) =>
                                            deleteForm.setData(
                                                'confirm',
                                                e.target.value,
                                            )
                                        }
                                    />
                                </Field>
                                <Button
                                    type="submit"
                                    variant="danger"
                                    disabled={
                                        deleteForm.processing ||
                                        deleteForm.data.confirm !== tenant.id
                                    }
                                >
                                    {deleteForm.processing
                                        ? 'Backing up and deleting…'
                                        : 'Delete permanently'}
                                </Button>
                            </CardBody>
                        </form>
                    </Card>
                </div>
            </div>
        </>
    );
}
