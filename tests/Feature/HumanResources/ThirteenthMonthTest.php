<?php

use App\Enums\PayrollKind;
use App\Enums\Role;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\ExpenseCategory;
use App\Models\PayrollRun;
use App\Services\AttendanceService;
use App\Services\DashboardAlerts;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->manager = userWithRole(Role::Manager);
});

/**
 * Finalize a regular semi-monthly December 2026 run after recording full 8–5 attendance on the given days.
 *
 * @param  list<int>  $days
 */
function finalizedDecemberRun(Employee $employee, string $start, string $end, array $days): PayrollRun
{
    foreach ($days as $day) {
        app(AttendanceService::class)->saveManual($employee, [
            'work_date' => sprintf('2026-12-%02d', $day), 'time_in' => '08:00', 'time_out' => '17:00', 'overtime_minutes' => 0, 'notes' => null,
        ], test()->manager);
    }

    $run = app(PayrollService::class)->create([
        'frequency' => 'semi_monthly', 'period_start' => $start, 'period_end' => $end, 'pay_date' => $end, 'notes' => null,
    ], test()->manager);
    app(PayrollService::class)->finalize($run);

    return $run;
}

function thirteenthMonthRun(string $payDate = '2026-12-20'): PayrollRun
{
    test()->actingAs(test()->manager)
        ->post(route('payroll-runs.store'), ['kind' => 'thirteenth_month', 'year' => 2026, 'pay_date' => $payDate])
        ->assertSessionHasNoErrors();

    return PayrollRun::query()->latest('id')->firstOrFail();
}

/** Dec 1–15, 2026 minus the 10th (one absence); Sundays are the 6th and 13th. */
const FIRST_HALF_DAYS = [1, 2, 3, 4, 5, 7, 8, 9, 11, 12, 14, 15];

it('pays one twelfth of the basic pay earned, with no contributions and no loan deductions', function () {
    $employee = Employee::factory()->monthly('30000.00')->create();
    EmployeeLoan::query()->create([
        'number' => 'LN-TEST', 'employee_id' => $employee->id, 'type' => 'cash_advance', 'principal' => '5000.00', 'deduction_per_period' => '500.00',
        'granted_on' => '2026-11-30', 'starts_on' => '2026-12-01', 'status' => 'active', 'user_id' => $this->manager->id,
    ]);
    finalizedDecemberRun($employee, '2026-12-01', '2026-12-15', FIRST_HALF_DAYS);

    $run = thirteenthMonthRun();
    $payslip = $run->payslips()->sole();

    expect($run->kind)->toBe(PayrollKind::ThirteenthMonth)
        ->and($run->periodLabel())->toBe('13th month 2026')
        ->and($payslip->only(['year_basic_pay', 'basic_pay', 'gross_pay', 'sss', 'philhealth', 'pagibig', 'withholding_tax', 'loan_deductions', 'net_pay', 'sss_employer']))->toBe([
            'year_basic_pay' => '13846.15', 'basic_pay' => '1153.85', 'gross_pay' => '1153.85', 'sss' => '0.00', 'philhealth' => '0.00', 'pagibig' => '0.00',
            'withholding_tax' => '0.00', 'loan_deductions' => '0.00', 'net_pay' => '1153.85', 'sss_employer' => '0.00',
        ]);

    $this->actingAs($this->manager)->get(route('payroll-runs.show', $run))->assertOk()
        ->assertInertia(fn ($page) => $page->where('run.kind', 'thirteenth_month')->where('payslips.0.is_thirteenth_month', true));
});

it('allows one draft per year and pays only the difference on a later true-up run', function () {
    $employee = Employee::factory()->monthly('30000.00')->create();
    finalizedDecemberRun($employee, '2026-12-01', '2026-12-15', FIRST_HALF_DAYS);

    $first = thirteenthMonthRun();
    $this->actingAs($this->manager)->post(route('payroll-runs.store'), ['kind' => 'thirteenth_month', 'year' => 2026, 'pay_date' => '2026-12-21'])
        ->assertSessionHasErrors(['year']);

    app(PayrollService::class)->finalize($first);
    finalizedDecemberRun($employee, '2026-12-16', '2026-12-31', [16, 17, 18, 19, 21, 22, 23, 24, 25, 26, 28, 29, 30, 31]);

    $trueUp = thirteenthMonthRun('2027-01-10')->payslips()->sole();

    expect($trueUp->only(['year_basic_pay', 'thirteenth_month_paid_before', 'basic_pay']))
        ->toBe(['year_basic_pay' => '28846.15', 'thirteenth_month_paid_before' => '1153.85', 'basic_pay' => '1250.00']);
});

it('withholds tax only on the part above the yearly exemption', function () {
    config(['pulsar.payroll.thirteenth_month_tax_exempt' => 1000]);
    $employee = Employee::factory()->monthly('600000.00')->create();
    finalizedDecemberRun($employee, '2026-12-01', '2026-12-15', FIRST_HALF_DAYS);

    $payslip = thirteenthMonthRun()->payslips()->sole();

    // ₱23,076.92 due, ₱22,076.92 above the exemption, taxed at the 15% bracket the year's pay already reached.
    expect($payslip->only(['basic_pay', 'withholding_tax']))->toBe(['basic_pay' => '23076.92', 'withholding_tax' => '3311.54']);
});

it('warns about unrecorded government remittances as their due dates near and pass', function () {
    $employee = Employee::factory()->monthly('30000.00')->create();
    finalizedDecemberRun($employee, '2026-12-01', '2026-12-15', FIRST_HALF_DAYS);

    $alerts = fn (string $date) => collect(app(DashboardAlerts::class)->for($this->manager, CarbonImmutable::parse($date)))->keyBy('key');

    expect($alerts('2026-12-20')->has('remittances_due_soon'))->toBeFalse();

    $early = $alerts('2027-01-05');
    expect($early['remittances_due_soon']['count'])->toBe(1)
        ->and($early['remittances_due_soon']['detail'])->toBe('BIR 1601-C Dec 2026 (due Jan 10)')
        ->and($early['remittances_due_soon']['href'])->toBe('/government-remittances?month=2026-12');

    $late = $alerts('2027-01-12');
    expect($late['remittances_overdue']['detail'])->toBe('BIR 1601-C Dec 2026 (due Jan 10)')
        ->and($late['remittances_due_soon']['detail'])->toBe('Pag-IBIG Dec 2026 (due Jan 15)');

    $this->actingAs($this->manager)->post(route('government-remittances.store'), [
        'month' => '2026-12', 'agency' => 'bir', 'paid_on' => '2027-01-12', 'method' => 'bank_transfer', 'expense_category_id' => ExpenseCategory::factory()->create()->id,
    ])->assertSessionHasNoErrors();

    expect($alerts('2027-01-12')->has('remittances_overdue'))->toBeFalse()
        ->and(collect(app(DashboardAlerts::class)->for(userWithRole(Role::Cashier), CarbonImmutable::parse('2027-01-12')))->pluck('key'))->not->toContain('remittances_due_soon');
});
