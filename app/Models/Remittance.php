<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An agent handing their field collections to a cashier. variance = cash_received - cash_expected.
 *
 * @property int $id
 * @property string $number
 * @property int $agent_id
 * @property int $received_by
 * @property int|null $register_cash_movement_id
 * @property string $cash_expected
 * @property string $cash_received
 * @property string $cheques_total
 * @property int $cheques_count
 * @property string $other_total GCash, bank transfer and card collections, which do not pass through the agent's hands
 * @property string $variance
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['number', 'agent_id', 'received_by', 'register_cash_movement_id', 'cash_expected', 'cash_received', 'cheques_total', 'cheques_count', 'other_total', 'variance', 'notes'])]
class Remittance extends Model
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
            'cash_expected' => 'decimal:2',
            'cash_received' => 'decimal:2',
            'cheques_total' => 'decimal:2',
            'cheques_count' => 'integer',
            'other_total' => 'decimal:2',
            'variance' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
