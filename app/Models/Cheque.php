<?php

namespace App\Models;

use App\Enums\ChequeStatus;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A customer cheque. One cheque can pay several invoices (one payment row each). Post-dated when cheque_date is in the future.
 *
 * @property int $id
 * @property int $customer_id
 * @property int $received_by
 * @property string $bank
 * @property string $cheque_number
 * @property Carbon $cheque_date
 * @property string $amount
 * @property ChequeStatus $status
 * @property Carbon|null $deposited_at
 * @property Carbon|null $cleared_at
 * @property Carbon|null $bounced_at
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['customer_id', 'received_by', 'bank', 'cheque_number', 'cheque_date', 'amount', 'status', 'deposited_at', 'cleared_at', 'bounced_at', 'notes'])]
class Cheque extends Model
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
            'cheque_date' => 'date',
            'amount' => 'decimal:2',
            'status' => ChequeStatus::class,
            'deposited_at' => 'datetime',
            'cleared_at' => 'datetime',
            'bounced_at' => 'datetime',
        ];
    }

    public function isPostDated(): bool
    {
        return $this->cheque_date->isAfter(today());
    }

    /**
     * Invoice payments made with this cheque.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
