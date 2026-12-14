import { Link } from '@inertiajs/react';
import { Pencil, Plus, Search, Users } from 'lucide-react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge, StatusBadge } from '@/components/ui/badge';
import { buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useFilters } from '@/hooks/use-filters';
import { formatMoney } from '@/lib/format';
import { create, edit, index } from '@/routes/employees';
import type { Paginated } from '@/types';

type Balance = { credits: string; used: string; remaining: string };

type EmployeeRow = {
    id: number;
    code: string;
    name: string;
    position: string | null;
    department: string | null;
    employment_type: string;
    pay_basis: string;
    rate: string;
    hired_on: string;
    user: string | null;
    agent_code: string | null;
    is_active: boolean;
    leave: { vacation: Balance; sick: Balance };
};

export default function EmployeesIndex({
    employees,
    filters: initialFilters,
}: {
    employees: Paginated<EmployeeRow>;
    filters: { search: string; status: string };
}) {
    const { filters, update } = useFilters(index.url(), initialFilters);

    return (
        <>
            <PageHeader
                title="Employees"
                description="Everyone on the payroll. Link an employee to a user login so they can use the time clock."
                actions={
                    <Link href={create.url()} className={buttonClasses()}>
                        <Plus />
                        New employee
                    </Link>
                }
            />
            <Card>
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
                    <div className="relative flex-1">
                        <Search className="pointer-events-none absolute top-1/2 left-3 size-4 -translate-y-1/2 text-slate-400" />
                        <Input
                            className="pl-9"
                            placeholder="Search name, code or position"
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
                {employees.data.length === 0 ? (
                    <EmptyState icon={Users} title="No employees found" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Employee</TH>
                                <TH>Position</TH>
                                <TH className="text-right">Rate</TH>
                                <TH>Leave left</TH>
                                <TH>Login</TH>
                                <TH>Status</TH>
                                <TH className="w-12" />
                            </tr>
                        </THead>
                        <TBody>
                            {employees.data.map((employee) => (
                                <TR key={employee.id}>
                                    <TD>
                                        <span className="font-medium text-slate-900">
                                            {employee.name}
                                        </span>
                                        <p className="text-xs text-slate-500">
                                            {employee.code} · since{' '}
                                            {employee.hired_on}
                                        </p>
                                    </TD>
                                    <TD>
                                        {employee.position ?? '—'}
                                        <p className="text-xs text-slate-500">
                                            {[
                                                employee.department,
                                                employee.employment_type,
                                            ]
                                                .filter(Boolean)
                                                .join(' · ')}
                                        </p>
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(employee.rate)}
                                        <p className="text-xs text-slate-500">
                                            {employee.pay_basis === 'daily'
                                                ? 'per day'
                                                : 'per month'}
                                        </p>
                                    </TD>
                                    <TD className="text-sm text-slate-600">
                                        VL{' '}
                                        {Number(
                                            employee.leave.vacation.remaining,
                                        )}{' '}
                                        · SL{' '}
                                        {Number(employee.leave.sick.remaining)}
                                    </TD>
                                    <TD>
                                        {employee.user ?? (
                                            <span className="text-slate-400">
                                                None
                                            </span>
                                        )}
                                        {employee.agent_code && (
                                            <Badge
                                                tone="violet"
                                                className="ml-2"
                                            >
                                                Agent {employee.agent_code}
                                            </Badge>
                                        )}
                                    </TD>
                                    <TD>
                                        <StatusBadge
                                            active={employee.is_active}
                                        />
                                    </TD>
                                    <TD>
                                        <Link
                                            href={edit.url(employee.id)}
                                            aria-label="Edit"
                                            className={buttonClasses(
                                                'ghost',
                                                'icon',
                                            )}
                                        >
                                            <Pencil />
                                        </Link>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={employees} />
            </Card>
        </>
    );
}
