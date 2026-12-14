import type { BadgeTone } from '@/components/ui/badge';
import { formatMoney } from '@/lib/format';
import { cn } from '@/lib/utils';

export const payrollStatusTone: Record<string, BadgeTone> = {
    draft: 'amber',
    finalized: 'blue',
    paid: 'green',
};

export type PayslipAdjustment = {
    id: number;
    kind: 'earning' | 'deduction';
    description: string;
    amount: string;
    is_taxable: boolean;
};

export type PayslipData = {
    id: number;
    is_thirteenth_month: boolean;
    is_final_pay: boolean;
    leave_conversion_days: string;
    thirteenth_month_pay: string;
    leave_conversion_pay: string;
    year: number;
    year_basic_pay: string | null;
    thirteenth_month_paid_before: string | null;
    employee: { code: string; name: string; position: string | null };
    pay_basis: string;
    pay_basis_label: string;
    rate: string;
    daily_rate: string;
    days_worked: string;
    paid_leave_days: string;
    absent_days: string;
    holiday_days: string;
    rest_days_worked: string;
    late_minutes: number;
    undertime_minutes: number;
    overtime_minutes: number;
    basic_pay: string;
    overtime_pay: string;
    holiday_pay: string;
    rest_day_pay: string;
    commission: string;
    other_earnings: string;
    absence_deduction: string;
    tardiness_deduction: string;
    gross_pay: string;
    sss: string;
    philhealth: string;
    pagibig: string;
    withholding_tax: string;
    other_deductions: string;
    loan_deductions: string;
    net_pay: string;
    sss_employer: string;
    sss_ec: string;
    philhealth_employer: string;
    pagibig_employer: string;
    adjustments: PayslipAdjustment[];
    loans: { id: number; label: string; amount: string }[];
};

function Line({
    label,
    value,
    negative = false,
    strong = false,
    always = false,
}: {
    label: string;
    value: string;
    negative?: boolean;
    strong?: boolean;
    always?: boolean;
}) {
    if (!always && Number(value) === 0) {
        return null;
    }

    return (
        <div
            className={cn(
                'flex justify-between gap-4 py-1',
                strong && 'border-t border-current/15 pt-2 font-semibold',
            )}
        >
            <span>{label}</span>
            <span className="tabular-nums">
                {negative && Number(value) !== 0 ? '−' : ''}
                {formatMoney(value)}
            </span>
        </div>
    );
}

/**
 * Earnings and deductions columns of a payslip, plus the attendance figures it was computed from.
 */
export function PayslipBreakdown({ payslip }: { payslip: PayslipData }) {
    const earnings = payslip.adjustments.filter(
        (adjustment) => adjustment.kind === 'earning',
    );
    const deductions = payslip.adjustments.filter(
        (adjustment) => adjustment.kind === 'deduction',
    );
    const days = (value: string) => Number(value).toString();

    return (
        <div className="grid gap-4 text-sm">
            {payslip.is_final_pay && (
                <p className="text-xs opacity-70">
                    Final pay · basic pay earned in {payslip.year}:{' '}
                    {formatMoney(payslip.year_basic_pay)}
                    {Number(payslip.thirteenth_month_paid_before) > 0 &&
                        ` · 13th month already given ${formatMoney(payslip.thirteenth_month_paid_before)}`}
                    {' · '}withholding tax settles the whole year
                </p>
            )}
            {payslip.is_thirteenth_month ? (
                <p className="text-xs opacity-70">
                    Basic pay earned in {payslip.year}:{' '}
                    {formatMoney(payslip.year_basic_pay)} ÷ 12
                    {Number(payslip.thirteenth_month_paid_before) > 0 &&
                        `, less ${formatMoney(payslip.thirteenth_month_paid_before)} already given`}
                </p>
            ) : (
                <p className="text-xs opacity-70">
                    {payslip.pay_basis_label} {formatMoney(payslip.rate)} ·
                    daily {formatMoney(payslip.daily_rate)} · worked{' '}
                    {days(payslip.days_worked)} d · paid leave{' '}
                    {days(payslip.paid_leave_days)} d · absent{' '}
                    {days(payslip.absent_days)} d
                    {Number(payslip.holiday_days) > 0 &&
                        ` · unworked holidays ${days(payslip.holiday_days)} d`}
                    {Number(payslip.rest_days_worked) > 0 &&
                        ` · rest days worked ${days(payslip.rest_days_worked)}`}
                    {payslip.late_minutes > 0 &&
                        ` · late ${payslip.late_minutes} min`}
                    {payslip.undertime_minutes > 0 &&
                        ` · undertime ${payslip.undertime_minutes} min`}
                    {payslip.overtime_minutes > 0 &&
                        ` · OT ${payslip.overtime_minutes} min`}
                </p>
            )}
            <div className="grid gap-6 sm:grid-cols-2">
                <div>
                    <p className="mb-1 text-xs font-semibold tracking-wide uppercase opacity-70">
                        Earnings
                    </p>
                    <Line
                        label={
                            payslip.is_thirteenth_month
                                ? '13th month pay'
                                : 'Basic pay'
                        }
                        value={payslip.basic_pay}
                        always
                    />
                    <Line label="Overtime" value={payslip.overtime_pay} />
                    <Line label="Holiday pay" value={payslip.holiday_pay} />
                    <Line label="Rest day pay" value={payslip.rest_day_pay} />
                    <Line label="Commission" value={payslip.commission} />
                    <Line
                        label="13th month pay (prorated)"
                        value={payslip.thirteenth_month_pay}
                    />
                    <Line
                        label={`Unused leave (${Number(payslip.leave_conversion_days)} days)`}
                        value={payslip.leave_conversion_pay}
                    />
                    {earnings.map((adjustment) => (
                        <Line
                            key={adjustment.id}
                            label={`${adjustment.description}${adjustment.is_taxable ? '' : ' (non-taxable)'}`}
                            value={adjustment.amount}
                        />
                    ))}
                    <Line
                        label="Absences"
                        value={payslip.absence_deduction}
                        negative
                    />
                    <Line
                        label="Late and undertime"
                        value={payslip.tardiness_deduction}
                        negative
                    />
                    <Line
                        label="Gross pay"
                        value={payslip.gross_pay}
                        strong
                        always
                    />
                </div>
                <div>
                    <p className="mb-1 text-xs font-semibold tracking-wide uppercase opacity-70">
                        Deductions
                    </p>
                    <Line
                        label="SSS"
                        value={payslip.sss}
                        always={!payslip.is_thirteenth_month}
                    />
                    <Line
                        label="PhilHealth"
                        value={payslip.philhealth}
                        always={!payslip.is_thirteenth_month}
                    />
                    <Line
                        label="Pag-IBIG"
                        value={payslip.pagibig}
                        always={!payslip.is_thirteenth_month}
                    />
                    {Number(payslip.withholding_tax) < 0 ? (
                        <Line
                            label="Tax refund (added)"
                            value={String(-Number(payslip.withholding_tax))}
                        />
                    ) : (
                        <Line
                            label="Withholding tax"
                            value={payslip.withholding_tax}
                            always
                        />
                    )}
                    {deductions.map((adjustment) => (
                        <Line
                            key={adjustment.id}
                            label={adjustment.description}
                            value={adjustment.amount}
                        />
                    ))}
                    {payslip.loans.map((loan) => (
                        <Line
                            key={`loan-${loan.id}`}
                            label={loan.label}
                            value={loan.amount}
                        />
                    ))}
                    <Line
                        label="Net pay"
                        value={payslip.net_pay}
                        strong
                        always
                    />
                </div>
            </div>
        </div>
    );
}
