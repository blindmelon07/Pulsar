<?php

namespace App\Models;

use App\Enums\AttendanceSource;
use App\Models\Concerns\Auditable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One employee's attendance for one day. Late, undertime and worked minutes are derived from the times and the
 * employee's shift by AttendanceService; overtime_minutes is the approved overtime only.
 *
 * @property int $id
 * @property int $employee_id
 * @property Carbon $work_date
 * @property Carbon|null $time_in
 * @property Carbon|null $time_out
 * @property int $minutes_worked
 * @property int $minutes_late
 * @property int $minutes_undertime
 * @property int $overtime_minutes
 * @property AttendanceSource $source
 * @property string|null $latitude_in
 * @property string|null $longitude_in
 * @property string|null $latitude_out
 * @property string|null $longitude_out
 * @property string|null $notes
 * @property int|null $user_id last edited by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'employee_id', 'work_date', 'time_in', 'time_out', 'minutes_worked', 'minutes_late', 'minutes_undertime', 'overtime_minutes',
    'source', 'latitude_in', 'longitude_in', 'latitude_out', 'longitude_out', 'notes', 'user_id',
])]
class AttendanceRecord extends Model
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
            'work_date' => 'date',
            'time_in' => 'datetime',
            'time_out' => 'datetime',
            'minutes_worked' => 'integer',
            'minutes_late' => 'integer',
            'minutes_undertime' => 'integer',
            'overtime_minutes' => 'integer',
            'source' => AttendanceSource::class,
            'latitude_in' => 'decimal:7',
            'longitude_in' => 'decimal:7',
            'latitude_out' => 'decimal:7',
            'longitude_out' => 'decimal:7',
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
}
