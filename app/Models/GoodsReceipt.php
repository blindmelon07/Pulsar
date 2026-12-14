<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * One delivery received against a purchase order, usually matching one supplier invoice (SI).
 *
 * @property int $id
 * @property string $number
 * @property int $purchase_order_id
 * @property int $warehouse_id
 * @property int $user_id
 * @property Carbon $received_date
 * @property string|null $supplier_invoice_number
 * @property Carbon|null $supplier_invoice_date
 * @property string $shipping_fee the PO shipping fee, charged on the first receipt only
 * @property string $total goods received plus shipping_fee
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['number', 'purchase_order_id', 'warehouse_id', 'user_id', 'received_date', 'supplier_invoice_number', 'supplier_invoice_date', 'shipping_fee', 'total', 'notes'])]
class GoodsReceipt extends Model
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
            'received_date' => 'date',
            'supplier_invoice_date' => 'date',
            'shipping_fee' => 'decimal:2',
            'total' => 'decimal:2',
        ];
    }

    /**
     * @return BelongsTo<PurchaseOrder, $this>
     */
    public function purchaseOrder(): BelongsTo
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return HasMany<GoodsReceiptItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }
}
