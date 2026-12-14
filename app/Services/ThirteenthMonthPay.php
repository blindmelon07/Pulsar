<?php

namespace App\Services;

use App\Enums\PayBasis;
use App\Enums\PayrollKind;
use App\Enums\PayrollStatus;
use App\Enums\PayslipAdjustmentKind;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipAdjustment;
use App\Support\Money;
use Illuminate\Support\Collection;

/**
 * 13th month pay (PD 851): one twelfth of the basic pay earned in the calendar year, less any 13th month pay
 * already given that year, so a mid-year advance or a January true-up run pays only the difference.
 *
 * Basic pay earned is basic pay less absences, late and undertime, from finalized and paid regular payrolls whose
 * period ends in the year; overtime, holiday and rest-day premiums, commission and allowances are left out.
 * It carries no SSS, PhilHealth or Pag-IBIG. 13th month pay up to the yearly exemption is tax-free; tax on the
 * excess is the extra annual tax it adds on top of the year's taxable regular pay.
 *
 * @phpstan-type Basis array{basic: int, taxable: int, paid_before: int, withheld: int}
 */
class ThirteenthMonthPay
{
    public function __construct(private PayrollContributions $contributions) {}

    /**
     * What each employee earned, was taxed on and was withheld in the run's year, and the 13th month pay already
     * given (by 13th month runs or a final pay), from finalized and paid payrolls other than this run.
     *
     * @return Collection<int, Basis> keyed by employee id
     */
    public function basis(PayrollRun $run): Collection
    {
        $year = $run->period_start->year;

        $payslips = Payslip::query()
            ->whereHas('payrollRun', fn ($query) => $query
                ->whereKeyNot($run->id)
                ->whereIn('status', [PayrollStatus::Finalized, PayrollStatus::Paid])
                ->whereDate('period_end', '>=', "{$year}-01-01")
                ->whereDate('period_end', '<=', "{$year}-12-31"))
            ->with(['payrollRun:id,kind', 'adjustments'])
            ->get();

        return $payslips->groupBy('employee_id')->map(function (Collection $payslips): array {
            $basis = ['basic' => 0, 'taxable' => 0, 'paid_before' => 0, 'withheld' => 0];

            foreach ($payslips as $payslip) {
                $basis['withheld'] += Money::toCents($payslip->withholding_tax);
                $basis['paid_before'] += Money::toCents($payslip->thirteenth_month_pay);

                if ($payslip->payrollRun->kind === PayrollKind::ThirteenthMonth) {
                    $basis['paid_before'] += Money::toCents($payslip->basic_pay);

                    continue;
                }

                $basis['basic'] += max(0, Money::toCents($payslip->basic_pay) - Money::toCents($payslip->absence_deduction) - Money::toCents($payslip->tardiness_deduction));

                $nonTaxable = $payslip->adjustments
                    ->filter(fn (PayslipAdjustment $adjustment): bool => $adjustment->kind === PayslipAdjustmentKind::Earning && ! $adjustment->is_taxable)
                    ->sum(fn (PayslipAdjustment $adjustment): int => Money::toCents($adjustment->amount));

                $basis['taxable'] += max(0, Money::toCents($payslip->gross_pay) - $nonTaxable
                    - Money::toCents($payslip->sss) - Money::toCents($payslip->philhealth) - Money::toCents($payslip->pagibig));
            }

            return $basis;
        });
    }

    /**
     * Payslip attributes for one employee. Manual earnings and deductions on the payslip are applied too.
     *
     * @param  Basis  $basis
     * @param  Collection<int, PayslipAdjustment>  $adjustments
     * @return array<string, mixed>
     */
    public function compute(Employee $employee, array $basis, Collection $adjustments): array
    {
        $rateCents = Money::toCents($employee->rate);
        $daily = $employee->pay_basis === PayBasis::Monthly ? (int) round($rateCents / (int) config('pulsar.payroll.days_per_month')) : $rateCents;

        $due = max(0, (int) round($basis['basic'] / 12) - $basis['paid_before']);

        $earnings = $adjustments->filter(fn (PayslipAdjustment $adjustment): bool => $adjustment->kind === PayslipAdjustmentKind::Earning);
        $otherEarnings = $earnings->sum(fn (PayslipAdjustment $adjustment): int => Money::toCents($adjustment->amount));
        $taxableEarnings = $earnings->filter(fn (PayslipAdjustment $adjustment): bool => $adjustment->is_taxable)->sum(fn (PayslipAdjustment $adjustment): int => Money::toCents($adjustment->amount));
        $otherDeductions = $adjustments->filter(fn (PayslipAdjustment $adjustment): bool => $adjustment->kind === PayslipAdjustmentKind::Deduction)
            ->sum(fn (PayslipAdjustment $adjustment): int => Money::toCents($adjustment->amount));

        $exempt = (int) config('pulsar.payroll.thirteenth_month_tax_exempt') * 100;
        $excessBefore = max(0, $basis['paid_before'] - $exempt);
        $excess = max(0, $basis['paid_before'] + $due - $exempt) - $excessBefore;

        $tax = 0;

        if ($employee->has_government_deductions && $excess + $taxableEarnings > 0) {
            $alreadyTaxable = $basis['taxable'] + $excessBefore;
            $tax = $this->contributions->annualTax($alreadyTaxable + $excess + $taxableEarnings) - $this->contributions->annualTax($alreadyTaxable);
        }

        $gross = $due + $otherEarnings;
        $zero = Money::fromCents(0);

        return [
            'pay_basis' => $employee->pay_basis,
            'rate' => $employee->rate,
            'daily_rate' => Money::fromCents($daily),
            'days_worked' => 0,
            'paid_leave_days' => 0,
            'absent_days' => 0,
            'holiday_days' => 0,
            'rest_days_worked' => 0,
            'late_minutes' => 0,
            'undertime_minutes' => 0,
            'overtime_minutes' => 0,
            'basic_pay' => Money::fromCents($due),
            'overtime_pay' => $zero,
            'holiday_pay' => $zero,
            'rest_day_pay' => $zero,
            'commission' => $zero,
            'other_earnings' => Money::fromCents($otherEarnings),
            'thirteenth_month_pay' => $zero,
            'leave_conversion_days' => 0,
            'leave_conversion_pay' => $zero,
            'absence_deduction' => $zero,
            'tardiness_deduction' => $zero,
            'gross_pay' => Money::fromCents($gross),
            'sss' => $zero,
            'philhealth' => $zero,
            'pagibig' => $zero,
            'withholding_tax' => Money::fromCents($tax),
            'other_deductions' => Money::fromCents($otherDeductions),
            'net_pay' => Money::fromCents($gross - $tax - $otherDeductions),
            'sss_employer' => $zero,
            'sss_ec' => $zero,
            'philhealth_employer' => $zero,
            'pagibig_employer' => $zero,
            'year_basic_pay' => Money::fromCents($basis['basic']),
            'thirteenth_month_paid_before' => Money::fromCents($basis['paid_before']),
        ];
    }
}
