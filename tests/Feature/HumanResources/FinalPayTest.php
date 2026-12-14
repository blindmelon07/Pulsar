<?php

use App\Enums\PayrollKind;
use App\Enums\Role;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\PayrollRun;
use App\Services\AttendanceService;
use App\Services\PayrollService;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    $this->manager = userWithRole(Role::Manager);
});

/**
 * Full 8–5 attendance on the given December 2026 days.
 *
 * @param  list<int>  $days
 */
function workDecemberDays(Employee $employee, array $days): void
{
    foreach ($days as $day) {
        app(AttendanceService::class)->saveManual($employee, [
            'work_date' => sprintf('2026-12-%02d', $day), 'time_in' => '08:00', 'time_out' => '17:00', 'overtime_minutes' => 0, 'notes' => null,
        ], test()->manager);
    }
}

function firstHalfDraft(): PayrollRun
{
    return app(PayrollService::class)->create([
        'frequency' => 'semi_monthly', 'period_start' => '2026-12-01', 'period_end' => '2026-12-15', 'pay_date' => '2026-12-15', 'notes' => null,
    ], test()->manager);
}

function requestFinalPay(Employee $employee): TestResponse
{
    return test()->actingAs(test()->manager)->post(route('payroll-runs.store'), [
        'kind' => 'final_pay', 'employee_id' => $employee->id, 'frequency' => 'semi_monthly', 'pay_date' => '2026-12-20',
    ]);
}

it('pays the last salary, prorated 13th month and unused leave, and deducts the remaining loan balance', function () {
    // Hired Jan 1 and separated Dec 10, 2026: 344 of 365 days, so 5 vacation credits prorate to 4.71 days.
    $employee = Employee::factory()->monthly('30000.00')->create(['hired_on' => '2026-01-01', 'separated_on' => '2026-12-10', 'is_active' => false]);
    workDecemberDays($employee, [1, 2, 3, 4, 5, 7, 8, 9, 10]);
    EmployeeLoan::query()->create([
        'number' => 'LN-TEST', 'employee_id' => $employee->id, 'type' => 'cash_advance', 'principal' => '3000.00', 'deduction_per_period' => '500.00',
        'granted_on' => '2026-11-01', 'starts_on' => '2027-01-01', 'status' => 'active', 'user_id' => $this->manager->id,
    ]);
    $draft = firstHalfDraft();
    expect($draft->payslips()->where('employee_id', $employee->id)->exists())->toBeTrue();

    requestFinalPay($employee)->assertSessionHasNoErrors();

    $run = PayrollRun::query()->where('kind', PayrollKind::FinalPay)->sole();
    $payslip = $run->payslips()->sole();

    // Dec 11–15 are after the separation date, so a monthly employee's half-month salary loses those 5 days.
    expect($run->period_start->toDateString())->toBe('2026-12-01')
        ->and($run->period_end->toDateString())->toBe('2026-12-15')
        ->and($payslip->only(['basic_pay', 'absence_deduction', 'thirteenth_month_pay', 'leave_conversion_days', 'leave_conversion_pay', 'withholding_tax', 'loan_deductions']))->toBe([
            'basic_pay' => '15000.00', 'absence_deduction' => '5769.23', 'thirteenth_month_pay' => '769.23', 'leave_conversion_days' => '4.71',
            'leave_conversion_pay' => '5434.63', 'withholding_tax' => '0.00', 'loan_deductions' => '3000.00',
        ])
        ->and($payslip->gross_pay)->toBe('15434.63')
        ->and($payslip->net_pay)->toBe('11209.63')
        ->and($draft->payslips()->where('employee_id', $employee->id)->exists())->toBeFalse();

    requestFinalPay($employee)->assertSessionHasErrors(['employee_id']);

    $this->actingAs($this->manager)->get(route('payroll-runs.show', $run))->assertOk()
        ->assertInertia(fn ($page) => $page->where('payslips.0.is_final_pay', true)->where('run.frequency', 'Final pay · '.$employee->fullName()));
    $this->actingAs($this->manager)->get(route('employees.index', ['status' => 'all']))->assertOk()
        ->assertInertia(fn ($page) => $page->where('employees.data.0.final_pay.number', $run->number));
});

it('skips a salary a regular payroll already paid and refunds tax over-withheld during the year', function () {
    $employee = Employee::factory()->monthly('30000.00')->create(['hired_on' => '2026-12-01']);
    workDecemberDays($employee, [1, 2, 3, 4, 5, 7, 8, 9, 11, 12, 14, 15]);
    app(PayrollService::class)->finalize(firstHalfDraft());
    $employee->update(['separated_on' => '2026-12-15', 'is_active' => false]);

    requestFinalPay($employee)->assertSessionHasNoErrors();
    $payslip = PayrollRun::query()->where('kind', PayrollKind::FinalPay)->sole()->payslips()->sole();

    // The Dec 1–15 payslip withheld ₱330.67 on annualized pay; the year's actual taxable pay owes nothing.
    expect($payslip->only(['basic_pay', 'thirteenth_month_pay', 'leave_conversion_days', 'leave_conversion_pay', 'gross_pay', 'withholding_tax', 'net_pay']))->toBe([
        'basic_pay' => '0.00', 'thirteenth_month_pay' => '1153.85', 'leave_conversion_days' => '0.21', 'leave_conversion_pay' => '242.31',
        'gross_pay' => '1396.16', 'withholding_tax' => '-330.67', 'net_pay' => '1726.83',
    ]);
});

it('requires a separation date', function () {
    requestFinalPay(Employee::factory()->create())->assertSessionHasErrors(['employee_id']);

    expect(PayrollRun::query()->count())->toBe(0);
});
