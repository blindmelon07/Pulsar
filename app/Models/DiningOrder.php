<?php

namespace App\Models;

use App\Enums\DiningOrderStatus;
use App\Enums\DiningOrderType;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An open table, bar tab or takeout order. Items are added in rounds; paying turns them into one or more sales.
 * Changed only through App\Services\DiningOrderService.
 *
 * @property int $id
 * @property string $number
 * @property DiningOrderType $type
 * @property DiningOrderStatus $status
 * @property int|null $dining_table_id
 * @property-read DiningTable|null $diningTable
 * @property string|null $name the guest or tab name
 * @property int|null $guests
 * @property string $service_charge_percent
 * @property int $user_id
 * @property Carbon $opened_at
 * @property Carbon|null $closed_at
 * @property string|null $cancel_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'number', 'type', 'status', 'dining_table_id', 'name', 'guests', 'service_charge_percent', 'user_id',
    'opened_at', 'closed_at', 'cancel_reason',
])]
class DiningOrder extends Model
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
            'type' => DiningOrderType::class,
            'status' => DiningOrderStatus::class,
            'guests' => 'integer',
            'service_charge_percent' => 'decimal:2',
            'opened_at' => 'datetime',
            'closed_at' => 'datetime',
        ];
    }

    /**
     * What staff call the order: its table and/or guest name, else its number. Needs the table relation loaded.
     */
    public function title(): string
    {
        $parts = array_filter([$this->diningTable?->name, $this->name]);

        return $parts === [] ? "{$this->type->label()} {$this->number}" : implode(' · ', $parts);
    }

    /**
     * @param  Builder<DiningOrder>  $query
     */
    #[Scope]
    protected function open(Builder $query): void
    {
        $query->where('status', DiningOrderStatus::Open);
    }

    /**
     * @return BelongsTo<DiningTable, $this>
     */
    public function diningTable(): BelongsTo
    {
        return $this->belongsTo(DiningTable::class, 'dining_table_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<DiningOrderItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(DiningOrderItem::class);
    }

    /**
     * @return HasMany<Sale, $this>
     */
    public function sales(): HasMany
    {
        return $this->hasMany(Sale::class);
    }
}
