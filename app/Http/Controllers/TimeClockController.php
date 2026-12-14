<?php

namespace App\Http\Controllers;

use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\User;
use App\Services\AttendanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Self-service clock in and out for the signed-in user's employee record, with an optional GPS reading.
 */
class TimeClockController extends Controller
{
    public function show(Request $request, AttendanceService $attendance): Response
    {
        $employee = $this->employee($request, required: false);
        $today = $employee ? $attendance->recordFor($employee, today()->toDateString()) : null;

        return Inertia::render('attendance/clock', [
            'employee' => $employee ? [
                'code' => $employee->code,
                'name' => $employee->fullName(),
                'shift' => substr($employee->shift_start, 0, 5).'–'.substr($employee->shift_end, 0, 5),
            ] : null,
            'today' => $today ? [
                'time_in' => $today->time_in?->toIso8601String(),
                'time_out' => $today->time_out?->toIso8601String(),
                'minutes_late' => $today->minutes_late,
                'minutes_worked' => $today->minutes_worked,
            ] : null,
            'recent' => $employee ? $employee->attendance()->latest('work_date')->limit(10)->get()->map(fn (AttendanceRecord $record): array => [
                'work_date' => $record->work_date->toDateString(),
                'time_in' => $record->time_in?->format('H:i'),
                'time_out' => $record->time_out?->format('H:i'),
                'minutes_late' => $record->minutes_late,
                'minutes_worked' => $record->minutes_worked,
            ]) : [],
        ]);
    }

    public function clockIn(Request $request, AttendanceService $attendance): RedirectResponse
    {
        [$latitude, $longitude] = $this->location($request);
        $record = $attendance->clockIn($this->employee($request), $latitude, $longitude);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Clocked in at '.$record->time_in?->format('g:i A').'.']);

        return back();
    }

    public function clockOut(Request $request, AttendanceService $attendance): RedirectResponse
    {
        [$latitude, $longitude] = $this->location($request);
        $record = $attendance->clockOut($this->employee($request), $latitude, $longitude);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Clocked out at '.$record->time_out?->format('g:i A').'.']);

        return back();
    }

    /**
     * @return array{0: string|null, 1: string|null}
     */
    private function location(Request $request): array
    {
        $validated = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180', 'required_with:latitude'],
        ]);

        return [
            isset($validated['latitude']) ? (string) $validated['latitude'] : null,
            isset($validated['longitude']) ? (string) $validated['longitude'] : null,
        ];
    }

    private function employee(Request $request, bool $required = true): ?Employee
    {
        /** @var User $user */
        $user = $request->user();
        $employee = Employee::query()->where('user_id', $user->id)->where('is_active', true)->first();

        abort_if($required && $employee === null, 403, 'Your login is not linked to an active employee record.');

        return $employee;
    }
}
