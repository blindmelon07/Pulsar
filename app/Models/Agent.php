<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\AgentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A field person linked to a user login. One person can be a sales agent, driver and collector at once.
 *
 * @property int $id
 * @property int $user_id
 * @property string $code
 * @property bool $is_sales_agent
 * @property bool $is_driver
 * @property bool $is_collector
 * @property int|null $territory_id
 * @property int|null $van_warehouse_id
 * @property string|null $phone
 * @property string|null $license_number
 * @property string $commission_rate percent of collections
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['user_id', 'code', 'is_sales_agent', 'is_driver', 'is_collector', 'territory_id', 'van_warehouse_id', 'phone', 'license_number', 'commission_rate', 'is_active'])]
class Agent extends Model
{
    use Auditable;

    /** @use HasFactory<AgentFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_sales_agent' => 'boolean',
            'is_driver' => 'boolean',
            'is_collector' => 'boolean',
            'commission_rate' => 'decimal:2',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return list<string>
     */
    public function typeLabels(): array
    {
        return array_values(array_filter([
            $this->is_sales_agent ? 'Sales agent' : null,
            $this->is_driver ? 'Driver' : null,
            $this->is_collector ? 'Collector' : null,
        ]));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<Territory, $this>
     */
    public function territory(): BelongsTo
    {
        return $this->belongsTo(Territory::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function vanWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'van_warehouse_id');
    }

    /**
     * @return HasMany<AgentTarget, $this>
     */
    public function targets(): HasMany
    {
        return $this->hasMany(AgentTarget::class);
    }

    /**
     * @return HasMany<Remittance, $this>
     */
    public function remittances(): HasMany
    {
        return $this->hasMany(Remittance::class);
    }
}
