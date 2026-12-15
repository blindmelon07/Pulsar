<?php

use App\Enums\LoanStatus;
use App\Enums\Role;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\GovernmentRemittance;
use App\Services\AttendanceService;
use App\Services\EmployeeLoanService;
use App\Services\PayrollService;

beforeEach(function () {
    $this->manager = userWithRole(Role::Manager);
});

/**
 * A ₱30,000/month employee who worked every scheduled day of Dec 1–15, 2026 except the 10th, paid on Dec 15.
 * Net pay before loans is ₱12,290.48.
 */
function salariedEmployeeWithDraftRun(): array
{
    $employee = Employee::factory()->monthly('30000.00')->create();

    foreach ([1, 2, 3, 4, 5, 7, 8, 9, 11, 12, 14, 15] as $day) {
        app(AttendanceService::class)->saveManual($employee, [
            'work_date' => sprintf('2026-12-%02d', $day), 'time_in' => '08:00', 'time_out' => '17:00', 'overtime_minutes' => 0, 'notes' => null,
        ], test()->manager);
    }

    $run = app(PayrollService::class)->create([
        'frequency' => 'semi_monthly', 'period_start' => '2026-12-01', 'period_end' => '2026-12-15', 'pay_date' => '2026-12-15', 'notes' => null,
    ], test()->manager);

    return [$employee, $run];
}

function grantLoan(Employee $employee, array $overrides = []): EmployeeLoan
{
    test()->actingAs(test()->manager)->post(route('employee-loans.store'), [
        'employee_id' => $employee->id, 'type' => 'cash_advance', 'principal' => '3000', 'deduction_per_period' => '1000',
        'granted_on' => '2026-11-28', 'starts_on' => '2026-12-01', 'from_register' => false, ...$overrides,
    ])->assertSessionHasNoErrors();

    return EmployeeLoan::query()->latest('id')->firstOrFail();
}

it('deducts a loan through payroll, re-plans it on regeneration and caps it at the balance', function () {
    [$employee, $run] = salariedEmployeeWithDraftRun();
    $loan = grantLoan($employee, ['principal' => '1500']);

    expect($loan->number)->toStartWith('LN-');

    $this->actingAs($this->manager)->post(route('payroll-runs.regenerate', $run))->assertSessionHasNoErrors();
    $payslip = $run->payslips()->sole();

    expect($payslip->only(['loan_deductions', 'net_pay']))->toBe(['loan_deductions' => '1000.00', 'net_pay' => '11290.48'])
        ->and($loan->balanceCents())->toBe(50_000)
        ->and($run->fresh()->net_total)->toBe('11290.48');

    $this->actingAs($this->manager)->post(route('payroll-runs.regenerate', $run))->assertSessionHasNoErrors();
    expect($loan->payments()->count())->toBe(1)->and($loan->balanceCents())->toBe(50_000);

    $this->actingAs($this->manager)->post(route('employee-loans.repay', $loan), ['amount' => '600', 'paid_on' => '2026-12-20'])
        ->assertSessionHasErrors(['amount']);
    $this->actingAs($this->manager)->post(route('employee-loans.repay', $loan), ['amount' => '500', 'paid_on' => '2026-12-20'])
        ->assertSessionHasNoErrors();
    expect($loan->balanceCents())->toBe(0);
});

it('never deducts more than the net pay', function () {
    [$employee, $run] = salariedEmployeeWithDraftRun();
    grantLoan($employee, ['principal' => '50000', 'deduction_per_period' => '20000']);

    $this->actingAs($this->manager)->post(route('payroll-runs.regenerate', $run))->assertSessionHasNoErrors();

    expect($run->payslips()->sole()->only(['loan_deductions', 'net_pay']))->toBe(['loan_deductions' => '12290.48', 'net_pay' => '0.00']);
});

it('leaves loans that start after the period alone and drops a cancelled loan from draft payrolls', function () {
    [$employee, $run] = salariedEmployeeWithDraftRun();
    grantLoan($employee, ['starts_on' => '2026-12-16']);
    $loan = grantLoan($employee);

    $this->actingAs($this->manager)->post(route('payroll-runs.regenerate', $run))->assertSessionHasNoErrors();
    expect($run->payslips()->sole()->loan_deductions)->toBe('1000.00');

    $this->actingAs($this->manager)->post(route('employee-loans.cancel', $loan))->assertSessionHasNoErrors();

    expect($loan->fresh()->status)->toBe(LoanStatus::Cancelled)
        ->and($run->payslips()->sole()->only(['loan_deductions', 'net_pay']))->toBe(['loan_deductions' => '0.00', 'net_pay' => '12290.48']);
});

it('only pays out company loans from the register drawer', function () {
    $employee = Employee::factory()->create();

    $this->actingAs($this->manager)->post(route('employee-loans.store'), [
        'employee_id' => $employee->id, 'type' => 'sss_loan', 'principal' => '3000', 'deduction_per_period' => '500',
        'granted_on' => '2026-12-01', 'starts_on' => '2026-12-01', 'from_register' => true,
    ])->assertSessionHasErrors(['from_register']);

    $this->actingAs($this->manager)->post(route('employee-loans.store'), [
        'employee_id' => $employee->id, 'type' => 'cash_advance', 'principal' => '3000', 'deduction_per_period' => '500',
        'granted_on' => '2026-12-01', 'starts_on' => '2026-12-01', 'from_register' => true,
    ])->assertSessionHasErrors(['from_register' => 'You have no open register session to pay this from.']);

    expect(EmployeeLoan::query()->count())->toBe(0);
});

it('records employer contributions on each payslip', function () {
    [, $run] = salariedEmployeeWithDraftRun();

    expect($run->payslips()->sole()->only(['sss_employer', 'sss_ec', 'philhealth_employer', 'pagibig_employer']))->toBe([
        'sss_employer' => '1500.00', 'sss_ec' => '15.00', 'philhealth_employer' => '375.00', 'pagibig_employer' => '100.00',
    ]);
});

it('builds the monthly remittance from finalized payrolls and posts the employer share when recorded', function () {
    [$employee, $run] = salariedEmployeeWithDraftRun();
    grantLoan($employee, ['type' => 'sss_loan', 'principal' => '6000', 'deduction_per_period' => '800']);
    app(PayrollService::class)->generate($run);

    $page = fn () => $this->actingAs($this->manager)->get(route('government-remittances.index', ['month' => '2026-12']));

    $page()->assertOk()->assertInertia(fn ($inertia) => $inertia
        ->component('government-remittances/index')
        ->where('employees', [])
        ->where('drafts.0.number', $run->number));

    app(PayrollService::class)->finalize($run->fresh());

    $page()->assertInertia(fn ($inertia) => $inertia
        ->where('employees.0.sss_loan', '800.00')
        ->where('agencies.0', fn ($sss) => $sss['employee_share'] === '750.00' && $sss['employer_share'] === '1515.00' && $sss['loans'] === '800.00' && $sss['total'] === '3065.00' && $sss['remittance'] === null)
        ->where('agencies.3.total', '330.67'));

    $category = ExpenseCategory::factory()->create();
    $record = fn (string $agency) => $this->actingAs($this->manager)->post(route('government-remittances.store'), [
        'month' => '2026-12', 'agency' => $agency, 'paid_on' => '2027-01-10', 'reference' => 'PRN-1', 'method' => 'bank_transfer', 'expense_category_id' => $category->id,
    ]);

    $record('sss')->assertSessionHasNoErrors();
    $record('sss')->assertSessionHasErrors(['agency']);
    $record('bir')->assertSessionHasNoErrors();

    $sss = GovernmentRemittance::query()->where('agency', 'sss')->sole();
    expect($sss->only(['employee_share', 'employer_share', 'loans', 'total']))->toBe(['employee_share' => '750.00', 'employer_share' => '1515.00', 'loans' => '800.00', 'total' => '3065.00'])
        ->and($sss->expense->amount)->toBe('1515.00')
        ->and(GovernmentRemittance::query()->where('agency', 'bir')->sole()->expense_id)->toBeNull();

    $this->actingAs($this->manager)->delete(route('government-remittances.destroy', $sss))->assertSessionHasNoErrors();
    expect(GovernmentRemittance::query()->count())->toBe(1)->and(Expense::query()->count())->toBe(0);

    $csv = $this->actingAs($this->manager)->get(route('government-remittances.export', ['month' => '2026-12']));
    $csv->assertOk()->assertDownload('government-remittances-2026-12.csv');
    expect($csv->streamedContent())->toContain('Salary loan')->toContain('3065.00')->toContain($employee->code);
});

it('renders the loan pages and keeps them away from cashiers', function () {
    $employee = Employee::factory()->create();
    $loan = grantLoan($employee);
    app(EmployeeLoanService::class)->repay($loan, ['amount' => '500', 'paid_on' => '2026-12-10', 'notes' => null], $this->manager);

    $this->actingAs($this->manager)->get(route('employee-loans.index'))->assertOk()
        ->assertInertia(fn ($page) => $page->component('employee-loans/index')->where('loans.data.0.balance', '2500.00')->where('outstanding', '2500.00'));
    $this->actingAs($this->manager)->get(route('employee-loans.show', $loan))->assertOk()
        ->assertInertia(fn ($page) => $page->component('employee-loans/show')->where('loan.number', $loan->number)->has('payments', 1));

    $cashier = userWithRole(Role::Cashier);
    $this->actingAs($cashier)->get(route('employee-loans.index'))->assertForbidden();
    $this->actingAs($cashier)->get(route('government-remittances.index'))->assertForbidden();
});
