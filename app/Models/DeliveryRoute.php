<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\DeliveryRouteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A regular route: customers visited in order on set weekdays. Named DeliveryRoute to avoid clashing with the Route facade.
 *
 * @property int $id
 * @property string $code
 * @property string $name
 * @property int|null $territory_id
 * @property list<int> $visit_days ISO weekdays, 1 = Monday … 7 = Sunday
 * @property string|null $notes
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Table('routes')]
#[Fillable(['code', 'name', 'territory_id', 'visit_days', 'notes', 'is_active'])]
class DeliveryRoute extends Model
{
    use Auditable;

    /** @use HasFactory<DeliveryRouteFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'visit_days' => 'array',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Territory, $this>
     */
    public function territory(): BelongsTo
    {
        return $this->belongsTo(Territory::class);
    }

    /**
     * @return HasMany<RouteStop, $this>
     */
    public function stops(): HasMany
    {
        return $this->hasMany(RouteStop::class, 'route_id')->orderBy('sequence');
    }
}
