<?php

namespace App\Http\Controllers;

use App\Enums\LeaveStatus;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\User;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The daily attendance sheet: every employee on the payroll that day, with their times, leave or rest day.
 */
class AttendanceController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate(['date' => ['nullable', 'date']]);
        $date = CarbonImmutable::parse($validated['date'] ?? today());
        $day = $date->toDateString();

        $employees = Employee::query()->where('is_active', true)->employedBetween($day, $day)->orderBy('last_name')->orderBy('first_name')->get();
        $records = AttendanceRecord::query()->whereIn('employee_id', $employees->pluck('id'))->whereDate('work_date', $day)->get()->keyBy('employee_id');
        $leaves = LeaveRequest::query()->whereIn('employee_id', $employees->pluck('id'))->where('status', LeaveStatus::Approved)
            ->whereDate('starts_on', '<=', $day)->whereDate('ends_on', '>=', $day)->get()->keyBy('employee_id');
        $holiday = Holiday::query()->whereDate('date', $day)->first();

        return Inertia::render('attendance/index', [
            'date' => $day,
            'holiday' => $holiday ? ['name' => $holiday->name, 'type' => $holiday->type->label()] : null,
            'rows' => $employees->map(function (Employee $employee) use ($records, $leaves, $date): array {
                $record = $records->get($employee->id);
                $leave = $leaves->get($employee->id);

                return [
                    'employee_id' => $employee->id,
                    'code' => $employee->code,
                    'name' => $employee->fullName(),
                    'shift' => substr($employee->shift_start, 0, 5).'–'.substr($employee->shift_end, 0, 5),
                    'is_rest_day' => $employee->isRestDay($date),
                    'leave' => $leave?->type->label(),
                    'record' => $record ? [
                        'id' => $record->id,
                        'time_in' => $record->time_in?->format('H:i'),
                        'time_out' => $record->time_out?->format('H:i'),
                        'minutes_worked' => $record->minutes_worked,
                        'minutes_late' => $record->minutes_late,
                        'minutes_undertime' => $record->minutes_undertime,
                        'overtime_minutes' => $record->overtime_minutes,
                        'source' => $record->source->label(),
                        'has_location' => $record->latitude_in !== null,
                        'latitude_in' => $record->latitude_in,
                        'longitude_in' => $record->longitude_in,
                        'notes' => $record->notes,
                    ] : null,
                ];
            }),
        ]);
    }

    public function store(Request $request, AttendanceService $attendance): RedirectResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'work_date' => ['required', 'date', 'before_or_equal:today'],
            'time_in' => ['nullable', 'date_format:H:i'],
            'time_out' => ['nullable', 'date_format:H:i'],
            'overtime_minutes' => ['nullable', 'integer', 'min:0', 'max:1440'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $attendance->saveManual(Employee::query()->findOrFail($validated['employee_id']), [
            'work_date' => $validated['work_date'],
            'time_in' => $validated['time_in'] ?? null,
            'time_out' => $validated['time_out'] ?? null,
            'overtime_minutes' => (int) ($validated['overtime_minutes'] ?? 0),
            'notes' => $validated['notes'] ?? null,
        ], $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Attendance saved.']);

        return back();
    }

    public function destroy(AttendanceRecord $record): RedirectResponse
    {
        $record->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Attendance entry removed.']);

        return back();
    }
}
