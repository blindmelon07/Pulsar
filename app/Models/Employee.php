<?php

namespace App\Models;

use App\Enums\EmploymentType;
use App\Enums\PayBasis;
use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Database\Factories\EmployeeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * A person on the payroll. May be linked to a user login (for the time clock) and, through that user, to an agent profile.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string $code
 * @property string $first_name
 * @property string $last_name
 * @property string|null $position
 * @property string|null $department
 * @property EmploymentType $employment_type
 * @property Carbon $hired_on
 * @property Carbon|null $separated_on
 * @property PayBasis $pay_basis
 * @property string $rate daily rate or monthly salary, per pay_basis
 * @property string $shift_start HH:MM:SS
 * @property string $shift_end HH:MM:SS
 * @property list<int> $rest_days ISO weekday numbers, 1 = Monday … 7 = Sunday
 * @property string $vacation_leave_days yearly credits
 * @property string $sick_leave_days yearly credits
 * @property bool $has_government_deductions
 * @property string|null $tin
 * @property string|null $sss_number
 * @property string|null $philhealth_number
 * @property string|null $pagibig_number
 * @property string|null $phone
 * @property string|null $address
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable([
    'user_id', 'code', 'first_name', 'last_name', 'position', 'department', 'employment_type', 'hired_on', 'separated_on',
    'pay_basis', 'rate', 'shift_start', 'shift_end', 'rest_days', 'vacation_leave_days', 'sick_leave_days',
    'has_government_deductions', 'tin', 'sss_number', 'philhealth_number', 'pagibig_number', 'phone', 'address', 'is_active',
])]
class Employee extends Model
{
    use Auditable;

    /** @use HasFactory<EmployeeFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'employment_type' => EmploymentType::class,
            'hired_on' => 'date',
            'separated_on' => 'date',
            'pay_basis' => PayBasis::class,
            'rate' => 'decimal:2',
            'rest_days' => 'array',
            'vacation_leave_days' => 'decimal:2',
            'sick_leave_days' => 'decimal:2',
            'has_government_deductions' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    public function fullName(): string
    {
        return "{$this->first_name} {$this->last_name}";
    }

    public function isRestDay(CarbonInterface $date): bool
    {
        return in_array($date->isoWeekday(), array_map('intval', $this->rest_days ?? []), true);
    }

    public function isEmployedOn(CarbonInterface $date): bool
    {
        return $date->gte(CarbonImmutable::parse($this->hired_on)->startOfDay())
            && ($this->separated_on === null || $date->lte(CarbonImmutable::parse($this->separated_on)->startOfDay()));
    }

    /**
     * Employees on the payroll at any time between the two dates.
     *
     * @param  Builder<Employee>  $query
     */
    public function scopeEmployedBetween(Builder $query, string $start, string $end): void
    {
        $query->whereDate('hired_on', '<=', $end)
            ->where(fn (Builder $query) => $query->whereNull('separated_on')->orWhereDate('separated_on', '>=', $start));
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * The agent profile of the same user, for commissions.
     *
     * @return HasOne<Agent, $this>
     */
    public function agent(): HasOne
    {
        return $this->hasOne(Agent::class, 'user_id', 'user_id');
    }

    /**
     * @return HasMany<AttendanceRecord, $this>
     */
    public function attendance(): HasMany
    {
        return $this->hasMany(AttendanceRecord::class);
    }

    /**
     * @return HasMany<LeaveRequest, $this>
     */
    public function leaveRequests(): HasMany
    {
        return $this->hasMany(LeaveRequest::class);
    }

    /**
     * @return HasMany<EmployeeLoan, $this>
     */
    public function loans(): HasMany
    {
        return $this->hasMany(EmployeeLoan::class);
    }

    /**
     * @return HasMany<Payslip, $this>
     */
    public function payslips(): HasMany
    {
        return $this->hasMany(Payslip::class);
    }
}
