<?php

namespace App\Services;

use App\Enums\LeaveStatus;
use App\Enums\LeaveType;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Carbon\CarbonPeriod;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Leave filing and approval. A leave covers only the employee's scheduled workdays in its range (rest days and
 * holidays are skipped). Paid leave draws from the yearly credits of the year it starts in.
 *
 * @phpstan-type LeaveData array{employee_id: int, type: string, starts_on: string, ends_on: string, reason: string|null}
 * @phpstan-type Balance array{credits: string, used: string, remaining: string}
 */
class LeaveService
{
    /**
     * @param  LeaveData  $data
     */
    public function file(array $data, User $user): LeaveRequest
    {
        $employee = Employee::query()->findOrFail($data['employee_id']);
        $days = $this->workdays($employee, $data['starts_on'], $data['ends_on']);

        if ($days === 0) {
            throw ValidationException::withMessages(['ends_on' => 'These dates fall only on rest days or holidays, so there is nothing to file.']);
        }

        $overlap = LeaveRequest::query()
            ->where('employee_id', $employee->id)
            ->whereIn('status', [LeaveStatus::Pending, LeaveStatus::Approved])
            ->whereDate('starts_on', '<=', $data['ends_on'])
            ->whereDate('ends_on', '>=', $data['starts_on'])
            ->exists();

        if ($overlap) {
            throw ValidationException::withMessages(['starts_on' => 'This employee already has a pending or approved leave on some of these dates.']);
        }

        return LeaveRequest::query()->create([
            ...$data,
            'days' => $days,
            'status' => LeaveStatus::Pending,
            'user_id' => $user->id,
        ]);
    }

    public function approve(LeaveRequest $leave, User $user): void
    {
        $this->ensureStatus($leave, [LeaveStatus::Pending]);

        if ($leave->type !== LeaveType::Unpaid) {
            $balance = $this->balances($leave->employee, $leave->starts_on->year)[$leave->type->value];

            if ((float) $leave->days > (float) $balance['remaining']) {
                throw ValidationException::withMessages(['leave' => "Only {$balance['remaining']} day(s) of {$leave->type->label()} left this year. File the rest as leave without pay."]);
            }
        }

        $leave->update(['status' => LeaveStatus::Approved, 'reviewed_by' => $user->id, 'reviewed_at' => now()]);
    }

    public function reject(LeaveRequest $leave, User $user): void
    {
        $this->ensureStatus($leave, [LeaveStatus::Pending]);
        $leave->update(['status' => LeaveStatus::Rejected, 'reviewed_by' => $user->id, 'reviewed_at' => now()]);
    }

    public function cancel(LeaveRequest $leave, User $user): void
    {
        $this->ensureStatus($leave, [LeaveStatus::Pending, LeaveStatus::Approved]);
        $leave->update(['status' => LeaveStatus::Cancelled, 'reviewed_by' => $user->id, 'reviewed_at' => now()]);
    }

    /**
     * Scheduled workdays between two dates, inclusive.
     */
    public function workdays(Employee $employee, string $start, string $end): int
    {
        $holidays = Holiday::query()->whereDate('date', '>=', $start)->whereDate('date', '<=', $end)->pluck('date')
            ->map(fn ($date): string => CarbonImmutable::parse($date)->toDateString())->all();

        return collect(CarbonPeriod::create($start, $end))
            ->filter(fn ($date): bool => $employee->isEmployedOn($date) && ! $employee->isRestDay($date) && ! in_array($date->toDateString(), $holidays, true))
            ->count();
    }

    /**
     * Paid leave credits, approved days used and days remaining for the year.
     *
     * @return array{vacation: Balance, sick: Balance}
     */
    public function balances(Employee $employee, int $year): array
    {
        return $this->balancesFor(collect([$employee]), $year)[$employee->id];
    }

    /**
     * @param  Collection<int, Employee>  $employees
     * @return array<int, array{vacation: Balance, sick: Balance}>
     */
    public function balancesFor(Collection $employees, int $year): array
    {
        $used = LeaveRequest::query()
            ->whereIn('employee_id', $employees->pluck('id'))
            ->where('status', LeaveStatus::Approved)
            ->whereIn('type', [LeaveType::Vacation, LeaveType::Sick])
            ->whereYear('starts_on', $year)
            ->selectRaw('employee_id, type, SUM(days) as days')
            ->groupBy('employee_id', 'type')
            ->toBase()
            ->get()
            ->groupBy('employee_id');

        $balances = [];

        foreach ($employees as $employee) {
            $rows = $used->get($employee->id, collect())->pluck('days', 'type');
            $balances[$employee->id] = [
                'vacation' => $this->balance($employee->vacation_leave_days, $rows->get(LeaveType::Vacation->value)),
                'sick' => $this->balance($employee->sick_leave_days, $rows->get(LeaveType::Sick->value)),
            ];
        }

        return $balances;
    }

    /**
     * @return Balance
     */
    private function balance(string $credits, mixed $used): array
    {
        $creditsCents = Money::toCents($credits);
        $usedCents = Money::toCents((string) ($used ?? 0));

        return [
            'credits' => Money::fromCents($creditsCents),
            'used' => Money::fromCents($usedCents),
            'remaining' => Money::fromCents(max(0, $creditsCents - $usedCents)),
        ];
    }

    /**
     * @param  list<LeaveStatus>  $allowed
     */
    private function ensureStatus(LeaveRequest $leave, array $allowed): void
    {
        if (! in_array($leave->status, $allowed, true)) {
            throw ValidationException::withMessages(['leave' => "This leave is already {$leave->status->label()}."]);
        }
    }
}
