<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * An ordered line. Quantity and unit cost are in the ordered unit (e.g. per case of 24).
 *
 * @property int $id
 * @property int $purchase_order_id
 * @property int $product_id
 * @property int|null $product_unit_id
 * @property string $unit_name
 * @property string $conversion_factor
 * @property string $quantity
 * @property string $received_quantity
 * @property string $unit_cost
 * @property string $line_total
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['purchase_order_id', 'product_id', 'product_unit_id', 'unit_name', 'conversion_factor', 'quantity', 'received_quantity', 'unit_cost', 'line_total'])]
class PurchaseOrderItem extends Model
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
            'received_quantity' => 'decimal:3',
            'unit_cost' => 'decimal:2',
            'line_total' => 'decimal:2',
        ];
    }

    /**
     * Quantity still expected, in the ordered unit.
     */
    public function remainingQuantity(): float
    {
        return max(0, round((float) $this->quantity - (float) $this->received_quantity, 3));
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<Product, $this>
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class)->withTrashed();
    }
}
