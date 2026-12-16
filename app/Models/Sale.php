<?php

namespace App\Models;

use App\Enums\DiscountType;
use App\Enums\PaymentStatus;
use App\Enums\SaleStatus;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Carbon;

/**
 * A sales invoice. Money columns are maintained by App\Services\SaleService; do not edit them directly.
 *
 * total = subtotal - discount_total + delivery_fee + surcharge + service_charge
 * amount_due = total - withholding_tax
 * balance = amount_due - returned_total - amount_paid
 *
 * @property int $id
 * @property string $number
 * @property string|null $client_uuid set when the sale was rung up offline and synced later
 * @property int|null $customer_id
 * @property-read Customer|null $customer null for walk-in sales
 * @property int $warehouse_id
 * @property int|null $register_session_id
 * @property int|null $quotation_id
 * @property int $user_id
 * @property int|null $agent_id the field agent credited with the sale
 * @property Carbon $sold_at
 * @property SaleStatus $status
 * @property string|null $reference_number
 * @property string $subtotal
 * @property string $discount_total
 * @property DiscountType|null $order_discount_type
 * @property string $order_discount_value
 * @property int|null $discount_approved_by
 * @property string $delivery_fee
 * @property string $surcharge
 * @property string $service_charge
 * @property int|null $dining_order_id the restaurant order this sale paid for
 * @property string $total
 * @property string $withholding_tax
 * @property string $amount_due
 * @property string $returned_total
 * @property string $amount_paid
 * @property string $balance
 * @property PaymentStatus $payment_status
 * @property string|null $cash_tendered
 * @property string $change_given
 * @property Carbon|null $due_date
 * @property string|null $notes
 * @property Carbon|null $voided_at
 * @property string|null $void_reason
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'number', 'client_uuid', 'customer_id', 'warehouse_id', 'register_session_id', 'quotation_id', 'user_id', 'agent_id', 'sold_at', 'status',
    'reference_number', 'subtotal', 'discount_total', 'order_discount_type', 'order_discount_value', 'discount_approved_by',
    'delivery_fee', 'surcharge', 'total', 'withholding_tax', 'amount_due', 'returned_total', 'amount_paid', 'balance',
    'service_charge', 'dining_order_id', 'payment_status', 'cash_tendered', 'change_given', 'due_date', 'notes', 'voided_at', 'void_reason',
])]
class Sale extends Model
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
            'sold_at' => 'datetime',
            'status' => SaleStatus::class,
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'order_discount_type' => DiscountType::class,
            'order_discount_value' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'surcharge' => 'decimal:2',
            'service_charge' => 'decimal:2',
            'total' => 'decimal:2',
            'withholding_tax' => 'decimal:2',
            'amount_due' => 'decimal:2',
            'returned_total' => 'decimal:2',
            'amount_paid' => 'decimal:2',
            'balance' => 'decimal:2',
            'payment_status' => PaymentStatus::class,
            'cash_tendered' => 'decimal:2',
            'change_given' => 'decimal:2',
            'due_date' => 'date',
            'voided_at' => 'datetime',
        ];
    }

    public function isVoided(): bool
    {
        return $this->status === SaleStatus::Voided;
    }

    /**
     * Completed sales that still have money owing (accounts receivable).
     *
     * @param  Builder<Sale>  $query
     */
    #[Scope]
    protected function outstanding(Builder $query): void
    {
        $query->where('status', SaleStatus::Completed)->where('balance', '>', 0);
    }

    /**
     * @return BelongsTo<Customer, $this>
     */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class)->withTrashed();
    }

    /**
     * @return BelongsTo<Warehouse, $this>
     */
    public function warehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class);
    }

    /**
     * @return BelongsTo<RegisterSession, $this>
     */
    public function registerSession(): BelongsTo
    {
        return $this->belongsTo(RegisterSession::class);
    }

    /**
     * @return BelongsTo<Quotation, $this>
     */
    public function quotation(): BelongsTo
    {
        return $this->belongsTo(Quotation::class);
    }

    /**
     * @return BelongsTo<DiningOrder, $this>
     */
    public function diningOrder(): BelongsTo
    {
        return $this->belongsTo(DiningOrder::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function cashier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /**
     * @return BelongsTo<Agent, $this>
     */
    public function agent(): BelongsTo
    {
        return $this->belongsTo(Agent::class);
    }

    /**
     * @return HasMany<Delivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(Delivery::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function discountApprover(): BelongsTo
    {
        return $this->belongsTo(User::class, 'discount_approved_by');
    }

    /**
     * @return HasMany<SaleItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(SaleItem::class);
    }

    /**
     * Payments received and refunds paid out (negative amounts).
     *
     * @return MorphMany<Payment, $this>
     */
    public function payments(): MorphMany
    {
        return $this->morphMany(Payment::class, 'payable');
    }

    /**
     * @return HasMany<SaleReturn, $this>
     */
    public function returns(): HasMany
    {
        return $this->hasMany(SaleReturn::class);
    }

    /**
     * @return HasMany<VoidRequest, $this>
     */
    public function voidRequests(): HasMany
    {
        return $this->hasMany(VoidRequest::class);
    }

    /**
     * @return HasMany<DateChangeRequest, $this>
     */
    public function dateChangeRequests(): HasMany
    {
        return $this->hasMany(DateChangeRequest::class);
    }

    /**
     * The return whose value paid for this sale, when it was rung up as an exchange.
     *
     * @return HasOne<SaleReturn, $this>
     */
    public function exchangeReturn(): HasOne
    {
        return $this->hasOne(SaleReturn::class, 'exchange_sale_id');
    }
}
