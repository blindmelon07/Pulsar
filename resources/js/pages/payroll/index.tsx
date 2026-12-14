import { Link, useForm } from '@inertiajs/react';
import { Banknote, Gift, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { payrollStatusTone } from '@/components/payroll/payslip-breakdown';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input, Select, Textarea } from '@/components/ui/input';
import { Pagination } from '@/components/ui/pagination';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatMoney } from '@/lib/format';
import { show, store } from '@/routes/payroll-runs';
import type { Option, Paginated } from '@/types';

type Suggested = {
    period_start: string;
    period_end: string;
    year: number;
    thirteenth_month_pay_date: string;
};

type RunRow = {
    id: number;
    number: string;
    kind: string;
    frequency: string;
    period: string;
    pay_date: string;
    status: string;
    status_label: string;
    payslips_count: number;
    gross_total: string;
    deductions_total: string;
    net_total: string;
};

function NewRunDialog({
    frequencies,
    suggested,
    open,
    onClose,
}: {
    frequencies: Option[];
    suggested: Suggested;
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        frequency: 'semi_monthly',
        period_start: suggested.period_start,
        period_end: suggested.period_end,
        pay_date: suggested.period_end,
        notes: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(store.url());
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title="New payroll"
            description="Payslips are computed from attendance, approved leaves, holidays and collections in the period. You can regenerate a draft any time."
        >
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field label="Frequency" error={errors.frequency}>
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
                <Field label="Period from" error={errors.period_start} required>
                    <Input
                        type="date"
                        value={data.period_start}
                        onChange={(e) =>
                            setData('period_start', e.target.value)
                        }
                    />
                </Field>
                <Field label="Period to" error={errors.period_end} required>
                    <Input
                        type="date"
                        value={data.period_end}
                        onChange={(e) => setData('period_end', e.target.value)}
                    />
                </Field>
                <Field
                    label="Notes"
                    error={errors.notes}
                    className="sm:col-span-2"
                >
                    <Textarea
                        rows={2}
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                    />
                </Field>
                <div className="flex justify-end gap-2 sm:col-span-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Generate payslips
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

function ThirteenthMonthDialog({
    suggested,
    open,
    onClose,
}: {
    suggested: Suggested;
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        kind: 'thirteenth_month',
        year: String(suggested.year),
        pay_date: suggested.thirteenth_month_pay_date,
        notes: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(store.url());
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title="13th month pay"
            description="One twelfth of the basic pay each employee earned in the year (less absences, late and undertime) from finalized and paid payrolls, minus any 13th month pay already given that year. No SSS, PhilHealth or Pag-IBIG; tax only on the part above the yearly exemption."
        >
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field label="Year" error={errors.year} required>
                    <Input
                        type="number"
                        min={2000}
                        max={2100}
                        value={data.year}
                        onChange={(e) => setData('year', e.target.value)}
                    />
                </Field>
                <Field
                    label="Pay date"
                    error={errors.pay_date}
                    required
                    hint="Due on or before December 24"
                >
                    <Input
                        type="date"
                        value={data.pay_date}
                        onChange={(e) => setData('pay_date', e.target.value)}
                    />
                </Field>
                <p className="text-xs text-slate-500 sm:col-span-2">
                    Payrolls not finalized yet (for example the second half of
                    December) are left out. Run another 13th month payroll after
                    finalizing them and it pays only the difference.
                </p>
                <Field
                    label="Notes"
                    error={errors.notes}
                    className="sm:col-span-2"
                >
                    <Textarea
                        rows={2}
                        value={data.notes}
                        onChange={(e) => setData('notes', e.target.value)}
                    />
                </Field>
                <div className="flex justify-end gap-2 sm:col-span-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Compute 13th month
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

export default function PayrollIndex({
    runs,
    frequencies,
    suggested,
}: {
    runs: Paginated<RunRow>;
    frequencies: Option[];
    suggested: Suggested;
}) {
    const [open, setOpen] = useState(false);
    const [thirteenthOpen, setThirteenthOpen] = useState(false);

    return (
        <>
            <PageHeader
                title="Payroll"
                description="Each run covers one pay period. Draft → finalized → paid; paying posts the gross payroll as an expense."
                actions={
                    <>
                        <Button
                            variant="outline"
                            onClick={() => setThirteenthOpen(true)}
                        >
                            <Gift />
                            13th month pay
                        </Button>
                        <Button onClick={() => setOpen(true)}>
                            <Plus />
                            New payroll
                        </Button>
                    </>
                }
            />
            <Card>
                {runs.data.length === 0 ? (
                    <EmptyState
                        icon={Banknote}
                        title="No payroll runs yet"
                        description="Set up employees and their attendance first, then start a payroll for the period."
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Payroll</TH>
                                <TH>Period</TH>
                                <TH className="text-right">Employees</TH>
                                <TH className="text-right">Gross</TH>
                                <TH className="text-right">Deductions</TH>
                                <TH className="text-right">Net pay</TH>
                                <TH>Status</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {runs.data.map((run) => (
                                <TR key={run.id}>
                                    <TD>
                                        <Link
                                            href={show.url(run.id)}
                                            className="font-medium text-primary hover:underline"
                                        >
                                            {run.number}
                                        </Link>
                                        <p className="text-xs text-slate-500">
                                            {run.frequency}
                                        </p>
                                    </TD>
                                    <TD>
                                        {run.period}
                                        <p className="text-xs text-slate-500">
                                            Pay date {run.pay_date}
                                        </p>
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {run.payslips_count}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(run.gross_total)}
                                    </TD>
                                    <TD className="text-right text-slate-500 tabular-nums">
                                        {formatMoney(run.deductions_total)}
                                    </TD>
                                    <TD className="text-right font-medium tabular-nums">
                                        {formatMoney(run.net_total)}
                                    </TD>
                                    <TD>
                                        <Badge
                                            tone={payrollStatusTone[run.status]}
                                        >
                                            {run.status_label}
                                        </Badge>
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
                <Pagination paginator={runs} />
            </Card>
            <NewRunDialog
                frequencies={frequencies}
                suggested={suggested}
                open={open}
                onClose={() => setOpen(false)}
            />
            <ThirteenthMonthDialog
                suggested={suggested}
                open={thirteenthOpen}
                onClose={() => setThirteenthOpen(false)}
            />
        </>
    );
}
