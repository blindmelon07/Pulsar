<?php

use App\Enums\Role;
use App\Models\Employee;
use App\Models\PayrollRun;
use App\Services\PayrollService;

beforeEach(function () {
    $this->manager = userWithRole(Role::Manager);
});

it('renders every HR and payroll page for a manager', function (string $routeName, string $component) {
    $this->actingAs($this->manager)->get(route($routeName))->assertOk()->assertInertia(fn ($page) => $page->component($component));
})->with([
    ['employees.index', 'employees/index'],
    ['employees.create', 'employees/form'],
    ['attendance.index', 'attendance/index'],
    ['leaves.index', 'leaves/index'],
    ['holidays.index', 'holidays/index'],
    ['payroll-runs.index', 'payroll/index'],
    ['time-clock.show', 'attendance/clock'],
]);

it('renders a payroll run, its printable payslips and the employee edit form', function () {
    $employee = Employee::factory()->create();
    $run = app(PayrollService::class)->create([
        'frequency' => 'semi_monthly', 'period_start' => '2026-12-01', 'period_end' => '2026-12-15', 'pay_date' => '2026-12-15', 'notes' => null,
    ], $this->manager);

    $this->actingAs($this->manager)->get(route('payroll-runs.show', $run))
        ->assertInertia(fn ($page) => $page->component('payroll/show')->has('payslips', 1)->where('run.number', 'PR-000001'));
    $this->actingAs($this->manager)->get(route('payroll-runs.print', $run))
        ->assertInertia(fn ($page) => $page->component('print/payslips')->has('payslips', 1));
    $this->actingAs($this->manager)->get(route('employees.edit', $employee))
        ->assertInertia(fn ($page) => $page->component('employees/form')->where('employee.shift_start', '08:00'));
});

it('creates an employee with an automatic code', function () {
    $this->actingAs($this->manager)->post(route('employees.store'), [
        'first_name' => 'Ana', 'last_name' => 'Reyes', 'employment_type' => 'regular', 'hired_on' => '2026-01-05',
        'pay_basis' => 'monthly', 'rate' => '22000', 'shift_start' => '08:00', 'shift_end' => '17:00', 'rest_days' => [6, 7],
        'vacation_leave_days' => 5, 'sick_leave_days' => 5, 'has_government_deductions' => true, 'is_active' => true,
    ])->assertRedirect(route('employees.index'));

    $employee = Employee::query()->sole();
    expect($employee->code)->toBe('EMP-00001')
        ->and($employee->rest_days)->toBe([6, 7])
        ->and($employee->shift_start)->toBe('08:00:00');
});

it('keeps HR and payroll away from cashiers but gives them the time clock', function () {
    $cashier = userWithRole(Role::Cashier);

    $this->actingAs($cashier)->get(route('employees.index'))->assertForbidden();
    $this->actingAs($cashier)->get(route('payroll-runs.index'))->assertForbidden();
    $this->actingAs($cashier)->get(route('time-clock.show'))->assertOk()->assertInertia(fn ($page) => $page->where('employee', null));

    expect(PayrollRun::query()->count())->toBe(0);
});
