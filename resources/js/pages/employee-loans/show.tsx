import { Link, router, useForm } from '@inertiajs/react';
import { ArrowLeft, Ban, Plus } from 'lucide-react';
import type { FormEvent } from 'react';
import { useState } from 'react';
import { ConfirmDelete } from '@/components/confirm-delete';
import { PageHeader } from '@/components/page-header';
import { payrollStatusTone } from '@/components/payroll/payslip-breakdown';
import type { LoanStatus } from '@/components/payroll/loan-status';
import {
    loanStatusLabel,
    loanStatusTone,
} from '@/components/payroll/loan-status';
import { Badge } from '@/components/ui/badge';
import { Button, buttonClasses } from '@/components/ui/button';
import { Card, CardHeader } from '@/components/ui/card';
import { Dialog } from '@/components/ui/dialog';
import { Field } from '@/components/ui/field';
import { Input } from '@/components/ui/input';
import { Table, TBody, TD, TH, THead, TR } from '@/components/ui/table';
import { formatMoney } from '@/lib/format';
import { cancel, index, repay } from '@/routes/employee-loans';
import { destroy as destroyPayment } from '@/routes/employee-loans/payments';
import { show as showPayroll } from '@/routes/payroll-runs';

type Loan = {
    id: number;
    number: string;
    employee: string;
    type_label: string;
    principal: string;
    deduction_per_period: string;
    paid: string;
    balance: string;
    granted_on: string;
    starts_on: string;
    status: LoanStatus;
    reference: string | null;
    notes: string | null;
    from_register: boolean;
    recorded_by: string;
};

type Payment = {
    id: number;
    paid_on: string;
    amount: string;
    notes: string | null;
    payroll: {
        id: number;
        number: string;
        status: string;
        status_label: string;
    } | null;
    recorded_by: string | null;
};

function RepayDialog({
    loan,
    open,
    onClose,
}: {
    loan: Loan;
    open: boolean;
    onClose: () => void;
}) {
    const { data, setData, post, processing, errors } = useForm({
        amount: loan.balance,
        paid_on: new Date().toISOString().slice(0, 10),
        notes: '',
    });

    function submit(event: FormEvent) {
        event.preventDefault();
        post(repay.url(loan.id), { preserveScroll: true, onSuccess: onClose });
    }

    return (
        <Dialog
            open={open}
            onClose={onClose}
            title="Record a repayment"
            description="For money paid back outside payroll. Payroll deductions are added automatically."
        >
            <form onSubmit={submit} className="grid gap-4 sm:grid-cols-2">
                <Field
                    label="Amount"
                    error={errors.amount}
                    required
                    hint={`Balance ${formatMoney(loan.balance)}`}
                >
                    <Input
                        type="number"
                        min="0.01"
                        step="0.01"
                        max={loan.balance}
                        value={data.amount}
                        onChange={(e) => setData('amount', e.target.value)}
                    />
                </Field>
                <Field label="Paid on" error={errors.paid_on} required>
                    <Input
                        type="date"
                        value={data.paid_on}
                        onChange={(e) => setData('paid_on', e.target.value)}
                    />
                </Field>
                <Field
                    label="Notes"
                    error={errors.notes}
                    className="sm:col-span-2"
                >
                    <Input
                        value={data.notes}
                        placeholder="e.g. paid in cash, OR no."
                        onChange={(e) => setData('notes', e.target.value)}
                    />
                </Field>
                <div className="flex justify-end gap-2 sm:col-span-2">
                    <Button variant="outline" onClick={onClose}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={processing}>
                        Record repayment
                    </Button>
                </div>
            </form>
        </Dialog>
    );
}

function Detail({ label, value }: { label: string; value: string }) {
    return (
        <div>
            <p className="text-xs font-medium tracking-wide text-slate-500 uppercase">
                {label}
            </p>
            <p className="mt-0.5 text-sm text-slate-900 tabular-nums">
                {value}
            </p>
        </div>
    );
}

export default function EmployeeLoanShow({
    loan,
    payments,
}: {
    loan: Loan;
    payments: Payment[];
}) {
    const [repaying, setRepaying] = useState(false);
    const [cancelling, setCancelling] = useState(false);
    const isOpen = loan.status === 'open';

    return (
        <>
            <PageHeader
                title={`${loan.number} · ${loan.employee}`}
                description={`${loan.type_label}, granted ${loan.granted_on}. Recorded by ${loan.recorded_by}${loan.from_register ? ', paid out of a register drawer' : ''}.`}
                actions={
                    <>
                        <Link
                            href={index.url()}
                            className={buttonClasses('outline')}
                        >
                            <ArrowLeft />
                            All loans
                        </Link>
                        {isOpen && (
                            <>
                                <Button
                                    variant="outline"
                                    onClick={() => setCancelling(true)}
                                >
                                    <Ban />
                                    Cancel loan
                                </Button>
                                <Button onClick={() => setRepaying(true)}>
                                    <Plus />
                                    Repayment
                                </Button>
                            </>
                        )}
                    </>
                }
            />

            <Card className="mb-6 grid grid-cols-2 gap-4 p-4 lg:grid-cols-6">
                <Detail label="Amount" value={formatMoney(loan.principal)} />
                <Detail
                    label="Per payroll"
                    value={formatMoney(loan.deduction_per_period)}
                />
                <Detail label="Deduct starting" value={loan.starts_on} />
                <Detail label="Paid" value={formatMoney(loan.paid)} />
                <Detail label="Balance" value={formatMoney(loan.balance)} />
                <div>
                    <p className="text-xs font-medium tracking-wide text-slate-500 uppercase">
                        Status
                    </p>
                    <Badge tone={loanStatusTone[loan.status]} className="mt-1">
                        {loanStatusLabel[loan.status]}
                    </Badge>
                </div>
                {(loan.reference || loan.notes) && (
                    <p className="col-span-full text-sm text-slate-600">
                        {[loan.reference, loan.notes]
                            .filter(Boolean)
                            .join(' · ')}
                    </p>
                )}
            </Card>

            <Card>
                <CardHeader
                    title="Payments"
                    description="Deductions on draft payrolls are re-planned each time the payroll is regenerated."
                />
                {payments.length === 0 ? (
                    <p className="p-4 text-sm text-slate-500">
                        No payments yet.
                    </p>
                ) : (
                    <Table>
                        <THead>
                            <tr>
                                <TH>Date</TH>
                                <TH>Source</TH>
                                <TH className="text-right">Amount</TH>
                                <TH className="w-12" />
                            </tr>
                        </THead>
                        <TBody>
                            {payments.map((payment) => (
                                <TR key={payment.id}>
                                    <TD className="whitespace-nowrap">
                                        {payment.paid_on}
                                    </TD>
                                    <TD>
                                        {payment.payroll ? (
                                            <span className="flex items-center gap-2">
                                                <Link
                                                    href={showPayroll.url(
                                                        payment.payroll.id,
                                                    )}
                                                    className="font-medium text-primary hover:underline"
                                                >
                                                    Payroll{' '}
                                                    {payment.payroll.number}
                                                </Link>
                                                <Badge
                                                    tone={
                                                        payrollStatusTone[
                                                            payment.payroll
                                                                .status
                                                        ]
                                                    }
                                                >
                                                    {
                                                        payment.payroll
                                                            .status_label
                                                    }
                                                </Badge>
                                            </span>
                                        ) : (
                                            <span>
                                                Repayment
                                                {payment.recorded_by &&
                                                    ` · ${payment.recorded_by}`}
                                            </span>
                                        )}
                                        {payment.notes && !payment.payroll && (
                                            <p className="text-xs text-slate-500">
                                                {payment.notes}
                                            </p>
                                        )}
                                    </TD>
                                    <TD className="text-right font-medium tabular-nums">
                                        {formatMoney(payment.amount)}
                                    </TD>
                                    <TD>
                                        {!payment.payroll && isOpen && (
                                            <ConfirmDelete
                                                iconOnly
                                                url={destroyPayment.url({
                                                    employeeLoan: loan.id,
                                                    payment: payment.id,
                                                })}
                                                title="Remove repayment"
                                                message={`Remove the ${formatMoney(payment.amount)} repayment of ${payment.paid_on}?`}
                                                label="Remove"
                                            />
                                        )}
                                    </TD>
                                </TR>
                            ))}
                        </TBody>
                    </Table>
                )}
            </Card>

            {isOpen && (
                <RepayDialog
                    loan={loan}
                    open={repaying}
                    onClose={() => setRepaying(false)}
                />
            )}
            <Dialog
                open={cancelling}
                onClose={() => setCancelling(false)}
                title={`Cancel ${loan.number}?`}
                description="No further deductions will be made. Deductions on finalized or paid payrolls stay; draft payrolls are recomputed without this loan."
            >
                <div className="flex justify-end gap-2">
                    <Button
                        variant="outline"
                        onClick={() => setCancelling(false)}
                    >
                        Keep it
                    </Button>
                    <Button
                        variant="danger"
                        onClick={() =>
                            router.post(
                                cancel.url(loan.id),
                                {},
                                {
                                    preserveScroll: true,
                                    onFinish: () => setCancelling(false),
                                },
                            )
                        }
                    >
                        Cancel loan
                    </Button>
                </div>
            </Dialog>
        </>
    );
}
