import { Link } from '@inertiajs/react';
import { Plus, Search, Truck, Upload } from 'lucide-react';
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
import { show as importPage } from '@/routes/imports';
import { create, edit, index, statement } from '@/routes/suppliers';
import type { Paginated, Supplier } from '@/types';

type SupplierRow = Pick<
    Supplier,
    | 'id'
    | 'code'
    | 'name'
    | 'contact_person'
    | 'phone'
    | 'email'
    | 'payment_terms_days'
    | 'is_active'
>;

export default function SuppliersIndex({
    suppliers,
    filters: initialFilters,
}: {
    suppliers: Paginated<SupplierRow>;
    filters: { search: string; status: string };
}) {
    const can = useCan();
    const canManage = can('suppliers.manage');
    const canSeeStatements = can('statements.view');
    const { filters, update } = useFilters(index.url(), initialFilters);

    return (
        <>
            <PageHeader
                title="Suppliers"
                description="Vendors you purchase stock from."
                actions={
                    canManage && (
                        <div className="flex gap-2">
                            <Link
                                href={importPage.url('suppliers')}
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
                                New supplier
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

                {suppliers.data.length === 0 ? (
                    <EmptyState icon={Truck} title="No suppliers found" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Supplier</TH>
                                <TH>Contact</TH>
                                <TH>Email</TH>
                                <TH>Terms</TH>
                                <TH>Status</TH>
                                <TH />
                            </tr>
                        </THead>
                        <TBody>
                            {suppliers.data.map((supplier) => (
                                <TR key={supplier.id}>
                                    <TD>
                                        {canManage ? (
                                            <Link
                                                href={edit.url(supplier.id)}
                                                className="font-medium text-slate-900 hover:text-primary"
                                            >
                                                {supplier.name}
                                            </Link>
                                        ) : (
                                            <span className="font-medium text-slate-900">
                                                {supplier.name}
                                            </span>
                                        )}
                                        <p className="text-xs text-slate-500">
                                            {supplier.code}
                                        </p>
                                    </TD>
                                    <TD>
                                        {supplier.contact_person ?? '—'}
                                        {supplier.phone && (
                                            <p className="text-xs text-slate-500">
                                                {supplier.phone}
                                            </p>
                                        )}
                                    </TD>
                                    <TD>{supplier.email ?? '—'}</TD>
                                    <TD>
                                        {supplier.payment_terms_days === 0
                                            ? 'Cash'
                                            : `${supplier.payment_terms_days} days`}
                                    </TD>
                                    <TD>
                                        <StatusBadge
                                            active={supplier.is_active}
                                        />
                                    </TD>
                                    <TD className="text-right">
                                        {canSeeStatements && (
                                            <Link
                                                href={statement.url(
                                                    supplier.id,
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
                <Pagination paginator={suppliers} />
            </Card>
        </>
    );
}
