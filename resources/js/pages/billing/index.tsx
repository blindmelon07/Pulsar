import { router, usePage } from '@inertiajs/react';
import { Check } from 'lucide-react';
import { useState } from 'react';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card, CardBody, CardHeader } from '@/components/ui/card';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatDateTime, formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';
import { checkout } from '@/routes/billing';
import type {
    PlanLimitKey,
    PlanLimits,
    PlanOption,
    Subscription,
    SubscriptionStatus,
} from '@/types/billing';

type Payment = {
    id: number;
    plan: string;
    months: number;
    amount: string;
    method: string;
    reference: string | null;
    period_start: string | null;
    period_end: string | null;
    paid_at: string | null;
};

type Props = {
    subscription: Subscription;
    paidPlan: string | null;
    plans: PlanOption[];
    limits: PlanLimits;
    moduleLabels: Record<string, string>;
    onlinePayments: boolean;
    graceDays: number;
    payments: Payment[];
};

const statusTones: Record<SubscriptionStatus, BadgeTone> = {
    trialing: 'blue',
    active: 'green',
    grace: 'amber',
    read_only: 'red',
    suspended: 'red',
};

const alwaysIncluded = [
    'POS, sales, quotations and returns',
    'Customers and statements',
    'Products and stock',
    'Expenses',
    'Sales, profit and inventory reports',
    'Users, roles and company settings',
];

const limitLabels: Record<PlanLimitKey, string> = {
    users: 'Active users',
    warehouses: 'Active warehouses',
};

function limitText(limit: number | null, singular: string): string {
    if (limit === null) {
        return `Unlimited ${singular}s`;
    }

    return limit === 1 ? `One ${singular}` : `Up to ${limit} ${singular}s`;
}

export default function BillingIndex({
    subscription,
    paidPlan,
    plans,
    limits,
    moduleLabels,
    onlinePayments,
    graceDays,
    payments,
}: Props) {
    const [months, setMonths] = useState<1 | 12>(1);
    const [processingPlan, setProcessingPlan] = useState<string | null>(null);
    const errors = usePage().props.errors as Record<string, string>;

    function pay(plan: string) {
        setProcessingPlan(plan);
        router.post(
            checkout.url(),
            { plan, months },
            { onFinish: () => setProcessingPlan(null) },
        );
    }

    return (
        <>
            <PageHeader
                title="Billing"
                description="Your plan, what it includes, and your payments."
            />

            <Card className="mb-6">
                <CardBody className="flex flex-wrap items-center gap-x-8 gap-y-3">
                    <div>
                        <p className="text-xs text-slate-500 uppercase">
                            Status
                        </p>
                        <Badge tone={statusTones[subscription.status]}>
                            {subscription.status_label}
                        </Badge>
                    </div>
                    <div>
                        <p className="text-xs text-slate-500 uppercase">
                            Plan in use
                        </p>
                        <p className="font-medium text-slate-900">
                            {subscription.plan_label}
                            {subscription.status === 'trialing' && ' (trial)'}
                        </p>
                    </div>
                    <div>
                        <p className="text-xs text-slate-500 uppercase">
                            {subscription.status === 'trialing'
                                ? 'Trial ends'
                                : 'Paid until'}
                        </p>
                        <p className="font-medium text-slate-900">
                            {subscription.ends_at ?? '—'}
                            {subscription.days_left !== null &&
                                subscription.days_left > 0 && (
                                    <span className="ml-1 text-sm font-normal text-slate-500">
                                        ({subscription.days_left} days left)
                                    </span>
                                )}
                        </p>
                    </div>
                    {(Object.keys(limitLabels) as PlanLimitKey[]).map((key) => {
                        const limit = limits.limits[key];
                        const used = limits.usage[key];

                        return (
                            <div key={key}>
                                <p className="text-xs text-slate-500 uppercase">
                                    {limitLabels[key]}
                                </p>
                                <p
                                    className={cn(
                                        'font-medium',
                                        limit !== null && used > limit
                                            ? 'text-red-600'
                                            : 'text-slate-900',
                                    )}
                                >
                                    {used}
                                    <span className="text-sm font-normal text-slate-500">
                                        {limit === null
                                            ? ' (no limit)'
                                            : ` of ${limit}`}
                                    </span>
                                </p>
                            </div>
                        );
                    })}
                    <p className="basis-full text-sm text-slate-500">
                        Paying adds time after your current trial or paid
                        period, so paying early never loses days. A new plan
                        applies right away. If a period ends unpaid you keep
                        full use for {graceDays} days, then the system turns
                        read-only until you renew.
                    </p>
                </CardBody>
            </Card>

            <div className="mb-4 flex items-center justify-between gap-4">
                <h2 className="text-lg font-semibold text-slate-900">
                    Choose a plan
                </h2>
                <div className="inline-flex rounded-lg border border-slate-200 bg-white p-0.5 text-sm">
                    {(
                        [
                            [1, 'Monthly'],
                            [12, 'Yearly (2 months free)'],
                        ] as const
                    ).map(([value, label]) => (
                        <button
                            key={value}
                            type="button"
                            onClick={() => setMonths(value)}
                            className={cn(
                                'rounded-md px-3 py-1.5',
                                months === value
                                    ? 'bg-primary font-medium text-white'
                                    : 'text-slate-600 hover:bg-slate-50',
                            )}
                        >
                            {label}
                        </button>
                    ))}
                </div>
            </div>

            {errors.plan && (
                <p className="mb-4 rounded-lg bg-red-50 px-4 py-3 text-sm text-red-700">
                    {errors.plan}
                </p>
            )}

            {!onlinePayments && (
                <p className="mb-4 rounded-lg bg-amber-50 px-4 py-3 text-sm text-amber-800">
                    Online payment is not set up yet. Please contact support to
                    pay by bank transfer.
                </p>
            )}

            <div className="mb-8 grid gap-4 lg:grid-cols-3">
                {plans.map((plan) => {
                    const isCurrent =
                        plan.value === paidPlan &&
                        subscription.status === 'active';
                    const problems = limits.problems[plan.value] ?? [];

                    return (
                        <Card
                            key={plan.value}
                            className={cn(
                                'flex flex-col',
                                isCurrent &&
                                    'border-primary ring-1 ring-primary',
                            )}
                        >
                            <CardBody className="flex flex-1 flex-col gap-4">
                                <div>
                                    <div className="flex items-center gap-2">
                                        <h3 className="text-lg font-semibold text-slate-900">
                                            {plan.label}
                                        </h3>
                                        {isCurrent && (
                                            <Badge tone="green">Current</Badge>
                                        )}
                                    </div>
                                    <p className="mt-1 text-sm text-slate-500">
                                        {plan.description}
                                    </p>
                                </div>
                                <p>
                                    <span className="text-2xl font-semibold text-slate-900">
                                        {formatMoney(
                                            months === 12
                                                ? plan.yearly_price
                                                : plan.monthly_price,
                                        )}
                                    </span>
                                    <span className="text-sm text-slate-500">
                                        {months === 12 ? ' / year' : ' / month'}
                                    </span>
                                </p>
                                <ul className="flex flex-1 flex-col gap-1.5 text-sm text-slate-700">
                                    {[
                                        ...alwaysIncluded,
                                        ...plan.modules.map(
                                            (module) => moduleLabels[module],
                                        ),
                                    ].map((feature) => (
                                        <li
                                            key={feature}
                                            className="flex gap-2"
                                        >
                                            <Check className="mt-0.5 size-4 shrink-0 text-emerald-600" />
                                            {feature}
                                        </li>
                                    ))}
                                    <li className="pl-6 text-slate-500">
                                        {limitText(plan.user_limit, 'user')}
                                    </li>
                                    <li className="pl-6 text-slate-500">
                                        {limitText(
                                            plan.warehouse_limit,
                                            'warehouse',
                                        )}
                                    </li>
                                </ul>
                                {problems.length > 0 && (
                                    <div className="rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800">
                                        {problems.map((problem) => (
                                            <p key={problem}>{problem}</p>
                                        ))}
                                    </div>
                                )}
                                <Button
                                    onClick={() => pay(plan.value)}
                                    disabled={
                                        !onlinePayments ||
                                        problems.length > 0 ||
                                        processingPlan !== null
                                    }
                                >
                                    {processingPlan === plan.value
                                        ? 'Opening PayMongo…'
                                        : isCurrent
                                          ? 'Renew'
                                          : `Pay for ${plan.label}`}
                                </Button>
                            </CardBody>
                        </Card>
                    );
                })}
            </div>

            <Card>
                <CardHeader
                    title="Payments"
                    description="Card, GCash and Maya payments go through PayMongo."
                />
                {payments.length === 0 ? (
                    <CardBody className="text-sm text-slate-500">
                        No payments yet.
                    </CardBody>
                ) : (
                    <Table>
                        <THead>
                            <TR>
                                <TH>Paid</TH>
                                <TH>Plan</TH>
                                <TH>Covers</TH>
                                <TH>Reference</TH>
                                <TH className="text-right">Amount</TH>
                            </TR>
                        </THead>
                        <TBody>
                            {payments.map((payment) => (
                                <TR key={payment.id}>
                                    <TD>{formatDateTime(payment.paid_at)}</TD>
                                    <TD>
                                        {payment.plan}
                                        <span className="text-slate-500">
                                            {' '}
                                            · {payment.months} mo
                                        </span>
                                    </TD>
                                    <TD>
                                        {payment.period_start} to{' '}
                                        {payment.period_end}
                                    </TD>
                                    <TD className="text-slate-500">
                                        {payment.reference ??
                                            (payment.method === 'manual'
                                                ? 'Manual'
                                                : '—')}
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
        </>
    );
}
