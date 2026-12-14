<?php

namespace App\Services;

use App\Enums\PayrollFrequency;
use App\Enums\PayslipAdjustmentKind;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Models\PayslipAdjustment;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Final pay of a separated employee:
 *
 * - last salary for the pay period the separation date falls in (unless a regular payroll already paid it),
 *   computed like a regular payslip, so days after the separation date are not paid;
 * - prorated 13th month: one twelfth of the year's basic pay including the last salary, less 13th month already given;
 * - unused leave converted to cash at the daily rate (which leave types, and whether this year's credits are
 *   prorated to the part of the year worked, come from config('pulsar.payroll.final_pay'));
 * - year-end tax: annual tax on the year's whole taxable pay less what was already withheld, so it can be a refund
 *   (negative withholding tax). Up to the configured number of converted vacation days and the 13th month exemption
 *   are tax-free;
 * - manual earnings (e.g. separation pay, usually non-taxable) and deductions on the payslip.
 *
 * Outstanding loan balances are deducted afterwards by PayrollService, capped at the net pay.
 *
 * @phpstan-import-type Basis from ThirteenthMonthPay
 */
class FinalPay
{
    public function __construct(
        private PayrollContributions $contributions,
        private ThirteenthMonthPay $thirteenthMonth,
        private LeaveService $leaves,
    ) {}

    /**
     * The regular pay period that contains the separation date.
     *
     * @return array{start: string, end: string}
     */
    public static function periodFor(CarbonImmutable $separatedOn, PayrollFrequency $frequency): array
    {
        if ($frequency === PayrollFrequency::SemiMonthly) {
            return $separatedOn->day <= 15
                ? ['start' => $separatedOn->startOfMonth()->toDateString(), 'end' => $separatedOn->setDay(15)->toDateString()]
                : ['start' => $separatedOn->setDay(16)->toDateString(), 'end' => $separatedOn->endOfMonth()->toDateString()];
        }

        return ['start' => $separatedOn->startOfMonth()->toDateString(), 'end' => $separatedOn->endOfMonth()->toDateString()];
    }

    /**
     * @param  array<string, mixed>|null  $salary  regular payslip attributes for the last period, or null when a regular payroll already paid it
     * @param  Collection<int, PayslipAdjustment>  $adjustments
     * @return array<string, mixed>
     */
    public function compute(PayrollRun $run, Employee $employee, ?array $salary, Collection $adjustments): array
    {
        /** @var Basis $basis */
        $basis = $this->thirteenthMonth->basis($run)->get($employee->id, ['basic' => 0, 'taxable' => 0, 'paid_before' => 0, 'withheld' => 0]);
        $base = $salary ?? $this->thirteenthMonth->compute($employee, ['basic' => 0, 'taxable' => 0, 'paid_before' => 0, 'withheld' => 0], $adjustments);
        $cents = fn (string $key): int => Money::toCents((string) $base[$key]);

        $salaryBasic = $salary === null ? 0 : max(0, $cents('basic_pay') - $cents('absence_deduction') - $cents('tardiness_deduction'));
        $yearBasic = $basis['basic'] + $salaryBasic;
        $thirteenth = max(0, (int) round($yearBasic / 12) - $basis['paid_before']);

        $leave = $this->unusedLeave($employee, $run);
        $daily = $cents('daily_rate');
        $leavePay = (int) round($daily * ($leave['vacation'] + $leave['sick']));
        $taxFreeDays = min($leave['vacation'], (float) config('pulsar.payroll.final_pay.tax_free_vacation_days'));
        $leaveTaxable = (int) round($daily * ($leave['vacation'] + $leave['sick'] - $taxFreeDays));

        $exempt = (int) config('pulsar.payroll.thirteenth_month_tax_exempt') * 100;
        $excessBefore = max(0, $basis['paid_before'] - $exempt);
        $thirteenthTaxable = max(0, $basis['paid_before'] + $thirteenth - $exempt) - $excessBefore;

        $nonTaxable = $adjustments
            ->filter(fn (PayslipAdjustment $adjustment): bool => $adjustment->kind === PayslipAdjustmentKind::Earning && ! $adjustment->is_taxable)
            ->sum(fn (PayslipAdjustment $adjustment): int => Money::toCents($adjustment->amount));
        $contributions = $cents('sss') + $cents('philhealth') + $cents('pagibig');
        $taxable = max(0, $cents('gross_pay') - $nonTaxable - $contributions) + $thirteenthTaxable + $leaveTaxable;

        $tax = $employee->has_government_deductions
            ? $this->contributions->annualTax($basis['taxable'] + $excessBefore + $taxable) - $basis['withheld']
            : 0;

        $gross = $cents('gross_pay') + $thirteenth + $leavePay;

        return [
            ...$base,
            'thirteenth_month_pay' => Money::fromCents($thirteenth),
            'leave_conversion_days' => round($leave['vacation'] + $leave['sick'], 2),
            'leave_conversion_pay' => Money::fromCents($leavePay),
            'gross_pay' => Money::fromCents($gross),
            'withholding_tax' => Money::fromCents($tax),
            'net_pay' => Money::fromCents($gross - $contributions - $tax - $cents('other_deductions')),
            'year_basic_pay' => Money::fromCents($yearBasic),
            'thirteenth_month_paid_before' => Money::fromCents($basis['paid_before']),
        ];
    }

    /**
     * Unused leave days paid out, by type. With proration, this year's credits are scaled to the days employed in
     * the year up to the separation date before subtracting leave already taken.
     *
     * @return array{vacation: float, sick: float}
     */
    public function unusedLeave(Employee $employee, PayrollRun $run): array
    {
        /** @var array{convert_leave: array{vacation: bool, sick: bool}, prorate_leave_credits: bool} $config */
        $config = config('pulsar.payroll.final_pay');
        $separatedOn = CarbonImmutable::parse($employee->separated_on ?? $run->period_end);
        $year = $separatedOn->year;
        $balances = $this->leaves->balancesFor(collect([$employee]), $year)[$employee->id];

        $share = 1.0;

        if ($config['prorate_leave_credits']) {
            $from = CarbonImmutable::parse($employee->hired_on)->max(CarbonImmutable::create($year));
            $daysInYear = CarbonImmutable::create($year)->daysInYear;
            $share = min(1.0, max(0, $from->diffInDays($separatedOn) + 1) / $daysInYear);
        }

        $unused = fn (string $type): float => $config['convert_leave'][$type]
            ? max(0.0, round((float) $balances[$type]['credits'] * $share - (float) $balances[$type]['used'], 2))
            : 0.0;

        return ['vacation' => $unused('vacation'), 'sick' => $unused('sick')];
    }
}
