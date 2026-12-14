import { Link, useForm } from '@inertiajs/react';
import { HandCoins, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import type { LoanStatus } from '@/components/payroll/loan-status';
import {
    loanStatusLabel,
    loanStatusTone,
} from '@/components/payroll/loan-status';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useFilters } from '@/hooks/use-filters';
import { formatMoney } from '@/lib/format';
import { index, show, store } from '@/routes/employee-loans';
import type { Option, Paginated } from '@/types';

type LoanRow = {
    id: number;
    number: string;
    employee: string;
    employee_id: number;
    type: string;
    type_label: string;
    principal: string;
    deduction_per_period: string;
    paid: string;
    balance: string;
    granted_on: string;
    starts_on: string;
    status: LoanStatus;
};

type EmployeeOption = { id: number; name: string };

function GrantLoanDialog({
    employees,
    types,
    companyTypes,
    open,
    onClose,
}: {
    employees: EmployeeOption[];
    types: Option[];
    companyTypes: string[];
    open: boolean;
    onClose: () => void;
}) {
    const today = new Date().toISOString().slice(0, 10);
    const { data, setData, post, processing, errors } = useForm({
        employee_id: employees[0] ? String(employees[0].id) : '',
        type: 'cash_advance',
        principal: '',
        deduction_per_period: '',
        granted_on: today,
        starts_on: today,
        reference: '',
        notes: '',
        from_register: false,
    });
    const isCompanyMoney = companyTypes.includes(data.type);
    const periods =
        Number(data.principal) > 0 && Number(data.deduction_per_period) > 0
            ? Math.ceil(
                  Number(data.principal) / Number(data.deduction_per_period),
              )
            : null;

    function submit(event: FormEvent) {
        event.preventDefault();
        post(store.url(), { onSuccess: onClose });
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title="New cash advance or loan"
            description="Deducted from each payroll whose period ends on or after the start date, until the balance is paid."
        >
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field
                    label="Employee"
                    error={errors.employee_id}
                    required
                    className="sm:col-span-2"
                >
                    <Select
                        value={data.employee_id}
                        onChange={(e) => setData('employee_id', e.target.value)}
                    >
                        {employees.map((item) => (
                            <option key={item.id} value={item.id}>
                                {item.name}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field
                    label="Type"
                    error={errors.type}
                    className="sm:col-span-2"
                    hint={
                        isCompanyMoney
                            ? undefined
                            : 'Collected through payroll and passed on with the monthly remittance.'
                    }
                >
                    <Select
                        value={data.type}
                        onChange={(e) => {
                            const value = e.target.value;
                            setData((current) => ({
                                ...current,
                                type: value,
                                from_register: companyTypes.includes(value)
                                    ? current.from_register
                                    : false,
                            }));
                        }}
                    >
                        {types.map((type) => (
                            <option key={type.value} value={type.value}>
                                {type.label}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Amount" error={errors.principal} required>
                    <Input
                        type="number"
                        min="0.01"
                        step="0.01"
                        value={data.principal}
                        onChange={(e) => setData('principal', e.target.value)}
                    />
                </Field>
                <Field
                    label="Deduction per payroll"
                    error={errors.deduction_per_period}
                    required
                    hint={
                        periods !== null
                            ? `About ${periods} payroll${periods === 1 ? '' : 's'}`
                            : undefined
                    }
                >
                    <Input
                        type="number"
                        min="0.01"
                        step="0.01"
                        value={data.deduction_per_period}
                        onChange={(e) =>
                            setData('deduction_per_period', e.target.value)
                        }
                    />
                </Field>
                <Field label="Granted on" error={errors.granted_on} required>
                    <Input
                        type="date"
                        value={data.granted_on}
                        onChange={(e) => setData('granted_on', e.target.value)}
                    />
                </Field>
                <Field
                    label="Deduct starting"
                    error={errors.starts_on}
                    required
                >
                    <Input
                        type="date"
                        value={data.starts_on}
                        onChange={(e) => setData('starts_on', e.target.value)}
                    />
                </Field>
                <Field label="Reference" error={errors.reference}>
                    <Input
                        value={data.reference}
                        placeholder="Voucher or loan no."
                        onChange={(e) => setData('reference', e.target.value)}
                    />
                </Field>
                <Field label="Notes" error={errors.notes}>
                    <Input
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                    />
                </Field>
                {isCompanyMoney && (
                    <div className="sm:col-span-2">
                        <Checkbox
                            id="from_register"
                            label="Paid out of my register drawer"
                            description="Records a cash-out on your open register session."
                            checked={data.from_register}
                            onChange={(e) =>
                                setData('from_register', e.target.checked)
                            }
                        />
                        {errors.from_register && (
                            <p className="mt-1 text-xs text-red-600">
                                {errors.from_register}
                            </p>
                        )}
                    </div>
                )}
                <div className="flex justify-end gap-2 sm:col-span-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Save
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

export default function EmployeeLoansIndex({
    loans,
    outstanding,
    employees,
    types,
    company_types: companyTypes,
    filters: initialFilters,
}: {
    loans: Paginated<LoanRow>;
    outstanding: string;
    employees: EmployeeOption[];
    types: Option[];
    company_types: string[];
    filters: { status: string; employee: number | null; type: string | null };
}) {
    const { filters, update } = useFilters(index.url(), initialFilters);
    const [open, setOpen] = useState(false);
    const [key, setKey] = useState(0);

    return (
        <>
            <PageHeader
                title="Cash advances and loans"
                description={`Outstanding balance: ${formatMoney(outstanding)}. Deductions are planned on each payroll and become final when the payroll is finalized.`}
                actions={
                    <Button
                        disabled={employees.length === 0}
                        onClick={() => {
                            setKey((value) => value + 1);
                            setOpen(true);
                        }}
                    >
                        <Plus />
                        New loan
                    </Button>
                }
            />
            <Card>
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
                    <Select
                        className="sm:w-40"
                        value={filters.status}
                        onChange={(e) => update('status', e.target.value)}
                    >
                        <option value="open">Open</option>
                        <option value="paid">Paid</option>
                        <option value="cancelled">Cancelled</option>
                    </Select>
                    <Select
                        className="sm:w-48"
                        value={filters.type ?? ''}
                        onChange={(e) => update('type', e.target.value || null)}
                    >
                        <option value="">All types</option>
                        {types.map((type) => (
                            <option key={type.value} value={type.value}>
                                {type.label}
                            </option>
                        ))}
                    </Select>
                    <Select
                        className="sm:w-72"
                        value={filters.employee ?? ''}
                        onChange={(e) =>
                            update(
                                'employee',
                                e.target.value ? Number(e.target.value) : null,
                            )
                        }
                    >
                        <option value="">All employees</option>
                        {employees.map((employee) => (
                            <option key={employee.id} value={employee.id}>
                                {employee.name}
                            </option>
                        ))}
                    </Select>
                </div>
                {loans.data.length === 0 ? (
                    <EmptyState icon={HandCoins} title="No loans found" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Loan</TH>
                                <TH>Employee</TH>
                                <TH className="text-right">Amount</TH>
                                <TH className="text-right">Per payroll</TH>
                                <TH className="text-right">Paid</TH>
                                <TH className="text-right">Balance</TH>
                                <TH>Status</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {loans.data.map((loan) => (
                                <TR key={loan.id}>
                                    <TD>
                                        <Link
                                            href={show.url(loan.id)}
                                            className="font-medium text-primary hover:underline"
                                        >
                                            {loan.number}
                                        </Link>
                                        <p className="text-xs text-slate-500">
                                            {loan.type_label} ·{' '}
                                            {loan.granted_on}
                                        </p>
                                    </TD>
                                    <TD>{loan.employee}</TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(loan.principal)}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(loan.deduction_per_period)}
                                    </TD>
                                    <TD className="text-right text-slate-500 tabular-nums">
                                        {formatMoney(loan.paid)}
                                    </TD>
                                    <TD className="text-right font-semibold tabular-nums">
                                        {formatMoney(loan.balance)}
                                    </TD>
                                    <TD>
                                        <Badge
                                            tone={loanStatusTone[loan.status]}
                                        >
                                            {loanStatusLabel[loan.status]}
                                        </Badge>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={loans} />
            </Card>
            <GrantLoanDialog
                key={key}
                employees={employees}
                types={types}
                companyTypes={companyTypes}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}
