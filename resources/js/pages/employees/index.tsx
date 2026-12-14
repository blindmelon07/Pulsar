import { Link, useForm } from '@inertiajs/react';
import { FileText, HandCoins, Pencil, Plus, Search, Users } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge, StatusBadge } from '@/components/ui/badge';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useCan } from '@/hooks/use-can';
import { useFilters } from '@/hooks/use-filters';
import { formatMoney } from '@/lib/format';
import { certificate, create, edit, index } from '@/routes/employees';
import {
    show as showPayroll,
    store as storePayroll,
} from '@/routes/payroll-runs';
import type { Option, Paginated } from '@/types';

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
    separated_on: string | null;
    final_pay: { id: number; number: string; status_label: string } | null;
    leave: { vacation: Balance; sick: Balance };
};

function CertificateDialog({
    employee,
    onClose,
}: {
    employee: EmployeeRow;
    onClose: () => void;
}) {
    const [purpose, setPurpose] = useState('');
    const [compensation, setCompensation] = useState(false);

    function submit(event: FormEvent) {
        event.preventDefault();
        window.open(
            certificate.url(employee.id, {
                query: {
                    ...(purpose ? { purpose } : {}),
                    compensation: compensation ? 1 : 0,
                },
            }),
            '_blank',
        );
        onClose();
    }

    return (
        <Dialog
            open
            onClose={onClose}
            title={`Certificate of employment · ${employee.name}`}
            description="Opens a printable certificate on company letterhead. Issuing one is recorded in the audit log."
        >
            <form onSubmit={submit} className="grid gap-4">
                <Field
                    label="Purpose"
                    hint="Leave blank for “whatever legal purpose it may serve”"
                >
                    <Input
                        value={purpose}
                        maxLength={255}
                        placeholder="e.g. bank loan application"
                        onChange={(e) => setPurpose(e.target.value)}
                    />
                </Field>
                <Checkbox
                    id="coe_compensation"
                    label="Include basic compensation"
                    description="Usually asked for by banks and embassies."
                    checked={compensation}
                    onChange={(e) => setCompensation(e.target.checked)}
                />
                <div className="flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit">
                        <FileText />
                        Open certificate
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

function FinalPayDialog({
    employee,
    frequencies,
    onClose,
}: {
    employee: EmployeeRow;
    frequencies: Option[];
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        kind: 'final_pay',
        employee_id: employee.id,
        frequency: 'semi_monthly',
        pay_date: new Date().toISOString().slice(0, 10),
        notes: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(storePayroll.url());
    }

    return (
        <Dialog
            open
            onClose={onClose}
            title={`Final pay · ${employee.name}`}
            description={`Separated ${employee.separated_on}. Pays the salary for the pay period the separation falls in (unless a payroll already did), prorated 13th month and unused leave, deducts remaining loan balances and settles the year's tax.`}
        >
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                {errors.employee_id && (
                    <p className="text-sm text-red-600 sm:col-span-2">
                        {errors.employee_id}
                    </p>
                )}
                <Field
                    label="Last pay period"
                    error={errors.frequency}
                    hint="Matches how the employee was paid"
                >
                    <Select
                        value={data.frequency}
                        onChange={(e) => setData('frequency', e.target.value)}
                    >
                        {frequencies.map((frequency) => (
                            <option
                                key={frequency.value}
                                value={frequency.value}
                            >
                                {frequency.label}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Pay date" error={errors.pay_date} required>
                    <Input
                        type="date"
                        value={data.pay_date}
                        onChange={(e) => setData('pay_date', e.target.value)}
                    />
                </Field>
                <Field
                    label="Notes"
                    error={errors.notes}
                    className="sm:col-span-2"
                >
                    <Input
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                    />
                </Field>
                <div className="flex justify-end gap-2 sm:col-span-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Compute final pay
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

export default function EmployeesIndex({
    employees,
    filters: initialFilters,
    frequencies,
}: {
    employees: Paginated<EmployeeRow>;
    filters: { search: string; status: string };
    frequencies: Option[];
}) {
    const { filters, update } = useFilters(index.url(), initialFilters);
    const can = useCan();
    const [finalPayFor, setFinalPayFor] = useState<EmployeeRow | null>(null);
    const [certificateFor, setCertificateFor] = useState<EmployeeRow | null>(
        null,
    );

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
                                <TH className="w-24" />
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
                                        {employee.separated_on && (
                                            <p className="mt-0.5 text-xs text-slate-500">
                                                Left {employee.separated_on}
                                            </p>
                                        )}
                                        {employee.final_pay ? (
                                            <Link
                                                href={showPayroll.url(
                                                    employee.final_pay.id,
                                                )}
                                                className="text-xs font-medium text-primary hover:underline"
                                            >
                                                Final pay{' '}
                                                {employee.final_pay.number} (
                                                {
                                                    employee.final_pay
                                                        .status_label
                                                }
                                                )
                                            </Link>
                                        ) : (
                                            employee.separated_on &&
                                            can('payroll.manage') && (
                                                <Button
                                                    size="sm"
                                                    variant="outline"
                                                    className="mt-1"
                                                    onClick={() =>
                                                        setFinalPayFor(employee)
                                                    }
                                                >
                                                    <HandCoins />
                                                    Final pay
                                                </Button>
                                            )
                                        )}
                                    </TD>
                                    <TD>
                                        <div className="flex justify-end">
                                            <Button
                                                variant="ghost"
                                                size="icon"
                                                aria-label="Certificate of employment"
                                                title="Certificate of employment"
                                                onClick={() =>
                                                    setCertificateFor(employee)
                                                }
                                            >
                                                <FileText />
                                            </Button>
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
                                        </div>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={employees} />
            </Card>
            {certificateFor && (
                <CertificateDialog
                    key={certificateFor.id}
                    employee={certificateFor}
                    onClose={() => setCertificateFor(null)}
                />
            )}
            {finalPayFor && (
                <FinalPayDialog
                    key={finalPayFor.id}
                    employee={finalPayFor}
                    frequencies={frequencies}
                    onClose={() => setFinalPayFor(null)}
                />
            )}
        </>
    );
}
