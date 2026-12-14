<?php

namespace App\Models;

use App\Enums\DeliveryStatus;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * A delivery receipt (DR) for a sale. Proof of delivery: receiver name, signature image, photo, GPS point and time.
 *
 * @property int $id
 * @property string $number
 * @property int $sale_id
 * @property int $customer_id
 * @property int|null $trip_id
 * @property DeliveryStatus $status
 * @property string|null $received_by
 * @property string|null $signature_path
 * @property string|null $photo_path
 * @property string|null $latitude
 * @property string|null $longitude
 * @property Carbon|null $delivered_at
 * @property string|null $failure_reason
 * @property int|null $sale_return_id
 * @property Carbon|null $returned_at
 * @property string|null $notes
 * @property int $user_id
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'number', 'sale_id', 'customer_id', 'trip_id', 'status', 'received_by', 'signature_path', 'photo_path', 'latitude', 'longitude',
    'delivered_at', 'failure_reason', 'sale_return_id', 'returned_at', 'notes', 'user_id',
])]
class Delivery extends Model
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
            'status' => DeliveryStatus::class,
            'latitude' => 'decimal:7',
            'longitude' => 'decimal:7',
            'delivered_at' => 'datetime',
            'returned_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Sale, $this>
     */
    public function sale(): BelongsTo
    {
        return $this->belongsTo(Sale::class);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Trip, $this>
     */
    public function trip(): BelongsTo
    {
        return $this->belongsTo(Trip::class);
    }

    /**
     * @return BelongsTo<SaleReturn, $this>
     */
    public function saleReturn(): BelongsTo
    {
        return $this->belongsTo(SaleReturn::class);
    }

    /**
     * @return HasMany<DeliveryItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(DeliveryItem::class);
    }
}
