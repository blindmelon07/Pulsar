import { router, useForm } from '@inertiajs/react';
import {
    Banknote,
    CheckCircle2,
    Printer,
    RefreshCw,
    RotateCcw,
    Trash2,
    Users,
} from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import type { PayslipData } from '@/components/payroll/payslip-breakdown';
import {
    PayslipBreakdown,
    payrollStatusTone,
} from '@/components/payroll/payslip-breakdown';
import { Badge } from '@/components/ui/badge';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Checkbox, Input, Select } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatDateTime, formatMoney } from '@/lib/format';
import { destroy as destroyAdjustment } from '@/routes/payslip-adjustments';
import {
    destroy,
    finalize,
    index,
    pay,
    print,
    regenerate,
    reopen,
} from '@/routes/payroll-runs';
import { store as storeAdjustment } from '@/routes/payslips/adjustments';
import type { Option } from '@/types';

type Run = {
    id: number;
    number: string;
    kind: string;
    frequency: string;
    period: string;
    period_start: string;
    period_end: string;
    pay_date: string;
    status: string;
    status_label: string;
    gross_total: string;
    deductions_total: string;
    net_total: string;
    notes: string | null;
    expense: string | null;
    user: string;
    finalized_at: string | null;
    paid_at: string | null;
};

type Totals = Record<
    | 'basic_pay'
    | 'overtime_pay'
    | 'holiday_pay'
    | 'rest_day_pay'
    | 'commission'
    | 'other_earnings'
    | 'thirteenth_month_pay'
    | 'leave_conversion_pay'
    | 'absence_deduction'
    | 'tardiness_deduction'
    | 'gross_pay'
    | 'sss'
    | 'philhealth'
    | 'pagibig'
    | 'withholding_tax'
    | 'other_deductions'
    | 'loan_deductions'
    | 'net_pay'
    | 'sss_employer'
    | 'sss_ec'
    | 'philhealth_employer'
    | 'pagibig_employer',
    string
>;

type Category = { id: number; name: string; report_group: string };

function otherPay(row: Totals): number {
    return (
        Number(row.overtime_pay) +
        Number(row.holiday_pay) +
        Number(row.rest_day_pay) +
        Number(row.commission) +
        Number(row.other_earnings) +
        Number(row.thirteenth_month_pay) +
        Number(row.leave_conversion_pay) -
        Number(row.absence_deduction) -
        Number(row.tardiness_deduction)
    );
}

function employerShare(row: Totals): number {
    return (
        Number(row.sss_employer) +
        Number(row.sss_ec) +
        Number(row.philhealth_employer) +
        Number(row.pagibig_employer)
    );
}

function otherDeductions(row: Totals): number {
    return Number(row.other_deductions) + Number(row.loan_deductions);
}

function contributions(row: Totals): number {
    return Number(row.sss) + Number(row.philhealth) + Number(row.pagibig);
}

function AdjustmentForm({ payslipId }: { payslipId: number }) {
    const { data, setData, post, processing, errors, reset } = useForm({
        kind: 'earning',
        description: '',
        amount: '',
        is_taxable: true,
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(storeAdjustment.url(payslipId), {
            preserveScroll: true,
            onSuccess: () => reset('description', 'amount'),
        });
    }

    return (
        <form
            onSubmit={submit}
            className="grid gap-3 rounded-lg border border-slate-200 bg-slate-50/60 p-4 sm:grid-cols-6 sm:items-end"
        >
            <Field label="Type" error={errors.kind} className="sm:col-span-1">
                <Select
                    value={data.kind}
                    onChange={(e) => setData('kind', e.target.value)}
                >
                    <option value="earning">Earning</option>
                    <option value="deduction">Deduction</option>
                </Select>
            </Field>
            <Field
                label="Description"
                error={errors.description}
                className="sm:col-span-3"
            >
                <Input
                    value={data.description}
                    onChange={(e) => setData('description', e.target.value)}
                    placeholder={
                        data.kind === 'earning'
                            ? 'Rice allowance'
                            : 'Cash advance'
                    }
                />
            </Field>
            <Field
                label="Amount"
                error={errors.amount}
                className="sm:col-span-1"
            >
                <Input
                    type="number"
                    min="0"
                    step="0.01"
                    value={data.amount}
                    onChange={(e) => setData('amount', e.target.value)}
                />
            </Field>
            <Button type="submit" variant="outline" disabled={processing}>
                Add
            </Button>
            {data.kind === 'earning' && (
                <Checkbox
                    id="is_taxable"
                    label="Taxable"
                    description="Untick for de minimis benefits, which are left out of the tax base."
                    className="sm:col-span-6"
                    checked={data.is_taxable}
                    onChange={(e) => setData('is_taxable', e.target.checked)}
                />
            )}
        </form>
    );
}

function PayslipDialog({
    run,
    payslip,
    onClose,
}: {
    run: Run;
    payslip: PayslipData | null;
    onClose: () => void;
}) {
    const isDraft = run.status === 'draft';

    return (
        <Dialog
            open={payslip !== null}
            onClose={onClose}
            title={payslip ? payslip.employee.name : 'Payslip'}
            description={
                payslip
                    ? `${payslip.employee.code}${payslip.employee.position ? ` · ${payslip.employee.position}` : ''} · ${run.period}`
                    : undefined
            }
            className="max-w-3xl"
        >
            {payslip && (
                <div className="grid gap-5">
                    <PayslipBreakdown payslip={payslip} />
                    {payslip.adjustments.length > 0 && (
                        <div>
                            <p className="mb-2 text-xs font-semibold tracking-wide text-slate-500 uppercase">
                                Adjustments
                            </p>
                            <ul className="divide-y divide-slate-100 rounded-lg border border-slate-200 text-sm">
                                {payslip.adjustments.map((adjustment) => (
                                    <li
                                        key={adjustment.id}
                                        className="flex items-center justify-between gap-3 px-3 py-2"
                                    >
                                        <span>
                                            <Badge
                                                tone={
                                                    adjustment.kind ===
                                                    'earning'
                                                        ? 'green'
                                                        : 'red'
                                                }
                                                className="mr-2"
                                            >
                                                {adjustment.kind === 'earning'
                                                    ? 'Earning'
                                                    : 'Deduction'}
                                            </Badge>
                                            {adjustment.description}
                                        </span>
                                        <span className="flex items-center gap-2 tabular-nums">
                                            {formatMoney(adjustment.amount)}
                                            {isDraft && (
                                                <Button
                                                    variant="ghost"
                                                    size="icon"
                                                    aria-label="Remove adjustment"
                                                    className="text-slate-400 hover:text-red-600"
                                                    onClick={() =>
                                                        router.delete(
                                                            destroyAdjustment.url(
                                                                adjustment.id,
                                                            ),
                                                            {
                                                                preserveScroll: true,
                                                            },
                                                        )
                                                    }
                                                >
                                                    <Trash2 />
                                                </Button>
                                            )}
                                        </span>
                                    </li>
                                ))}
                            </ul>
                        </div>
                    )}
                    {isDraft && <AdjustmentForm payslipId={payslip.id} />}
                    <div className="flex justify-end gap-2">
                        <a
                            href={print.url(run.id, {
                                query: { payslip: payslip.id },
                            })}
                            target="_blank"
                            rel="noreferrer"
                            className={buttonClasses('outline')}
                        >
                            <Printer />
                            Print payslip
                        </a>
                        <Button onClick={onClose}>Close</Button>
                    </div>
                </div>
            )}
        </Dialog>
    );
}

function PayDialog({
    run,
    categories,
    methods,
    open,
    onClose,
}: {
    run: Run;
    categories: Category[];
    methods: Option[];
    open: boolean;
    onClose: () => void;
}) {
    const salaries = categories.find(
        (category) => category.report_group === 'Salaries and benefits',
    );
    const { data, setData, post, processing, errors } = useForm({
        expense_category_id: salaries ? String(salaries.id) : '',
        method: 'bank_transfer',
        reference: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(pay.url(run.id), { preserveScroll: true, onSuccess: onClose });
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title={`Pay ${run.number}`}
            description={`Records one expense for the gross payroll of ${formatMoney(run.gross_total)}. Employees receive ${formatMoney(run.net_total)}; ${formatMoney(run.deductions_total)} is withheld for contributions, tax and loans.`}
        >
            <form onSubmit={submit} className="grid gap-4">
                <Field
                    label="Expense category"
                    error={errors.expense_category_id}
                    required
                >
                    <Select
                        value={data.expense_category_id}
                        onChange={(e) =>
                            setData('expense_category_id', e.target.value)
                        }
                    >
                        <option value="">Choose…</option>
                        {categories.map((category) => (
                            <option key={category.id} value={category.id}>
                                {category.name} ({category.report_group})
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Paid by" error={errors.method} required>
                    <Select
                        value={data.method}
                        onChange={(e) => setData('method', e.target.value)}
                    >
                        {methods.map((method) => (
                            <option key={method.value} value={method.value}>
                                {method.label}
                            </option>
                        ))}
                    </Select>
                </Field>
                <Field label="Reference" error={errors.reference}>
                    <Input
                        value={data.reference}
                        onChange={(e) => setData('reference', e.target.value)}
                        placeholder="Bank batch or cheque no."
                    />
                </Field>
                <div className="flex justify-end gap-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Mark paid
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

function Stat({
    label,
    value,
    strong = false,
    hint,
}: {
    label: string;
    value: string;
    strong?: boolean;
    hint?: string;
}) {
    return (
        <Card className="p-4">
            <p className="text-xs font-medium tracking-wide text-slate-500 uppercase">
                {label}
            </p>
            <p
                className={`mt-1 text-lg tabular-nums ${strong ? 'font-bold text-slate-900' : 'font-semibold text-slate-800'}`}
            >
                {value}
            </p>
            {hint && <p className="mt-0.5 text-xs text-slate-500">{hint}</p>}
        </Card>
    );
}

export default function PayrollShow({
    run,
    payslips,
    totals,
    expenseCategories,
    paymentMethods,
}: {
    run: Run;
    payslips: PayslipData[];
    totals: Totals;
    expenseCategories: Category[];
    paymentMethods: Option[];
}) {
    const [selectedId, setSelectedId] = useState<number | null>(null);
    const [paying, setPaying] = useState(false);
    const isThirteenthMonth = run.kind === 'thirteenth_month';
    const selected =
        payslips.find((payslip) => payslip.id === selectedId) ?? null;

    function post(url: string) {
        router.post(url, {}, { preserveScroll: true });
    }

    return (
        <>
            <PageHeader
                title={`Payroll ${run.number}`}
                description={`${run.frequency} · ${run.period} · pay date ${run.pay_date}`}
                backHref={index.url()}
                actions={
                    <>
                        <Badge
                            tone={payrollStatusTone[run.status]}
                            className="px-3 py-1 text-sm"
                        >
                            {run.status_label}
                        </Badge>
                        <a
                            href={print.url(run.id)}
                            target="_blank"
                            rel="noreferrer"
                            className={buttonClasses('outline')}
                        >
                            <Printer />
                            Print payslips
                        </a>
                        {run.status === 'draft' && (
                            <>
                                <ConfirmDelete
                                    url={destroy.url(run.id)}
                                    title="Delete draft payroll"
                                    message={`Delete ${run.number} and its payslips and adjustments?`}
                                />
                                <Button
                                    variant="outline"
                                    onClick={() => post(regenerate.url(run.id))}
                                >
                                    <RefreshCw />
                                    Regenerate
                                </Button>
                                <Button
                                    onClick={() => post(finalize.url(run.id))}
                                    disabled={payslips.length === 0}
                                >
                                    <CheckCircle2 />
                                    Finalize
                                </Button>
                            </>
                        )}
                        {run.status === 'finalized' && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => post(reopen.url(run.id))}
                                >
                                    <RotateCcw />
                                    Reopen
                                </Button>
                                <Button onClick={() => setPaying(true)}>
                                    <Banknote />
                                    Mark paid
                                </Button>
                            </>
                        )}
                    </>
                }
            />

            {run.status === 'draft' && (
                <Card className="mb-6 border-amber-200 bg-amber-50/50 px-4 py-3 text-sm text-amber-900">
                    Draft: after correcting attendance, leaves or rates, choose
                    Regenerate. Adjustments you added are kept. Click an
                    employee to review the payslip or add allowances and
                    deductions.
                </Card>
            )}
            {run.status === 'paid' && (
                <Card className="mb-6 border-emerald-200 bg-emerald-50/50 px-4 py-3 text-sm text-emerald-900">
                    Paid {formatDateTime(run.paid_at)}
                    {run.expense && ` · posted as expense ${run.expense}`}
                </Card>
            )}

            <div className="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-5">
                <Stat label="Employees" value={String(payslips.length)} />
                <Stat label="Gross pay" value={formatMoney(run.gross_total)} />
                <Stat
                    label="Deductions"
                    value={formatMoney(run.deductions_total)}
                />
                <Stat
                    label="Net pay"
                    value={formatMoney(run.net_total)}
                    strong
                />
                <Stat
                    label="Employer contributions"
                    value={formatMoney(employerShare(totals))}
                    hint="SSS, EC, PhilHealth and Pag-IBIG; expensed when remitted"
                />
            </div>

            <Card>
                {payslips.length === 0 ? (
                    <EmptyState
                        icon={Users}
                        title="No employees in this period"
                        description="Add active employees hired on or before the end of the period, then regenerate."
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Employee</TH>
                                <TH className="text-right">
                                    {isThirteenthMonth
                                        ? 'Basic earned'
                                        : 'Days'}
                                </TH>
                                <TH className="text-right">
                                    {isThirteenthMonth ? '13th month' : 'Basic'}
                                </TH>
                                <TH className="text-right">Other pay</TH>
                                <TH className="text-right">Gross</TH>
                                <TH className="text-right">SSS/PH/HDMF</TH>
                                <TH className="text-right">Tax</TH>
                                <TH className="text-right">Loans/other</TH>
                                <TH className="text-right">Net pay</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {payslips.map((payslip) => (
                                <TR
                                    key={payslip.id}
                                    className="cursor-pointer hover:bg-slate-50"
                                    onClick={() => setSelectedId(payslip.id)}
                                >
                                    <TD>
                                        <span className="font-medium text-primary">
                                            {payslip.employee.name}
                                        </span>
                                        <p className="text-xs text-slate-500">
                                            {payslip.employee.code} ·{' '}
                                            {payslip.pay_basis_label}
                                        </p>
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {isThirteenthMonth ? (
                                            formatMoney(payslip.year_basic_pay)
                                        ) : (
                                            <>
                                                {Number(payslip.days_worked) +
                                                    Number(
                                                        payslip.paid_leave_days,
                                                    )}
                                                {Number(payslip.absent_days) >
                                                    0 && (
                                                    <p className="text-xs text-red-600">
                                                        {Number(
                                                            payslip.absent_days,
                                                        )}{' '}
                                                        absent
                                                    </p>
                                                )}
                                            </>
                                        )}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(payslip.basic_pay)}
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        {formatMoney(otherPay(payslip))}
                                    </TD>
                                    <TD className="text-right font-medium tabular-nums">
                                        {formatMoney(payslip.gross_pay)}
                                    </TD>
                                    <TD className="text-right text-slate-500 tabular-nums">
                                        {formatMoney(contributions(payslip))}
                                    </TD>
                                    <TD className="text-right text-slate-500 tabular-nums">
                                        {formatMoney(payslip.withholding_tax)}
                                    </TD>
                                    <TD className="text-right text-slate-500 tabular-nums">
                                        {formatMoney(otherDeductions(payslip))}
                                    </TD>
                                    <TD className="text-right font-semibold tabular-nums">
                                        {formatMoney(payslip.net_pay)}
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                        <tfoot className="border-t-2 border-slate-200 bg-slate-50/80 font-semibold">
                            <tr>
                                <TD>Total</TD>
                                <TD />
                                <TD className="text-right tabular-nums">
                                    {formatMoney(totals.basic_pay)}
                                </TD>
                                <TD className="text-right tabular-nums">
                                    {formatMoney(otherPay(totals))}
                                </TD>
                                <TD className="text-right tabular-nums">
                                    {formatMoney(totals.gross_pay)}
                                </TD>
                                <TD className="text-right tabular-nums">
                                    {formatMoney(contributions(totals))}
                                </TD>
                                <TD className="text-right tabular-nums">
                                    {formatMoney(totals.withholding_tax)}
                                </TD>
                                <TD className="text-right tabular-nums">
                                    {formatMoney(otherDeductions(totals))}
                                </TD>
                                <TD className="text-right tabular-nums">
                                    {formatMoney(totals.net_pay)}
                                </TD>
                            </tr>
                        </tfoot>
                    </Table>
                )}
            </Card>
            {run.notes && (
                <p className="mt-4 text-sm text-slate-500">
                    Notes: {run.notes}
                </p>
            )}

            <PayslipDialog
                run={run}
                payslip={selected}
                onClose={() => setSelectedId(null)}
            />
            <PayDialog
                run={run}
                categories={expenseCategories}
                methods={paymentMethods}
                open={paying}
                onClose={() => setPaying(false)}
            />
        </>
    );
}
