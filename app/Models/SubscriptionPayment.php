<?php

namespace App\Models;

use App\Enums\Plan;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A subscription payment (central database): a PayMongo checkout, pending until PayMongo reports it paid, or a
 * manual payment recorded by a super admin. Paying extends the tenant's paid_until by `months`.
 *
 * @property int $id
 * @property string $tenant_id
 * @property Plan $plan
 * @property int $months
 * @property int $amount centavos
 * @property string $status pending|paid
 * @property string $method paymongo|manual
 * @property string|null $checkout_session_id
 * @property string|null $reference
 * @property string|null $notes
 * @property CarbonImmutable|null $period_start
 * @property CarbonImmutable|null $period_end
 * @property CarbonImmutable|null $paid_at
 * @property int|null $recorded_by super admin id for manual payments
 * @property CarbonImmutable $created_at
 */
#[Fillable(['tenant_id', 'plan', 'months', 'amount', 'status', 'method', 'checkout_session_id', 'reference', 'notes', 'period_start', 'period_end', 'paid_at', 'recorded_by'])]
class SubscriptionPayment extends Model
{
    use CentralConnection;

    public const STATUS_PENDING = 'pending';

    public const STATUS_PAID = 'paid';

    public const METHOD_PAYMONGO = 'paymongo';

    public const METHOD_MANUAL = 'manual';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'plan' => Plan::class,
            'months' => 'integer',
            'amount' => 'integer',
            'period_start' => 'immutable_datetime',
            'period_end' => 'immutable_datetime',
            'paid_at' => 'immutable_datetime',
        ];
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    public function isPaid(): bool
    {
        return $this->status === self::STATUS_PAID;
    }
}
