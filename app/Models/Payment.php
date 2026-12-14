<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;

/**
 * Money received for a sale or quotation down payment. A negative amount is a refund paid out.
 * register_session_id is set when the money passed through a register drawer.
 *
 * @property int $id
 * @property string $payable_type
 * @property int $payable_id
 * @property int|null $register_session_id
 * @property PaymentMethod $method
 * @property string $amount
 * @property string|null $reference
 * @property string|null $or_number official receipt number issued by a field collector
 * @property int|null $cheque_id
 * @property int|null $remittance_id set once a field collection has been turned over to a cashier
 * @property string|null $notes
 * @property string|null $latitude
 * @property string|null $longitude
 * @property int $user_id
 * @property Carbon $paid_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['payable_type', 'payable_id', 'register_session_id', 'remittance_id', 'method', 'amount', 'reference', 'or_number', 'cheque_id', 'notes', 'latitude', 'longitude', 'user_id', 'paid_at'])]
class Payment extends Model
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
            'method' => PaymentMethod::class,
            'amount' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function payable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<Cheque, $this>
     */
    public function cheque(): BelongsTo
    {
        return $this->belongsTo(Cheque::class);
    }

    /**
     * @return BelongsTo<Remittance, $this>
     */
    public function remittance(): BelongsTo
    {
        return $this->belongsTo(Remittance::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<RegisterSession, $this>
     */
    public function registerSession(): BelongsTo
    {
        return $this->belongsTo(RegisterSession::class);
    }
}
