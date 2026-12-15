<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\RegisterSessionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One cashier's shift on a register, from opening float to the closing cash count.
 *
 * @property int $id
 * @property int $cash_register_id
 * @property int $opened_by
 * @property string $opening_float
 * @property Carbon $opened_at
 * @property int|null $closed_by
 * @property Carbon|null $closed_at
 * @property string|null $expected_cash
 * @property string|null $counted_cash
 * @property string|null $variance
 * @property array<string, int>|null $cash_breakdown
 * @property string|null $closing_notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['cash_register_id', 'opened_by', 'opening_float', 'opened_at', 'closed_by', 'closed_at', 'expected_cash', 'counted_cash', 'variance', 'cash_breakdown', 'closing_notes'])]
class RegisterSession extends Model
{
    use Auditable;

    /** @use HasFactory<RegisterSessionFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'opening_float' => 'decimal:2',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
            'expected_cash' => 'decimal:2',
            'counted_cash' => 'decimal:2',
            'variance' => 'decimal:2',
            'cash_breakdown' => 'array',
        ];
    }

    public function isOpen(): bool
    {
        return $this->closed_at === null;
    }

    /**
     * @param  Builder<RegisterSession>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->whereNull('closed_at');
    }

    /**
     * @return BelongsTo<CashRegister, $this>
     */
    public function register(): BelongsTo
    {
        return $this->belongsTo(CashRegister::class, 'cash_register_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function opener(): BelongsTo
    {
        return $this->belongsTo(User::class, 'opened_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function closer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    /**
     * @return HasMany<Sale, $this>
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }

    /**
     * Every payment and refund taken at this register during the session, whatever document it was for.
     *
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    /**
     * @return HasMany<RegisterCashMovement, $this>
     */
    public function cashMovements(): HasMany
    {
        return $this->hasMany(RegisterCashMovement::class);
    }

    /**
     * @return HasMany<RegisterSessionCorrection, $this>
     */
    public function corrections(): HasMany
    {
        return $this->hasMany(RegisterSessionCorrection::class);
    }
}
