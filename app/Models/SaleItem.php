<?php

namespace App\Models;

use App\Enums\DiscountType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A sold line. Quantity is in the selling unit; base_quantity = quantity × conversion_factor is what left stock.
 *
 * @property int $id
 * @property int $sale_id
 * @property int $product_id
 * @property int|null $product_unit_id
 * @property string $unit_name
 * @property string $conversion_factor
 * @property string $quantity
 * @property string $base_quantity
 * @property string $unit_price
 * @property string $unit_cost
 * @property DiscountType|null $discount_type
 * @property string $discount_value
 * @property string $discount_amount
 * @property string $line_total
 * @property string $returned_quantity
 * @property list<array{option_id: int, group: string, name: string, price: string}>|null $modifiers already included in unit_price
 * @property string|null $notes
 * @property bool $deducts_stock false when made from a recipe (see ingredients) or not stock-tracked
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'sale_id', 'product_id', 'product_unit_id', 'unit_name', 'conversion_factor', 'quantity', 'base_quantity',
    'unit_price', 'unit_cost', 'discount_type', 'discount_value', 'discount_amount', 'line_total', 'returned_quantity',
    'modifiers', 'notes', 'deducts_stock',
])]
class SaleItem extends Model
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
            'base_quantity' => 'decimal:3',
            'unit_price' => 'decimal:2',
            'unit_cost' => 'decimal:2',
            'discount_type' => DiscountType::class,
            'discount_value' => 'decimal:2',
            'discount_amount' => 'decimal:2',
            'line_total' => 'decimal:2',
            'returned_quantity' => 'decimal:3',
            'modifiers' => 'array',
            'deducts_stock' => 'boolean',
        ];
    }

    /**
     * Quantity still returnable, in the selling unit.
     */
    public function returnableQuantity(): float
    {
        return round((float) $this->quantity - (float) $this->returned_quantity, 3);
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return HasMany<SaleItemIngredient, $this>
     */
    public function ingredients(): HasMany
    {
        return $this->hasMany(SaleItemIngredient::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
