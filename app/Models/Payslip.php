<?php

namespace App\Models;

use App\Enums\PayBasis;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One employee's pay for a payroll run. Rates and attendance figures are snapshotted when the run is generated.
 *
 * gross_pay = basic + overtime + holiday + rest day + commission + other earnings − absence − tardiness
 * net_pay = gross_pay − SSS − PhilHealth − Pag-IBIG − withholding tax − other deductions − loan deductions
 * Employer shares are the company's own contributions, recorded for the monthly remittance; they are not taken from pay.
 *
 * @property int $id
 * @property int $payroll_run_id
 * @property int $employee_id
 * @property PayBasis $pay_basis
 * @property string $rate
 * @property string $daily_rate
 * @property string $days_worked
 * @property string $paid_leave_days
 * @property string $absent_days
 * @property string $holiday_days
 * @property string $rest_days_worked
 * @property int $late_minutes
 * @property int $undertime_minutes
 * @property int $overtime_minutes
 * @property string $basic_pay
 * @property string $overtime_pay
 * @property string $holiday_pay
 * @property string $rest_day_pay
 * @property string $commission
 * @property string $other_earnings
 * @property string $thirteenth_month_pay final pay: prorated 13th month
 * @property string $leave_conversion_days final pay: unused leave days converted to cash
 * @property string $leave_conversion_pay
 * @property string $absence_deduction
 * @property string $tardiness_deduction
 * @property string $gross_pay
 * @property string $sss
 * @property string $philhealth
 * @property string $pagibig
 * @property string $withholding_tax
 * @property string $other_deductions
 * @property string $loan_deductions
 * @property string $net_pay
 * @property string $sss_employer
 * @property string $sss_ec
 * @property string $philhealth_employer
 * @property string $pagibig_employer
 * @property string|null $year_basic_pay 13th month runs: basic pay earned in the year
 * @property string|null $thirteenth_month_paid_before 13th month runs: 13th month pay already given that year
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'payroll_run_id', 'employee_id', 'pay_basis', 'rate', 'daily_rate', 'days_worked', 'paid_leave_days', 'absent_days', 'holiday_days',
    'rest_days_worked', 'late_minutes', 'undertime_minutes', 'overtime_minutes', 'basic_pay', 'overtime_pay', 'holiday_pay', 'rest_day_pay',
    'commission', 'other_earnings', 'thirteenth_month_pay', 'leave_conversion_days', 'leave_conversion_pay', 'absence_deduction',
    'tardiness_deduction', 'gross_pay', 'sss', 'philhealth', 'pagibig', 'withholding_tax', 'other_deductions', 'loan_deductions', 'net_pay', 'sss_employer', 'sss_ec', 'philhealth_employer', 'pagibig_employer',
    'year_basic_pay', 'thirteenth_month_paid_before',
])]
class Payslip extends Model
{
    /**
     * Money columns, in payslip order.
     */
    public const MONEY = [
        'basic_pay', 'overtime_pay', 'holiday_pay', 'rest_day_pay', 'commission', 'other_earnings', 'thirteenth_month_pay', 'leave_conversion_pay', 'absence_deduction',
        'tardiness_deduction', 'gross_pay', 'sss', 'philhealth', 'pagibig', 'withholding_tax', 'other_deductions', 'loan_deductions', 'net_pay',
    ];

    /**
     * Employer contribution columns.
     */
    public const EMPLOYER = ['sss_employer', 'sss_ec', 'philhealth_employer', 'pagibig_employer'];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'pay_basis' => PayBasis::class,
            'rate' => 'decimal:2',
            'daily_rate' => 'decimal:2',
            'days_worked' => 'decimal:2',
            'paid_leave_days' => 'decimal:2',
            'absent_days' => 'decimal:2',
            'holiday_days' => 'decimal:2',
            'rest_days_worked' => 'decimal:2',
            'late_minutes' => 'integer',
            'undertime_minutes' => 'integer',
            'overtime_minutes' => 'integer',
            ...array_fill_keys([...self::MONEY, ...self::EMPLOYER, 'year_basic_pay', 'thirteenth_month_paid_before', 'leave_conversion_days'], 'decimal:2'),
        ];
    }

    /**
     * @return BelongsTo<PayrollRun, $this>
     */
    public function payrollRun(): BelongsTo
    {
        return $this->belongsTo(PayrollRun::class);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * Loan repayments deducted on this payslip.
     *
     * @return HasMany<EmployeeLoanPayment, $this>
     */
    public function loanPayments(): HasMany
    {
        return $this->hasMany(EmployeeLoanPayment::class);
    }

    /**
     * @return HasMany<PayslipAdjustment, $this>
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(PayslipAdjustment::class);
    }
}
