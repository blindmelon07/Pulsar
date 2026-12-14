import { router, useForm } from '@inertiajs/react';
import { CalendarOff, Check, Plus, X } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import type { BadgeTone } from '@/components/ui/badge';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input, Select } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { useFilters } from '@/hooks/use-filters';
import { approve, cancel, index, reject, store } from '@/routes/leaves';
import type { Option, Paginated } from '@/types';

type LeaveRow = {
    id: number;
    employee: string;
    type: string;
    type_label: string;
    starts_on: string;
    ends_on: string;
    days: string;
    reason: string | null;
    status: string;
    status_label: string;
    filed_by: string;
    reviewed_by: string | null;
};

type EmployeeOption = {
    id: number;
    name: string;
    vacation_remaining: string;
    sick_remaining: string;
};

const tones: Record<string, BadgeTone> = {
    pending: 'amber',
    approved: 'green',
    rejected: 'red',
    cancelled: 'gray',
};

function FileLeaveDialog({
    employees,
    types,
    open,
    onClose,
}: {
    employees: EmployeeOption[];
    types: Option[];
    open: boolean;
    onClose: () => void;
}) {
    const today = new Date().toISOString().slice(0, 10);
    const { data, setData, post, processing, errors } = useForm({
        employee_id: employees[0] ? String(employees[0].id) : '',
        type: 'vacation',
        starts_on: today,
        ends_on: today,
        reason: '',
    });
    const employee = employees.find(
        (item) => String(item.id) === data.employee_id,
    );

    function submit(event: FormEvent) {
        event.preventDefault();
        post(store.url(), { preserveScroll: true, onSuccess: onClose });
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title="File leave"
            description="Only scheduled workdays in the range are counted; rest days and holidays are skipped."
        >
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field
                    label="Employee"
                    error={errors.employee_id}
                    required
                    className="sm:col-span-2"
                    hint={
                        employee
                            ? `Left this year: ${Number(employee.vacation_remaining)} vacation, ${Number(employee.sick_remaining)} sick`
                            : undefined
                    }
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
                >
                    <Select
                        value={data.type}
                        onChange={(e) => setData('type', e.target.value)}
                    >
                        {types.map((type) => (
                            <option key={type.value} value={type.value}>
                                {type.label}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="From" error={errors.starts_on} required>
                    <Input
                        type="date"
                        value={data.starts_on}
                        onChange={(e) => {
                            const value = e.target.value;
                            setData((current) => ({
                                ...current,
                                starts_on: value,
                                ends_on:
                                    current.ends_on < value
                                        ? value
                                        : current.ends_on,
                            }));
                        }}
                    />
                </Field>
                <Field label="To" error={errors.ends_on} required>
                    <Input
                        type="date"
                        min={data.starts_on}
                        value={data.ends_on}
                        onChange={(e) => setData('ends_on', e.target.value)}
                    />
                </Field>
                <Field
                    label="Reason"
                    error={errors.reason}
                    className="sm:col-span-2"
                >
                    <Input
                        value={data.reason}
                        onChange={(e) => setData('reason', e.target.value)}
                    />
                </Field>
                <div className="flex justify-end gap-2 sm:col-span-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        File leave
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

export default function LeavesIndex({
    leaves,
    employees,
    types,
    statuses,
    filters: initialFilters,
}: {
    leaves: Paginated<LeaveRow>;
    employees: EmployeeOption[];
    types: Option[];
    statuses: Option[];
    filters: { status: string | null; employee: number | null };
}) {
    const { filters, update } = useFilters(index.url(), initialFilters);
    const [open, setOpen] = useState(false);
    const [key, setKey] = useState(0);

    function act(url: string) {
        router.post(url, {}, { preserveScroll: true });
    }

    return (
        <>
            <PageHeader
                title="Leaves"
                description="Approved paid leave is paid on the payslip and draws from the employee's yearly credits."
                actions={
                    <Button
                        disabled={employees.length === 0}
                        onClick={() => {
                            setKey((value) => value + 1);
                            setOpen(true);
                        }}
                    >
                        <Plus />
                        File leave
                    </Button>
                }
            />
            <Card>
                <div className="flex flex-col gap-3 border-b border-slate-100 p-4 sm:flex-row">
                    <Select
                        className="sm:w-48"
                        value={filters.status ?? ''}
                        onChange={(e) =>
                            update('status', e.target.value || null)
                        }
                    >
                        <option value="">All statuses</option>
                        {statuses.map((status) => (
                            <option key={status.value} value={status.value}>
                                {status.label}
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
                {leaves.data.length === 0 ? (
                    <EmptyState icon={CalendarOff} title="No leaves found" />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Employee</TH>
                                <TH>Type</TH>
                                <TH>Dates</TH>
                                <TH className="text-right">Days</TH>
                                <TH>Status</TH>
                                <TH className="w-48" />
                            </tr>
                        </THead>
                        <TBody>
                            {leaves.data.map((leave) => (
                                <TR key={leave.id}>
                                    <TD>
                                        <span className="font-medium text-slate-900">
                                            {leave.employee}
                                        </span>
                                        {leave.reason && (
                                            <p className="text-xs text-slate-500">
                                                {leave.reason}
                                            </p>
                                        )}
                                    </TD>
                                    <TD>{leave.type_label}</TD>
                                    <TD className="whitespace-nowrap">
                                        {leave.starts_on === leave.ends_on
                                            ? leave.starts_on
                                            : `${leave.starts_on} – ${leave.ends_on}`}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {Number(leave.days)}
                                    </TD>
                                    <TD>
                                        <Badge tone={tones[leave.status]}>
                                            {leave.status_label}
                                        </Badge>
                                        <p className="mt-0.5 text-xs text-slate-500">
                                            Filed by {leave.filed_by}
                                            {leave.reviewed_by &&
                                                ` · ${leave.reviewed_by}`}
                                        </p>
                                    </TD>
                                    <TD>
                                        <div className="flex justify-end gap-1">
                                            {leave.status === 'pending' && (
                                                <>
                                                    <Button
                                                        size="sm"
                                                        onClick={() =>
                                                            act(
                                                                approve.url(
                                                                    leave.id,
                                                                ),
                                                            )
                                                        }
                                                    >
                                                        <Check />
                                                        Approve
                                                    </Button>
                                                    <Button
                                                        size="sm"
                                                        variant="outline"
                                                        onClick={() =>
                                                            act(
                                                                reject.url(
                                                                    leave.id,
                                                                ),
                                                            )
                                                        }
                                                    >
                                                        <X />
                                                        Reject
                                                    </Button>
                                                </>
                                            )}
                                            {leave.status === 'approved' && (
                                                <Button
                                                    size="sm"
                                                    variant="ghost"
                                                    onClick={() =>
                                                        act(
                                                            cancel.url(
                                                                leave.id,
                                                            ),
                                                        )
                                                    }
                                                >
                                                    Cancel leave
                                                </Button>
                                            )}
                                        </div>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={leaves} />
            </Card>
            <FileLeaveDialog
                key={key}
                employees={employees}
                types={types}
                open={open}
                onClose={() => setOpen(false)}
            />
        </>
    );
}
