<?php

namespace App\Models;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\Concerns\Auditable;
use Database\Factories\LeaveRequestFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A leave filed for an employee. days counts only the scheduled workdays in the range.
 *
 * @property int $id
 * @property int $employee_id
 * @property LeaveType $type
 * @property Carbon $starts_on
 * @property Carbon $ends_on
 * @property string $days
 * @property string|null $reason
 * @property LeaveStatus $status
 * @property int $user_id filed by
 * @property int|null $reviewed_by
 * @property Carbon|null $reviewed_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['employee_id', 'type', 'starts_on', 'ends_on', 'days', 'reason', 'status', 'user_id', 'reviewed_by', 'reviewed_at'])]
class LeaveRequest extends Model
{
    use Auditable;

    /** @use HasFactory<LeaveRequestFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LeaveType::class,
            'starts_on' => 'date',
            'ends_on' => 'date',
            'days' => 'decimal:2',
            'status' => LeaveStatus::class,
            'reviewed_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<Employee, $this>
     */
    public function employee(): BelongsTo
    {
        return $this->belongsTo(Employee::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
