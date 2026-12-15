<?php

namespace App\Models;

use App\Enums\VoidRequestStatus;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A request to move a sale to another date (e.g. a sale rung up the morning after), decided by a user with
 * sales.date.approve. Shares the pending/approved/rejected statuses of void requests.
 *
 * @property int $id
 * @property int $sale_id
 * @property int $requested_by
 * @property Carbon $current_sold_at
 * @property Carbon $requested_date
 * @property string $reason
 * @property VoidRequestStatus $status
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property string|null $review_notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['sale_id', 'requested_by', 'current_sold_at', 'requested_date', 'reason', 'status', 'reviewed_by', 'reviewed_at', 'review_notes'])]
class DateChangeRequest extends Model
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
            'status' => VoidRequestStatus::class,
            'current_sold_at' => 'datetime',
            'requested_date' => 'date',
            'reviewed_at' => 'datetime',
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
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function auditLabel(): string
    {
        return "Date change for sale #{$this->sale_id}";
    }
}
