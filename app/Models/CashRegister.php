<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\CashRegisterFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A POS terminal. Sales rung up on it take stock from its warehouse.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int $warehouse_id
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['code', 'name', 'warehouse_id', 'is_active'])]
class CashRegister extends Model
{
    use Auditable;

    /** @use HasFactory<CashRegisterFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return HasMany<RegisterSession, $this>
     */
    public function sessions(): HasMany
    {
        return $this->hasMany(RegisterSession::class);
    }

    /**
     * @return HasOne<RegisterSession, $this>
     */
    public function openSession(): HasOne
    {
        return $this->hasOne(RegisterSession::class)->whereNull('closed_at');
    }
}
