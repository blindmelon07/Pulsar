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
 * net_pay = gross_pay − SSS − PhilHealth − Pag-IBIG − withholding tax − other deductions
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
 * @property string $absence_deduction
 * @property string $tardiness_deduction
 * @property string $gross_pay
 * @property string $sss
 * @property string $philhealth
 * @property string $pagibig
 * @property string $withholding_tax
 * @property string $other_deductions
 * @property string $net_pay
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'payroll_run_id', 'employee_id', 'pay_basis', 'rate', 'daily_rate', 'days_worked', 'paid_leave_days', 'absent_days', 'holiday_days',
    'rest_days_worked', 'late_minutes', 'undertime_minutes', 'overtime_minutes', 'basic_pay', 'overtime_pay', 'holiday_pay', 'rest_day_pay',
    'commission', 'other_earnings', 'absence_deduction', 'tardiness_deduction', 'gross_pay', 'sss', 'philhealth', 'pagibig',
    'withholding_tax', 'other_deductions', 'net_pay',
])]
class Payslip extends Model
{
    /**
     * Money columns, in payslip order.
     */
    public const MONEY = [
        'basic_pay', 'overtime_pay', 'holiday_pay', 'rest_day_pay', 'commission', 'other_earnings', 'absence_deduction',
        'tardiness_deduction', 'gross_pay', 'sss', 'philhealth', 'pagibig', 'withholding_tax', 'other_deductions', 'net_pay',
    ];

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
            ...array_fill_keys(self::MONEY, 'decimal:2'),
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
     * @return HasMany<PayslipAdjustment, $this>
     */
    public function adjustments(): HasMany
    {
        return $this->hasMany(PayslipAdjustment::class);
    }
}
