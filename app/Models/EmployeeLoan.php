<?php

namespace App\Models;

use App\Enums\LoanStatus;
use App\Enums\LoanType;
use App\Models\Concerns\Auditable;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A cash advance or loan repaid by fixed deductions on each payroll from starts_on until the balance is zero.
 * Payments come from payslips (draft payslips included, so a regenerated draft re-plans its own deduction)
 * or from manual repayments.
 *
 * @property int $id
 * @property string $number
 * @property int $employee_id
 * @property LoanType $type
 * @property string $principal
 * @property string $deduction_per_period
 * @property Carbon $granted_on
 * @property Carbon $starts_on
 * @property LoanStatus $status
 * @property string|null $reference
 * @property string|null $notes
 * @property int|null $register_cash_movement_id
 * @property int $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['number', 'employee_id', 'type', 'principal', 'deduction_per_period', 'granted_on', 'starts_on', 'status', 'reference', 'notes', 'register_cash_movement_id', 'user_id'])]
class EmployeeLoan extends Model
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
            'type' => LoanType::class,
            'principal' => 'decimal:2',
            'deduction_per_period' => 'decimal:2',
            'granted_on' => 'date',
            'starts_on' => 'date',
            'status' => LoanStatus::class,
        ];
    }

    /**
     * Balance in centavos, optionally ignoring the payments made by one payslip.
     */
    public function balanceCents(?int $exceptPayslipId = null): int
    {
        $paid = $this->payments()
            ->when($exceptPayslipId, fn ($query, int $payslipId) => $query->where(fn ($query) => $query->whereNull('payslip_id')->orWhere('payslip_id', '!=', $payslipId)))
            ->sum('amount');

        return Money::toCents($this->principal) - Money::toCents((string) $paid);
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return HasMany<EmployeeLoanPayment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(EmployeeLoanPayment::class);
    }

    /**
     * @return BelongsTo<RegisterCashMovement, $this>
     */
    public function cashMovement(): BelongsTo
    {
        return $this->belongsTo(RegisterCashMovement::class, 'register_cash_movement_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
