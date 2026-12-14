<?php

namespace App\Services;

use App\Enums\PayrollKind;
use App\Enums\PayrollStatus;
use App\Enums\PayslipAdjustmentKind;
use App\Models\Employee;
use App\Models\Payslip;
use App\Models\PayslipAdjustment;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * A calendar year's compensation per employee, as reported on BIR Form 2316 and the 1604-C alphalist.
 * Built from finalized and paid payrolls whose pay date falls in the year (compensation is reported when paid).
 *
 * Non-taxable: 13th month pay and other benefits up to the yearly exemption, de minimis (non-taxable earnings and
 * tax-free converted vacation leave), and the employee's SSS, PhilHealth and Pag-IBIG contributions.
 * Taxable: basic salary (net of absences, late and undertime, less those contributions), overtime, holiday and
 * rest-day pay, commission, 13th month above the exemption, and other taxable earnings.
 * gross = non-taxable + taxable.
 *
 * @phpstan-type Compensation array{
 *     employee_id: int, code: string, name: string, last_name: string, first_name: string, tin: string|null, address: string|null,
 *     position: string|null, period_from: string, period_to: string, separated: bool,
 *     gross: int, thirteenth_month_non_taxable: int, de_minimis: int, contributions: int, non_taxable_total: int,
 *     basic_salary: int, overtime_holiday_pay: int, commission: int, thirteenth_month_taxable: int, other_taxable: int, taxable_total: int,
 *     tax_due: int, tax_withheld: int, difference: int
 * }
 */
class AnnualCompensation
{
    public function __construct(private PayrollContributions $contributions) {}

    /**
     * @param  list<int>|null  $employeeIds  limit to these employees
     * @return Collection<int, Compensation> keyed by employee id, sorted by name
     */
    public function forYear(int $year, ?array $employeeIds = null): Collection
    {
        $payslips = Payslip::query()
            ->when($employeeIds !== null, fn ($query) => $query->whereIn('employee_id', $employeeIds))
            ->whereHas('payrollRun', fn ($query) => $query
                ->whereIn('status', [PayrollStatus::Finalized, PayrollStatus::Paid])
                ->whereDate('pay_date', '>=', "{$year}-01-01")
                ->whereDate('pay_date', '<=', "{$year}-12-31"))
            ->with(['payrollRun:id,kind', 'adjustments', 'employee'])
            ->get();

        return $payslips->groupBy('employee_id')
            ->map(fn (Collection $payslips): array => $this->summarize($year, $payslips->first()->employee, $payslips))
            ->sortBy(fn (array $row): string => $row['last_name'].' '.$row['first_name']);
    }

    /**
     * @param  Collection<int, Payslip>  $payslips
     * @return Compensation
     */
    private function summarize(int $year, Employee $employee, Collection $payslips): array
    {
        $cents = fn (string $column): int => $payslips->sum(fn (Payslip $payslip): int => Money::toCents($payslip->{$column}));
        $isThirteenth = fn (Payslip $payslip): bool => $payslip->payrollRun->kind === PayrollKind::ThirteenthMonth;

        $basic = $payslips->reject($isThirteenth)->sum(fn (Payslip $payslip): int => Money::toCents($payslip->basic_pay)
            - Money::toCents($payslip->absence_deduction) - Money::toCents($payslip->tardiness_deduction));
        $thirteenth = $payslips->filter($isThirteenth)->sum(fn (Payslip $payslip): int => Money::toCents($payslip->basic_pay)) + $cents('thirteenth_month_pay');

        $earnings = $payslips->flatMap(fn (Payslip $payslip): Collection => $payslip->adjustments)
            ->filter(fn (PayslipAdjustment $adjustment): bool => $adjustment->kind === PayslipAdjustmentKind::Earning);
        $nonTaxableEarnings = $earnings->reject(fn (PayslipAdjustment $adjustment): bool => $adjustment->is_taxable)->sum(fn (PayslipAdjustment $adjustment): int => Money::toCents($adjustment->amount));
        $taxableEarnings = $earnings->filter(fn (PayslipAdjustment $adjustment): bool => $adjustment->is_taxable)->sum(fn (PayslipAdjustment $adjustment): int => Money::toCents($adjustment->amount));

        $taxFreeDays = (float) config('pulsar.payroll.final_pay.tax_free_vacation_days');
        $taxFreeLeave = $payslips->sum(fn (Payslip $payslip): int => min(
            Money::toCents($payslip->leave_conversion_pay),
            (int) round(Money::toCents($payslip->daily_rate) * min((float) $payslip->leave_conversion_days, $taxFreeDays)),
        ));
        $taxableLeave = $cents('leave_conversion_pay') - $taxFreeLeave;

        $exempt = (int) config('pulsar.payroll.thirteenth_month_tax_exempt') * 100;
        $thirteenthNonTaxable = min($thirteenth, $exempt);
        $contributions = $cents('sss') + $cents('philhealth') + $cents('pagibig');
        $deMinimis = $nonTaxableEarnings + $taxFreeLeave;

        $basicSalary = $basic - $contributions;
        $overtime = $cents('overtime_pay') + $cents('holiday_pay') + $cents('rest_day_pay');
        $taxableTotal = $basicSalary + $overtime + $cents('commission') + ($thirteenth - $thirteenthNonTaxable) + $taxableEarnings + $taxableLeave;
        $nonTaxableTotal = $thirteenthNonTaxable + $deMinimis + $contributions;

        $taxDue = $employee->has_government_deductions ? $this->contributions->annualTax(max(0, $taxableTotal)) : 0;
        $withheld = $cents('withholding_tax');

        $start = CarbonImmutable::create($year);
        $end = $start->endOfYear();
        $hired = CarbonImmutable::parse($employee->hired_on);
        $separated = $employee->separated_on !== null ? CarbonImmutable::parse($employee->separated_on) : null;

        return [
            'employee_id' => $employee->id,
            'code' => $employee->code,
            'name' => $employee->fullName(),
            'last_name' => $employee->last_name,
            'first_name' => $employee->first_name,
            'tin' => $employee->tin,
            'address' => $employee->address,
            'position' => $employee->position,
            'period_from' => $hired->max($start)->toDateString(),
            'period_to' => ($separated !== null && $separated->lt($end) ? $separated : $end)->toDateString(),
            'separated' => $separated !== null && $separated->lte($end),
            'gross' => $cents('gross_pay'),
            'thirteenth_month_non_taxable' => $thirteenthNonTaxable,
            'de_minimis' => $deMinimis,
            'contributions' => $contributions,
            'non_taxable_total' => $nonTaxableTotal,
            'basic_salary' => $basicSalary,
            'overtime_holiday_pay' => $overtime,
            'commission' => $cents('commission'),
            'thirteenth_month_taxable' => $thirteenth - $thirteenthNonTaxable,
            'other_taxable' => $taxableEarnings + $taxableLeave,
            'taxable_total' => $taxableTotal,
            'tax_due' => $taxDue,
            'tax_withheld' => $withheld,
            'difference' => $taxDue - $withheld,
        ];
    }
}
