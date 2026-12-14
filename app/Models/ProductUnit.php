<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Database\Factories\ProductUnitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An alternate selling unit, e.g. "Box" = 24 base units at its own price.
 *
 * @property int $id
 * @property int $product_id
 * @property int $unit_id
 * @property string $conversion_factor
 * @property string $price
 * @property string|null $barcode
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['product_id', 'unit_id', 'conversion_factor', 'price', 'barcode'])]
class ProductUnit extends Model
{
    use Auditable;

    /** @use HasFactory<ProductUnitFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'conversion_factor' => 'decimal:3',
            'price' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * @return BelongsTo<Unit, $this>
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class);
    }
}
