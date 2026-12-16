<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An ingredient that left stock for a sold line, kept so a void puts back exactly what was taken even if the recipe changed.
 *
 * @property int $id
 * @property int $sale_item_id
 * @property int $product_id
 * @property string $quantity total for the line, in the ingredient's base unit
 * @property string $unit_cost
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['sale_item_id', 'product_id', 'quantity', 'unit_cost'])]
class SaleItemIngredient extends Model
{
    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['quantity' => 'decimal:3', 'unit_cost' => 'decimal:2'];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
