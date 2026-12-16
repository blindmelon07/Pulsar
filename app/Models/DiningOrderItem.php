<?php

namespace App\Models;

use App\Enums\DiningItemStatus;
use App\Enums\KitchenStation;
use App\Support\Money;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An ordered item. Unit, price and modifiers are copied when it is ordered, so later menu changes do not alter the bill.
 *
 * @property int $id
 * @property int $dining_order_id
 * @property int $product_id
 * @property int|null $product_unit_id
 * @property string $unit_name
 * @property string $conversion_factor
 * @property string $quantity
 * @property string $unit_price including modifiers
 * @property list<array{option_id: int, group: string, name: string, price: string}>|null $modifiers
 * @property string|null $notes
 * @property KitchenStation|null $station
 * @property DiningItemStatus $status
 * @property int|null $round which send to the kitchen it was part of
 * @property Carbon|null $sent_at
 * @property int $user_id
 * @property int|null $sale_id set once paid
 * @property int|null $cancelled_by
 * @property string|null $cancel_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'dining_order_id', 'product_id', 'product_unit_id', 'unit_name', 'conversion_factor', 'quantity', 'unit_price',
    'modifiers', 'notes', 'station', 'status', 'round', 'sent_at', 'user_id', 'sale_id', 'cancelled_by', 'cancel_reason',
])]
class DiningOrderItem extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'conversion_factor' => 'decimal:3',
            'quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'modifiers' => 'array',
            'station' => KitchenStation::class,
            'status' => DiningItemStatus::class,
            'round' => 'integer',
            'sent_at' => 'datetime',
        ];
    }

    public function totalCents(): int
    {
        return (int) round(Money::toCents($this->unit_price) * (float) $this->quantity);
    }

    public function isPayable(): bool
    {
        return $this->sale_id === null && $this->status !== DiningItemStatus::Cancelled;
    }

    /**
     * @return list<string>
     */
    public function modifierNames(): array
    {
        return array_column($this->modifiers ?? [], 'name');
    }

    /**
     * Still to be paid: not cancelled and not on a sale.
     *
     * @param  Builder<DiningOrderItem>  $query
     */
    #[Scope]
    protected function payable(Builder $query): void
    {
        $query->whereNull('sale_id')->where('status', '!=', DiningItemStatus::Cancelled);
    }

    /**
     * @return BelongsTo<DiningOrder, $this>
     */
    public function order(): BelongsTo
    {
        return $this->belongsTo(DiningOrder::class, 'dining_order_id');
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
