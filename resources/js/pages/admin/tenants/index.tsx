import { Link, router } from '@inertiajs/react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { SubscriptionStatusBadge } from '@/components/billing/status-badge';
import { PageHeader } from '@/components/page-header';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatMoney } from '@/lib/format';
import { index, show } from '@/routes/admin/tenants';

type TenantRow = {
    id: string;
    name: string;
    owner_email: string;
    status: string;
    status_label: string;
    plan_label: string;
    ends_at: string | null;
    days_left: number | null;
    created_at: string;
};

type Props = {
    tenants: TenantRow[];
    filters: { search: string; status: string };
    statuses: { value: string; label: string }[];
    stats: {
        total: number;
        by_status: Record<string, number>;
        monthly_recurring: string;
        collected_this_month: string;
    };
};

export default function TenantsIndex({
    tenants,
    filters,
    statuses,
    stats,
}: Props) {
    const [search, setSearch] = useState(filters.search);

    function apply(next: Partial<Props['filters']>) {
        router.get(
            index.url(),
            { ...filters, search, ...next },
            { preserveState: true, replace: true },
        );
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        apply({});
    }

    const tiles = [
        { label: 'Businesses', value: String(stats.total) },
        {
            label: 'Paying',
            value: String(stats.by_status.active ?? 0),
        },
        {
            label: 'On trial',
            value: String(stats.by_status.trialing ?? 0),
        },
        {
            label: 'Overdue or read-only',
            value: String(
                (stats.by_status.grace ?? 0) + (stats.by_status.read_only ?? 0),
            ),
        },
        {
            label: 'Monthly recurring',
            value: formatMoney(stats.monthly_recurring),
        },
        {
            label: 'Collected this month',
            value: formatMoney(stats.collected_this_month),
        },
    ];

    return (
        <>
            <PageHeader
                title="Businesses"
                description="Every business signed up to Pulsar, and its subscription."
            />

            <div className="mb-6 grid grid-cols-2 gap-3 md:grid-cols-3 xl:grid-cols-6">
                {tiles.map((tile) => (
                    <Card key={tile.label} className="p-4">
                        <p className="text-xs text-slate-500">{tile.label}</p>
                        <p className="mt-1 text-xl font-semibold text-slate-900">
                            {tile.value}
                        </p>
                    </Card>
                ))}
            </div>

            <Card>
                <form
                    onSubmit={submit}
                    className="flex flex-wrap gap-2 border-b border-slate-100 p-4"
                >
                    <Input
                        placeholder="Search name, address or owner email"
                        className="max-w-xs"
                        value={search}
                        onChange={(e) => setSearch(e.target.value)}
                    />
                    <Select
                        aria-label="Status"
                        className="w-48"
                        value={filters.status}
                        onChange={(e) => apply({ status: e.target.value })}
                    >
                        <option value="">All statuses</option>
                        {statuses.map((status) => (
                            <option key={status.value} value={status.value}>
                                {status.label}
                            </option>
                        ))}
                    </Select>
                    <Button type="submit" variant="secondary">
                        Search
                    </Button>
                </form>
                <Table>
                    <THead>
                        <TR>
                            <TH>Business</TH>
                            <TH>Owner</TH>
                            <TH>Status</TH>
                            <TH>Plan</TH>
                            <TH>Ends</TH>
                            <TH>Signed up</TH>
                        </TR>
                    </THead>
                    <TBody>
                        {tenants.length === 0 && (
                            <TR>
                                <TD colSpan={6} className="text-slate-500">
                                    No businesses found.
                                </TD>
                            </TR>
                        )}
                        {tenants.map((tenant) => (
                            <TR key={tenant.id}>
                                <TD>
                                    <Link
                                        href={show.url(tenant.id)}
                                        className="font-medium text-primary hover:underline"
                                    >
                                        {tenant.name}
                                    </Link>
                                    <p className="text-xs text-slate-500">
                                        {tenant.id}
                                    </p>
                                </TD>
                                <TD>{tenant.owner_email || '—'}</TD>
                                <TD>
                                    <SubscriptionStatusBadge
                                        status={tenant.status}
                                        label={tenant.status_label}
                                    />
                                </TD>
                                <TD>{tenant.plan_label}</TD>
                                <TD>
                                    {tenant.ends_at ?? '—'}
                                    {tenant.days_left !== null &&
                                        tenant.days_left > 0 && (
                                            <span className="text-slate-500">
                                                {' '}
                                                ({tenant.days_left}d)
                                            </span>
                                        )}
                                </TD>
                                <TD>{tenant.created_at}</TD>
                            </TR>
                        ))}
                    </TBody>
                </Table>
            </Card>
        </>
    );
}
