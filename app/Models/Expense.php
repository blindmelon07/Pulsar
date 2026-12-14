<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An operating expense. When paid in cash from a register drawer it is linked to the cash-out movement it created.
 *
 * @property int $id
 * @property string $number
 * @property int $expense_category_id
 * @property Carbon $expense_date
 * @property string|null $payee
 * @property string $description
 * @property string $amount
 * @property PaymentMethod $method
 * @property string|null $reference
 * @property int|null $register_cash_movement_id
 * @property int $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['number', 'expense_category_id', 'expense_date', 'payee', 'description', 'amount', 'method', 'reference', 'register_cash_movement_id', 'user_id'])]
class Expense extends Model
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
            'expense_date' => 'date',
            'amount' => 'decimal:2',
            'method' => PaymentMethod::class,
        ];
    }

    /**
     * @return BelongsTo<ExpenseCategory, $this>
     */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ExpenseCategory::class, 'expense_category_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<RegisterCashMovement, $this>
     */
    public function cashMovement(): BelongsTo
    {
        return $this->belongsTo(RegisterCashMovement::class, 'register_cash_movement_id');
    }
}
