<?php

use App\Enums\HolidayType;
use App\Enums\LeaveStatus;
use App\Enums\Role;
use App\Models\AttendanceRecord;
use App\Models\Employee;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Services\AttendanceService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->manager = userWithRole(Role::Manager);
});

it('clocks an employee in and out with GPS and works out late and undertime minutes', function () {
    $cashier = userWithRole(Role::Cashier);
    $employee = Employee::factory()->create(['user_id' => $cashier->id]);

    $this->travelTo(CarbonImmutable::parse('2026-12-14 08:17:40'));
    $this->actingAs($cashier)->post(route('time-clock.in'), ['latitude' => '14.5995', 'longitude' => '120.9842'])->assertSessionHasNoErrors();
    $this->actingAs($cashier)->post(route('time-clock.in'))->assertSessionHasErrors(['clock' => 'You already clocked in today at 8:17 AM.']);

    $this->travelTo(CarbonImmutable::parse('2026-12-14 16:30:00'));
    $this->actingAs($cashier)->post(route('time-clock.out'))->assertSessionHasNoErrors();

    $record = AttendanceRecord::query()->sole();
    expect($record->employee_id)->toBe($employee->id)
        ->and($record->latitude_in)->toBe('14.5995000')
        ->and($record->minutes_late)->toBe(17)
        ->and($record->minutes_undertime)->toBe(30)
        ->and($record->minutes_worked)->toBe(433);
});

it('stops a user without an employee record from clocking in', function () {
    $this->actingAs(userWithRole(Role::Cashier))->post(route('time-clock.in'))->assertForbidden();
});

it('lets HR correct attendance and recomputes the minutes', function () {
    $employee = Employee::factory()->create();
    $entry = ['employee_id' => $employee->id, 'work_date' => '2026-12-01', 'time_in' => '08:45', 'time_out' => '17:00', 'overtime_minutes' => 0];

    $this->actingAs($this->manager)->post(route('attendance.store'), $entry)->assertSessionHasNoErrors();
    expect(AttendanceRecord::query()->sole()->minutes_late)->toBe(45);

    $this->actingAs($this->manager)->post(route('attendance.store'), [...$entry, 'time_in' => '08:00', 'time_out' => '19:00', 'overtime_minutes' => 120])->assertSessionHasNoErrors();
    expect(AttendanceRecord::query()->sole()->only(['minutes_late', 'overtime_minutes', 'minutes_worked']))->toBe(['minutes_late' => 0, 'overtime_minutes' => 120, 'minutes_worked' => 600]);

    $this->actingAs($this->manager)->post(route('attendance.store'), [...$entry, 'time_out' => '08:00'])->assertSessionHasErrors(['time_out' => 'Time out must be after time in.']);
});

it('counts only scheduled workdays on a leave and enforces the yearly credits', function () {
    $employee = Employee::factory()->create(['vacation_leave_days' => 3]);
    Holiday::factory()->create(['date' => '2026-12-08', 'type' => HolidayType::Regular]);

    // Mon Dec 7 to Sun Dec 13: six workdays less the holiday, Sunday is the rest day.
    $this->actingAs($this->manager)->post(route('leaves.store'), [
        'employee_id' => $employee->id, 'type' => 'vacation', 'starts_on' => '2026-12-07', 'ends_on' => '2026-12-13',
    ])->assertSessionHasNoErrors();

    $leave = LeaveRequest::query()->sole();
    expect($leave->days)->toBe('5.00');

    $this->actingAs($this->manager)->post(route('leaves.approve', $leave))
        ->assertSessionHasErrors(['leave' => 'Only 3.00 day(s) of Vacation leave left this year. File the rest as leave without pay.']);

    $this->actingAs($this->manager)->post(route('leaves.reject', $leave))->assertSessionHasNoErrors();
    expect($leave->fresh()->status)->toBe(LeaveStatus::Rejected);

    $this->actingAs($this->manager)->post(route('leaves.store'), [
        'employee_id' => $employee->id, 'type' => 'unpaid', 'starts_on' => '2026-12-07', 'ends_on' => '2026-12-13',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->manager)->post(route('leaves.approve', LeaveRequest::query()->latest('id')->first()))->assertSessionHasNoErrors();

    $this->actingAs($this->manager)->post(route('leaves.store'), [
        'employee_id' => $employee->id, 'type' => 'sick', 'starts_on' => '2026-12-09', 'ends_on' => '2026-12-09',
    ])->assertSessionHasErrors(['starts_on' => 'This employee already has a pending or approved leave on some of these dates.']);
});

it('keeps attendance-derived minutes consistent with the shift', function () {
    $employee = Employee::factory()->create(['shift_start' => '09:00:00', 'shift_end' => '18:00:00']);

    expect(app(AttendanceService::class)->minutes($employee, '2026-12-01', CarbonImmutable::parse('2026-12-01 09:00'), CarbonImmutable::parse('2026-12-01 13:00')))
        ->toBe(['minutes_worked' => 240, 'minutes_late' => 0, 'minutes_undertime' => 300]);
});
