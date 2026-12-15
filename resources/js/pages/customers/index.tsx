import { Link } from '@inertiajs/react';
import { Building2, MapPin, Plus, Search, Upload } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { StatusBadge } from '@/components/ui/badge';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useCan } from '@/hooks/use-can';
import { useFilters } from '@/hooks/use-filters';
import { formatMoney } from '@/lib/format';
import { show as importPage } from '@/routes/imports';
import { create, edit, index, statement } from '@/routes/customers';
import type { Customer, Paginated } from '@/types';

type CustomerRow = Pick<
    Customer,
    | 'id'
    | 'code'
    | 'name'
    | 'contact_person'
    | 'phone'
    | 'payment_terms_days'
    | 'credit_limit'
    | 'latitude'
    | 'longitude'
    | 'is_active'
>;

export default function CustomersIndex({
    customers,
    filters: initialFilters,
}: {
    customers: Paginated<CustomerRow>;
    filters: { search: string; status: string };
}) {
    const can = useCan();
    const canManage = can('customers.manage');
    const canSeeStatements = can('statements.view');
    const { filters, update } = useFilters(index.url(), initialFilters);

    return (
        <>
            <PageHeader
                title="Customers"
                description="Accounts, payment terms and map locations for routing."
                actions={
                    canManage && (
                        <div className="flex gap-2">
                            <Link
                                href={importPage.url('customers')}
                                className={buttonClasses('secondary')}
                            >
                                <Upload />
                                Import CSV
                            </Link>
                            <Link
                                href={create.url()}
                                className={buttonClasses()}
                            >
                                <Plus />
                                New customer
                            </Link>
                        </div>
                    )
                }
            />

            <Card>
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
                    <div className="relative flex-1">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                        <Input
                            type="search"
                            placeholder="Search name, code or phone"
                            className="pl-9"
                            value={filters.search}
                            onChange={(e) =>
                                update('search', e.target.value, true)
                            }
                        />
                    </div>
                    <Select
                        className="sm:w-40"
                        value={filters.status}
                        onChange={(e) => update('status', e.target.value)}
                    >
                        <option value="active">Active</option>
                        <option value="inactive">Inactive</option>
                        <option value="all">All</option>
                    </Select>
                </div>

                {customers.data.length === 0 ? (
                    <EmptyState icon={Building2} title="No customers found" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Customer</TH>
                                <TH>Contact</TH>
                                <TH>Terms</TH>
                                <TH className="text-right">Credit limit</TH>
                                <TH>Status</TH>
                                <TH />
                            </tr>
                        </THead>
                        <TBody>
                            {customers.data.map((customer) => (
                                <TR key={customer.id}>
                                    <TD>
                                        <div className="flex items-center gap-1.5">
                                            {canManage ? (
                                                <Link
                                                    href={edit.url(customer.id)}
                                                    className="font-medium text-slate-900 hover:text-primary"
                                                >
                                                    {customer.name}
                                                </Link>
                                            ) : (
                                                <span className="font-medium text-slate-900">
                                                    {customer.name}
                                                </span>
                                            )}
                                            {customer.latitude && (
                                                <MapPin
                                                    className="size-3.5 text-slate-400"
                                                    aria-label="Has map location"
                                                />
                                            )}
                                        </div>
                                        <p className="text-xs text-slate-500">
                                            {customer.code}
                                        </p>
                                    </TD>
                                    <TD>
                                        {customer.contact_person ?? '—'}
                                        {customer.phone && (
                                            <p className="text-xs text-slate-500">
                                                {customer.phone}
                                            </p>
                                        )}
                                    </TD>
                                    <TD>
                                        {customer.payment_terms_days === 0
                                            ? 'Cash'
                                            : `${customer.payment_terms_days} days`}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {Number(customer.credit_limit) > 0
                                            ? formatMoney(customer.credit_limit)
                                            : '—'}
                                    </TD>
                                    <TD>
                                        <StatusBadge
                                            active={customer.is_active}
                                        />
                                    </TD>
                                    <TD className="text-right">
                                        {canSeeStatements && (
                                            <Link
                                                href={statement.url(
                                                    customer.id,
                                                )}
                                                className="text-sm text-primary hover:underline"
                                            >
                                                Statement
                                            </Link>
                                        )}
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={customers} />
            </Card>
        </>
    );
}
