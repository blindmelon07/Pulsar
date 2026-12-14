import { Link, router, useForm } from '@inertiajs/react';
import { Download, Landmark } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { EmptyState } from '@/components/empty-state';
import { PageHeader } from '@/components/page-header';
import { Badge } from '@/components/ui/badge';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card, CardHeader } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input, Select } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatMoney } from '@/lib/format';
import {
    destroy,
    exportMethod,
    index,
    store,
} from '@/routes/government-remittances';
import { show as showPayroll } from '@/routes/payroll-runs';
import type { Option } from '@/types';

type AgencyRow = {
    agency: string;
    label: string;
    employee_share: string;
    employer_share: string;
    loans: string;
    total: string;
    remittance: {
        id: number;
        total: string;
        paid_on: string;
        reference: string | null;
        expense: string | null;
        recorded_by: string;
        differs: boolean;
    } | null;
};

type EmployeeRow = {
    employee_id: number;
    code: string;
    name: string;
    gross: string;
    sss: string;
    sss_employer: string;
    sss_ec: string;
    sss_loan: string;
    philhealth: string;
    philhealth_employer: string;
    pagibig: string;
    pagibig_employer: string;
    pagibig_loan: string;
    tax: string;
};

type Category = { id: number; name: string; report_group: string };

function sum(...values: string[]): number {
    return values.reduce((total, value) => total + Number(value), 0);
}

function RecordDialog({
    month,
    monthLabel,
    agency,
    categories,
    methods,
    onClose,
}: {
    month: string;
    monthLabel: string;
    agency: AgencyRow;
    categories: Category[];
    methods: Option[];
    onClose: () => void;
}) {
    const benefits = categories.find(
        (category) => category.report_group === 'Salaries and benefits',
    );
    const hasEmployerShare = Number(agency.employer_share) > 0;
    const { data, setData, post, processing, errors } = useForm({
        month,
        agency: agency.agency,
        paid_on: new Date().toISOString().slice(0, 10),
        reference: '',
        method: 'bank_transfer',
        expense_category_id:
            hasEmployerShare && benefits ? String(benefits.id) : '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(store.url(), { preserveScroll: true, onSuccess: onClose });
    }

    return (
        <Dialog
            open
            onClose={onClose}
            title={`Record ${agency.label} · ${monthLabel}`}
            description={
                hasEmployerShare
                    ? `Total ${formatMoney(agency.total)}. The employer share of ${formatMoney(agency.employer_share)} is posted as an expense; the rest was already withheld from pay.`
                    : `Total ${formatMoney(agency.total)}, all withheld from pay, so no expense is posted.`
            }
        >
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                {errors.agency && (
                    <p className="text-sm text-red-600 sm:col-span-2">
                        {errors.agency}
                    </p>
                )}
                <Field label="Paid on" error={errors.paid_on} required>
                    <Input
                        type="date"
                        value={data.paid_on}
                        onChange={(e) => setData('paid_on', e.target.value)}
                    />
                </Field>
                <Field label="Reference" error={errors.reference}>
                    <Input
                        value={data.reference}
                        placeholder="PRN, receipt or form no."
                        onChange={(e) => setData('reference', e.target.value)}
                    />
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
                {hasEmployerShare && (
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
                )}
                <div className="flex justify-end gap-2 sm:col-span-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Record as paid
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

function Money({ value }: { value: string | number }) {
    return Number(value) === 0 ? (
        <span className="text-slate-300">—</span>
    ) : (
        <>{formatMoney(value)}</>
    );
}

export default function GovernmentRemittancesIndex({
    month,
    monthLabel,
    agencies,
    employees,
    runs,
    drafts,
    expenseCategories,
    paymentMethods,
}: {
    month: string;
    monthLabel: string;
    agencies: AgencyRow[];
    employees: EmployeeRow[];
    runs: { id: number; number: string; pay_date: string; status: string }[];
    drafts: { id: number; number: string }[];
    expenseCategories: Category[];
    paymentMethods: Option[];
}) {
    const [recording, setRecording] = useState<AgencyRow | null>(null);

    return (
        <>
            <PageHeader
                title="Government remittances"
                description="SSS, PhilHealth, Pag-IBIG and BIR withholding from finalized and paid payrolls with a pay date in the month."
                actions={
                    <>
                        <Input
                            type="month"
                            className="w-44"
                            value={month}
                            onChange={(e) =>
                                e.target.value &&
                                router.get(
                                    index.url({
                                        query: { month: e.target.value },
                                    }),
                                    {},
                                    { preserveState: true },
                                )
                            }
                        />
                        <a
                            href={exportMethod.url({ query: { month } })}
                            className={buttonClasses('outline')}
                        >
                            <Download />
                            CSV
                        </a>
                    </>
                }
            />

            {drafts.length > 0 && (
                <Card className="mb-6 border-amber-200 bg-amber-50/60 px-4 py-3 text-sm text-amber-900">
                    Not included yet (still draft):{' '}
                    {drafts.map((draft, position) => (
                        <span key={draft.id}>
                            {position > 0 && ', '}
                            <Link
                                href={showPayroll.url(draft.id)}
                                className="font-medium underline"
                            >
                                {draft.number}
                            </Link>
                        </span>
                    ))}
                    . Finalize them to include their contributions.
                </Card>
            )}

            <div className="mb-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
                {agencies.map((agency) => (
                    <Card key={agency.agency} className="flex flex-col p-4">
                        <div className="flex items-start justify-between gap-2">
                            <p className="text-sm font-semibold text-slate-900">
                                {agency.label}
                            </p>
                            {agency.remittance ? (
                                <Badge
                                    tone={
                                        agency.remittance.differs
                                            ? 'amber'
                                            : 'green'
                                    }
                                >
                                    {agency.remittance.differs
                                        ? 'Paid · amounts changed'
                                        : 'Paid'}
                                </Badge>
                            ) : (
                                Number(agency.total) > 0 && (
                                    <Badge tone="gray">Not recorded</Badge>
                                )
                            )}
                        </div>
                        <p className="mt-2 text-2xl font-bold text-slate-900 tabular-nums">
                            {formatMoney(agency.total)}
                        </p>
                        <dl className="mt-2 grid gap-0.5 text-xs text-slate-600">
                            <div className="flex justify-between">
                                <dt>
                                    {agency.agency === 'bir'
                                        ? 'Tax withheld'
                                        : 'Employee share'}
                                </dt>
                                <dd className="tabular-nums">
                                    {formatMoney(agency.employee_share)}
                                </dd>
                            </div>
                            {agency.agency !== 'bir' && (
                                <div className="flex justify-between">
                                    <dt>
                                        Employer share
                                        {agency.agency === 'sss' &&
                                            ' (incl. EC)'}
                                    </dt>
                                    <dd className="tabular-nums">
                                        {formatMoney(agency.employer_share)}
                                    </dd>
                                </div>
                            )}
                            {Number(agency.loans) > 0 && (
                                <div className="flex justify-between">
                                    <dt>Loan amortizations</dt>
                                    <dd className="tabular-nums">
                                        {formatMoney(agency.loans)}
                                    </dd>
                                </div>
                            )}
                        </dl>
                        <div className="mt-auto pt-3">
                            {agency.remittance ? (
                                <div className="flex items-end justify-between gap-2 text-xs text-slate-500">
                                    <p>
                                        {formatMoney(agency.remittance.total)}{' '}
                                        paid {agency.remittance.paid_on}
                                        {agency.remittance.reference &&
                                            ` · ${agency.remittance.reference}`}
                                        {agency.remittance.expense &&
                                            ` · expense ${agency.remittance.expense}`}
                                    </p>
                                    <ConfirmDelete
                                        iconOnly
                                        url={destroy.url(agency.remittance.id)}
                                        title={`Undo ${agency.label} remittance`}
                                        message="Removes the record and its employer-share expense."
                                        label="Undo"
                                    />
                                </div>
                            ) : (
                                Number(agency.total) > 0 && (
                                    <Button
                                        size="sm"
                                        variant="outline"
                                        onClick={() => setRecording(agency)}
                                    >
                                        Record payment
                                    </Button>
                                )
                            )}
                        </div>
                    </Card>
                ))}
            </div>

            <Card>
                <CardHeader
                    title={`Per employee · ${monthLabel}`}
                    description={
                        runs.length > 0
                            ? `From ${runs.map((run) => run.number).join(', ')}.`
                            : undefined
                    }
                />
                {employees.length === 0 ? (
                    <EmptyState
                        icon={Landmark}
                        title="Nothing to remit for this month"
                        description="Finalize the payrolls paid this month to see their contributions here."
                    />
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Employee</TH>
                                <TH className="text-right">SSS EE</TH>
                                <TH className="text-right">SSS ER+EC</TH>
                                <TH className="text-right">SSS loan</TH>
                                <TH className="text-right">PhilHealth</TH>
                                <TH className="text-right">Pag-IBIG</TH>
                                <TH className="text-right">HDMF loan</TH>
                                <TH className="text-right">Tax</TH>
                            </tr>
                        </THead>
                        <TBody>
                            {employees.map((row) => (
                                <TR key={row.employee_id}>
                                    <TD>
                                        <span className="font-medium text-slate-900">
                                            {row.name}
                                        </span>
                                        <p className="text-xs text-slate-500">
                                            {row.code} · gross{' '}
                                            {formatMoney(row.gross)}
                                        </p>
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        <Money value={row.sss} />
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        <Money
                                            value={sum(
                                                row.sss_employer,
                                                row.sss_ec,
                                            )}
                                        />
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        <Money value={row.sss_loan} />
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        <Money
                                            value={sum(
                                                row.philhealth,
                                                row.philhealth_employer,
                                            )}
                                        />
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        <Money
                                            value={sum(
                                                row.pagibig,
                                                row.pagibig_employer,
                                            )}
                                        />
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        <Money value={row.pagibig_loan} />
                                    </TD>
                                    <TD className="text-right tabular-nums">
                                        <Money value={row.tax} />
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
            </Card>

            {recording && (
                <RecordDialog
                    key={recording.agency}
                    month={month}
                    monthLabel={monthLabel}
                    agency={recording}
                    categories={expenseCategories}
                    methods={paymentMethods}
                    onClose={() => setRecording(null)}
                />
            )}
        </>
    );
}
