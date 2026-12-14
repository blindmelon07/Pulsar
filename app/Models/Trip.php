<?php

namespace App\Models;

use App\Enums\TripStatus;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A run on a date with a vehicle and crew. Deliveries are loaded from warehouse_id.
 *
 * @property int $id
 * @property string $number
 * @property int|null $route_id
 * @property Carbon $trip_date
 * @property int|null $vehicle_id
 * @property int $warehouse_id
 * @property int|null $driver_id
 * @property int|null $helper_id
 * @property int|null $sales_agent_id
 * @property TripStatus $status
 * @property Carbon|null $picked_at
 * @property Carbon|null $loaded_at
 * @property Carbon|null $started_at
 * @property Carbon|null $completed_at
 * @property string|null $notes
 * @property int $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['number', 'route_id', 'trip_date', 'vehicle_id', 'warehouse_id', 'driver_id', 'helper_id', 'sales_agent_id', 'status', 'picked_at', 'loaded_at', 'started_at', 'completed_at', 'notes', 'user_id'])]
class Trip extends Model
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
            'trip_date' => 'date',
            'status' => TripStatus::class,
            'picked_at' => 'datetime',
            'loaded_at' => 'datetime',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
        ];
    }

    /**
     * Trips where the agent is the driver, helper or sales agent.
     *
     * @param  Builder<Trip>  $query
     */
    #[Scope]
    protected function crewedBy(Builder $query, Agent $agent): void
    {
        $query->where(fn (Builder $query) => $query
            ->where('driver_id', $agent->id)
            ->orWhere('helper_id', $agent->id)
            ->orWhere('sales_agent_id', $agent->id));
    }

    public function isCrew(Agent $agent): bool
    {
        return in_array($agent->id, [$this->driver_id, $this->helper_id, $this->sales_agent_id], true);
    }

    /**
     * @return BelongsTo<DeliveryRoute, $this>
     */
    public function route(): BelongsTo
    {
        return $this->belongsTo(DeliveryRoute::class, 'route_id');
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function driver(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'driver_id');
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function helper(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'helper_id');
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function salesAgent(): BelongsTo
    {
        return $this->belongsTo(Agent::class, 'sales_agent_id');
    }

    /**
     * @return HasMany<TripStop, $this>
     */
    public function stops(): HasMany
    {
        return $this->hasMany(TripStop::class)->orderBy('sequence');
    }

    /**
     * @return HasMany<Delivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }
}
