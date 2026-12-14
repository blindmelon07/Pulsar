<?php

use App\Enums\HolidayType;
use App\Enums\PayrollStatus;
use App\Enums\Role;
use App\Models\Agent;
use App\Models\Employee;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Holiday;
use App\Models\LeaveRequest;
use App\Models\Payment;
use App\Models\PayrollRun;
use App\Services\AttendanceService;
use App\Services\PayrollContributions;
use App\Services\PayrollService;

beforeEach(function () {
    $this->manager = userWithRole(Role::Manager);
});

/**
 * Attendance for each date as [time in, time out, approved overtime minutes].
 *
 * @param  array<string, array{0: string, 1: string, 2?: int}>  $days
 */
function attend(Employee $employee, array $days): void
{
    foreach ($days as $date => $times) {
        app(AttendanceService::class)->saveManual($employee, [
            'work_date' => $date, 'time_in' => $times[0], 'time_out' => $times[1], 'overtime_minutes' => $times[2] ?? 0, 'notes' => null,
        ], test()->manager);
    }
}

/**
 * Full 8–5 attendance on the given December 2026 days.
 *
 * @param  list<int>  $days
 * @return array<string, array{0: string, 1: string}>
 */
function fullDays(array $days): array
{
    return collect($days)->mapWithKeys(fn (int $day): array => [sprintf('2026-12-%02d', $day) => ['08:00', '17:00']])->all();
}

function firstHalfOfDecember(): PayrollRun
{
    return app(PayrollService::class)->create([
        'frequency' => 'semi_monthly', 'period_start' => '2026-12-01', 'period_end' => '2026-12-15', 'pay_date' => '2026-12-15', 'notes' => null,
    ], test()->manager);
}

it('pays a daily-rate employee for days worked, paid leave, an unworked regular holiday and a worked rest day', function () {
    // Dec 1, 2026 is a Tuesday; Sundays are the 6th and 13th.
    $employee = Employee::factory()->create(['rate' => '650.00']);
    Holiday::factory()->create(['date' => '2026-12-08', 'type' => HolidayType::Regular]);
    LeaveRequest::factory()->approved()->create(['employee_id' => $employee->id, 'starts_on' => '2026-12-09', 'ends_on' => '2026-12-09']);

    attend($employee, [
        ...fullDays([3, 4, 5, 7, 11, 12, 14, 15]),
        '2026-12-01' => ['08:20', '17:00'],
        '2026-12-02' => ['08:00', '18:00', 60],
        '2026-12-13' => ['08:00', '17:00'],
    ]);

    $payslip = firstHalfOfDecember()->payslips()->sole();

    expect($payslip->only(['days_worked', 'paid_leave_days', 'absent_days', 'holiday_days', 'rest_days_worked', 'late_minutes', 'overtime_minutes']))->toBe([
        'days_worked' => '10.00', 'paid_leave_days' => '1.00', 'absent_days' => '1.00', 'holiday_days' => '1.00', 'rest_days_worked' => '1.00',
        'late_minutes' => 20, 'overtime_minutes' => 60,
    ])->and($payslip->only(['basic_pay', 'holiday_pay', 'rest_day_pay', 'overtime_pay', 'tardiness_deduction', 'absence_deduction', 'gross_pay']))->toBe([
        'basic_pay' => '7150.00', 'holiday_pay' => '650.00', 'rest_day_pay' => '845.00', 'overtime_pay' => '101.56',
        'tardiness_deduction' => '27.08', 'absence_deduction' => '0.00', 'gross_pay' => '8719.48',
    ])->and($payslip->only(['sss', 'philhealth', 'pagibig', 'withholding_tax', 'net_pay']))->toBe([
        'sss' => '425.00', 'philhealth' => '211.25', 'pagibig' => '100.00', 'withholding_tax' => '0.00', 'net_pay' => '7983.23',
    ]);
});

it('deducts absences from a monthly salary and withholds tax on the annualized taxable pay', function () {
    $employee = Employee::factory()->monthly('30000.00')->create();
    attend($employee, fullDays([1, 2, 3, 4, 5, 7, 8, 9, 11, 12, 14, 15]));

    $run = firstHalfOfDecember();
    $payslip = $run->payslips()->sole();

    expect($payslip->only(['basic_pay', 'absent_days', 'absence_deduction', 'gross_pay', 'sss', 'philhealth', 'pagibig', 'withholding_tax', 'net_pay']))->toBe([
        'basic_pay' => '15000.00', 'absent_days' => '1.00', 'absence_deduction' => '1153.85', 'gross_pay' => '13846.15',
        'sss' => '750.00', 'philhealth' => '375.00', 'pagibig' => '100.00', 'withholding_tax' => '330.67', 'net_pay' => '12290.48',
    ])->and($run->fresh()->net_total)->toBe('12290.48');
});

it('applies manual adjustments, keeping non-taxable allowances out of the tax base', function () {
    $employee = Employee::factory()->monthly('30000.00')->create();
    attend($employee, fullDays([1, 2, 3, 4, 5, 7, 8, 9, 11, 12, 14, 15]));
    $run = firstHalfOfDecember();
    $payslip = $run->payslips()->sole();

    $this->actingAs($this->manager)->post(route('payslips.adjustments.store', $payslip), ['kind' => 'earning', 'description' => 'Rice allowance', 'amount' => '1000', 'is_taxable' => false])->assertSessionHasNoErrors();
    expect($payslip->fresh()->only(['gross_pay', 'withholding_tax', 'net_pay']))->toBe(['gross_pay' => '14846.15', 'withholding_tax' => '330.67', 'net_pay' => '13290.48']);

    $this->actingAs($this->manager)->post(route('payslips.adjustments.store', $payslip), ['kind' => 'deduction', 'description' => 'Cash advance', 'amount' => '500'])->assertSessionHasNoErrors();
    expect($payslip->fresh()->net_pay)->toBe('12790.48');

    $this->actingAs($this->manager)->post(route('payslips.adjustments.store', $payslip), ['kind' => 'deduction', 'description' => 'Too much', 'amount' => '20000'])
        ->assertSessionHasErrors(['amount' => 'This deduction would make the net pay negative.']);
    expect($payslip->adjustments()->count())->toBe(2);

    $this->actingAs($this->manager)->post(route('payroll-runs.regenerate', $run))->assertSessionHasNoErrors();
    expect($payslip->fresh()->net_pay)->toBe('12790.48');
});

it('pays agent commission on the period\'s field collections', function () {
    $agent = Agent::factory()->create(['commission_rate' => 2]);
    $employee = Employee::factory()->create(['user_id' => $agent->user_id, 'has_government_deductions' => false]);
    $payment = ['payable_type' => 'sale', 'payable_id' => 1, 'method' => 'cash', 'user_id' => $agent->user_id];
    Payment::query()->create([...$payment, 'amount' => '10000.00', 'paid_at' => '2026-12-10 10:00:00']);
    Payment::query()->create([...$payment, 'amount' => '5000.00', 'paid_at' => '2026-12-16 10:00:00']);

    $payslip = firstHalfOfDecember()->payslips()->where('employee_id', $employee->id)->sole();

    expect($payslip->commission)->toBe('200.00');
});

it('finalizes, reopens and pays a run, posting the gross payroll as an expense', function () {
    $category = ExpenseCategory::factory()->create(['name' => 'Salaries', 'report_group' => 'Salaries and benefits']);
    $employee = Employee::factory()->monthly('30000.00')->create();
    attend($employee, fullDays([1, 2, 3, 4, 5, 7, 8, 9, 10, 11, 12, 14, 15]));
    $run = firstHalfOfDecember();
    $payslip = $run->payslips()->sole();

    $this->actingAs($this->manager)->post(route('payroll-runs.pay', $run), ['expense_category_id' => $category->id, 'method' => 'bank_transfer'])
        ->assertSessionHasErrors('run');

    $this->actingAs($this->manager)->post(route('payroll-runs.finalize', $run))->assertSessionHasNoErrors();
    $this->actingAs($this->manager)->post(route('payslips.adjustments.store', $payslip), ['kind' => 'earning', 'description' => 'Bonus', 'amount' => '100'])
        ->assertSessionHasErrors('run');

    $this->actingAs($this->manager)->post(route('payroll-runs.reopen', $run))->assertSessionHasNoErrors();
    expect($run->fresh()->status)->toBe(PayrollStatus::Draft);
    $this->actingAs($this->manager)->post(route('payroll-runs.finalize', $run))->assertSessionHasNoErrors();

    $this->actingAs($this->manager)->post(route('payroll-runs.pay', $run), ['expense_category_id' => $category->id, 'method' => 'bank_transfer', 'reference' => 'BDO-123'])
        ->assertSessionHasNoErrors();

    $run->refresh();
    $expense = Expense::query()->sole();
    expect($run->status)->toBe(PayrollStatus::Paid)
        ->and($run->expense_id)->toBe($expense->id)
        ->and($expense->amount)->toBe('15000.00')
        ->and($expense->reference)->toBe('BDO-123');

    $this->actingAs($this->manager)->delete(route('payroll-runs.destroy', $run))->assertSessionHasErrors('run');
});

it('refuses a run that overlaps an existing one', function () {
    firstHalfOfDecember();

    $this->actingAs($this->manager)->post(route('payroll-runs.store'), [
        'frequency' => 'monthly', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31', 'pay_date' => '2026-12-31',
    ])->assertSessionHasErrors(['period_start' => 'Payroll PR-000001 already covers part of this period (Dec 1 – Dec 15, 2026).']);
});

it('leaves out employees hired after the period and prorates a monthly salary for a mid-period hire', function () {
    Employee::factory()->create(['hired_on' => '2026-12-20']);
    $employee = Employee::factory()->monthly('26000.00')->create(['hired_on' => '2026-12-14', 'has_government_deductions' => false]);
    attend($employee, fullDays([14, 15]));

    $payslip = firstHalfOfDecember()->payslips()->sole();

    // 13 days before the hire date are deducted at 1,000 a day from the 13,000 half-month salary.
    expect($payslip->employee_id)->toBe($employee->id)
        ->and($payslip->absent_days)->toBe('13.00')
        ->and($payslip->gross_pay)->toBe('0.00');
});

it('computes statutory contributions and withholding tax from the configured tables', function () {
    $contributions = app(PayrollContributions::class);

    expect($contributions->sss(1_000_000))->toBe(50_000)
        ->and($contributions->sss(5_000_000))->toBe(175_000)
        ->and($contributions->philhealth(800_000))->toBe(25_000)
        ->and($contributions->philhealth(20_000_000))->toBe(250_000)
        ->and($contributions->pagibig(150_000))->toBe(1_500)
        ->and($contributions->pagibig(3_000_000))->toBe(20_000)
        ->and($contributions->annualTax(25_000_000))->toBe(0)
        ->and($contributions->annualTax(50_000_000))->toBe(4_250_000)
        ->and($contributions->annualTax(100_000_000))->toBe(15_250_000);
});
