<?php

namespace App\Models;

use App\Enums\PayrollFrequency;
use App\Enums\PayrollKind;
use App\Enums\PayrollStatus;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One pay period's payroll. Payslips are generated from attendance while it is a draft; finalizing locks them,
 * and paying it posts the gross payroll as one salaries expense.
 *
 * @property int $id
 * @property string $number
 * @property PayrollKind $kind
 * @property int|null $employee_id final pay runs: the separated employee
 * @property PayrollFrequency $frequency
 * @property Carbon $period_start
 * @property Carbon $period_end
 * @property Carbon $pay_date
 * @property PayrollStatus $status
 * @property string $gross_total
 * @property string $deductions_total
 * @property string $net_total
 * @property string|null $notes
 * @property int|null $expense_id
 * @property int $user_id
 * @property Carbon|null $finalized_at
 * @property Carbon|null $paid_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['number', 'kind', 'employee_id', 'frequency', 'period_start', 'period_end', 'pay_date', 'status', 'gross_total', 'deductions_total', 'net_total', 'notes', 'expense_id', 'user_id', 'finalized_at', 'paid_at'])]
class PayrollRun extends Model
{
    use Auditable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'kind' => PayrollKind::class,
            'frequency' => PayrollFrequency::class,
            'period_start' => 'date',
            'period_end' => 'date',
            'pay_date' => 'date',
            'status' => PayrollStatus::class,
            'gross_total' => 'decimal:2',
            'deductions_total' => 'decimal:2',
            'net_total' => 'decimal:2',
            'finalized_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function isDraft(): bool
    {
        return $this->status === PayrollStatus::Draft;
    }

    public function isThirteenthMonth(): bool
    {
        return $this->kind === PayrollKind::ThirteenthMonth;
    }

    public function isFinalPay(): bool
    {
        return $this->kind === PayrollKind::FinalPay;
    }

    public function periodLabel(): string
    {
        if ($this->isThirteenthMonth()) {
            return '13th month '.$this->period_start->year;
        }

        return $this->period_start->format('M j').' – '.$this->period_end->format('M j, Y');
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return HasMany<Payslip, $this>
     */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }

    /**
     * @return BelongsTo<Expense, $this>
     */
    public function expense(): BelongsTo
    {
        return $this->belongsTo(Expense::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
