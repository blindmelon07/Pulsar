<?php

namespace App\Services;

use App\Enums\AttendanceSource;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Validation\ValidationException;

/**
 * Time clock and manual attendance entries. Late, undertime and worked minutes are always derived from the
 * times and the employee's shift, so they stay right when HR corrects a time.
 *
 * Late: minutes after shift start, counted in full once past the grace period.
 * Undertime: minutes before shift end at time out.
 * Worked: time out − time in, less the break when the span is 5 hours or more.
 *
 * @phpstan-type ManualEntry array{work_date: string, time_in: string|null, time_out: string|null, overtime_minutes: int, notes: string|null}
 */
class AttendanceService
{
    public function clockIn(Employee $employee, ?string $latitude, ?string $longitude, ?CarbonImmutable $at = null): AttendanceRecord
    {
        $at ??= CarbonImmutable::now();
        $record = $this->recordFor($employee, $at->toDateString());

        if ($record?->time_in !== null) {
            throw ValidationException::withMessages(['clock' => 'You already clocked in today at '.$record->time_in->format('g:i A').'.']);
        }

        $record ??= new AttendanceRecord(['employee_id' => $employee->id, 'work_date' => $at->toDateString()]);
        $record->fill([
            'time_in' => $at->startOfMinute(),
            'source' => AttendanceSource::Clock,
            'latitude_in' => $latitude,
            'longitude_in' => $longitude,
            'user_id' => $employee->user_id,
        ]);

        return $this->saveComputed($record, $employee);
    }

    public function clockOut(Employee $employee, ?string $latitude, ?string $longitude, ?CarbonImmutable $at = null): AttendanceRecord
    {
        $at ??= CarbonImmutable::now();
        $record = $this->recordFor($employee, $at->toDateString());

        if ($record?->time_in === null) {
            throw ValidationException::withMessages(['clock' => 'You have not clocked in today.']);
        }

        if ($record->time_out !== null) {
            throw ValidationException::withMessages(['clock' => 'You already clocked out today at '.$record->time_out->format('g:i A').'.']);
        }

        $record->fill([
            'time_out' => $at->startOfMinute(),
            'latitude_out' => $latitude,
            'longitude_out' => $longitude,
        ]);

        return $this->saveComputed($record, $employee);
    }

    /**
     * Create or correct an employee's attendance for a day. Times are HH:MM on the work date.
     *
     * @param  ManualEntry  $entry
     */
    public function saveManual(Employee $employee, array $entry, User $user): AttendanceRecord
    {
        $date = CarbonImmutable::parse($entry['work_date']);
        $timeIn = $entry['time_in'] !== null ? $date->setTimeFromTimeString($entry['time_in']) : null;
        $timeOut = $entry['time_out'] !== null ? $date->setTimeFromTimeString($entry['time_out']) : null;

        if ($timeOut !== null && $timeIn === null) {
            throw ValidationException::withMessages(['time_in' => 'Enter the time in as well.']);
        }

        if ($timeIn !== null && $timeOut !== null && $timeOut->lte($timeIn)) {
            throw ValidationException::withMessages(['time_out' => 'Time out must be after time in.']);
        }

        $record = $this->recordFor($employee, $date->toDateString())
            ?? new AttendanceRecord(['employee_id' => $employee->id, 'work_date' => $date->toDateString()]);

        $record->fill([
            'time_in' => $timeIn,
            'time_out' => $timeOut,
            'overtime_minutes' => $entry['overtime_minutes'],
            'notes' => $entry['notes'],
            'source' => AttendanceSource::Manual,
            'user_id' => $user->id,
        ]);

        return $this->saveComputed($record, $employee);
    }

    public function recordFor(Employee $employee, string $date): ?AttendanceRecord
    {
        return AttendanceRecord::query()->where('employee_id', $employee->id)->whereDate('work_date', $date)->first();
    }

    private function saveComputed(AttendanceRecord $record, Employee $employee): AttendanceRecord
    {
        $record->fill($this->minutes($employee, $record->work_date->toDateString(), $record->time_in, $record->time_out));
        $record->save();

        return $record;
    }

    /**
     * @return array{minutes_worked: int, minutes_late: int, minutes_undertime: int}
     */
    public function minutes(Employee $employee, string $date, ?DateTimeInterface $timeIn, ?DateTimeInterface $timeOut): array
    {
        if ($timeIn === null) {
            return ['minutes_worked' => 0, 'minutes_late' => 0, 'minutes_undertime' => 0];
        }

        $day = CarbonImmutable::parse($date);
        $in = CarbonImmutable::instance($timeIn);
        $shiftStart = $day->setTimeFromTimeString($employee->shift_start);
        $shiftEnd = $day->setTimeFromTimeString($employee->shift_end);

        $late = $in->gt($shiftStart) ? (int) $shiftStart->diffInMinutes($in) : 0;
        $late = $late > (int) config('pulsar.payroll.grace_minutes') ? $late : 0;

        if ($timeOut === null) {
            return ['minutes_worked' => 0, 'minutes_late' => $late, 'minutes_undertime' => 0];
        }

        $out = CarbonImmutable::instance($timeOut);
        $span = (int) $in->diffInMinutes($out);
        $worked = $span >= 300 ? max(0, $span - (int) config('pulsar.payroll.break_minutes')) : $span;

        return [
            'minutes_worked' => $worked,
            'minutes_late' => $late,
            'minutes_undertime' => $out->lt($shiftEnd) ? (int) $out->diffInMinutes($shiftEnd) : 0,
        ];
    }
}
