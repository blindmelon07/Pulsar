<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\RegisterSessionCorrectionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A recount of a closed register session's cash, with the count it replaced.
 *
 * @property int $id
 * @property int $register_session_id
 * @property int $user_id
 * @property string $previous_counted_cash
 * @property string $counted_cash
 * @property array<string, int>|null $previous_breakdown
 * @property array<string, int> $cash_breakdown
 * @property string $reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['register_session_id', 'user_id', 'previous_counted_cash', 'counted_cash', 'previous_breakdown', 'cash_breakdown', 'reason'])]
class RegisterSessionCorrection extends Model
{
    /** @use HasFactory<RegisterSessionCorrectionFactory> */
    use Auditable, HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'previous_counted_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'previous_breakdown' => 'array',
            'cash_breakdown' => 'array',
        ];
    }

    /**
     * @return BelongsTo<RegisterSession, $this>
     */
    public function session(): BelongsTo
    {
        return $this->belongsTo(RegisterSession::class, 'register_session_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function auditLabel(): string
    {
        return "Correction of register session #{$this->register_session_id}";
    }
}
