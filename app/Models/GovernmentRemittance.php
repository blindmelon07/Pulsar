<?php

namespace App\Models;

use App\Enums\GovernmentAgency;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A month's contributions (or withheld tax) paid to one agency. The employer share is posted as an expense;
 * the employee share and loan amounts were already withheld from pay.
 *
 * @property int $id
 * @property Carbon $month first day of the month
 * @property GovernmentAgency $agency
 * @property string $employee_share
 * @property string $employer_share
 * @property string $loans
 * @property string $total
 * @property Carbon $paid_on
 * @property string|null $reference
 * @property int|null $expense_id
 * @property int $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['month', 'agency', 'employee_share', 'employer_share', 'loans', 'total', 'paid_on', 'reference', 'expense_id', 'user_id'])]
class GovernmentRemittance extends Model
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
            'month' => 'date',
            'agency' => GovernmentAgency::class,
            'employee_share' => 'decimal:2',
            'employer_share' => 'decimal:2',
            'loans' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_on' => 'date',
        ];
    }

    public function auditLabel(): string
    {
        return $this->agency->label().' '.$this->month->format('M Y');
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
