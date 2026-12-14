<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Employee;
use App\Services\AttendanceService;
use App\Services\PayrollService;

beforeEach(function () {
    $this->manager = userWithRole(Role::Manager);
});

/**
 * A ₱30,000/month employee paid Dec 1–15, 2026 (one absence; ₱330.67 withheld on annualized pay) and given
 * 13th month pay on Dec 20, both finalized.
 */
function employeePaidInDecember(): Employee
{
    $employee = Employee::factory()->monthly('30000.00')->create(['tin' => '123-456-789-000', 'hired_on' => '2026-12-01']);

    foreach ([1, 2, 3, 4, 5, 7, 8, 9, 11, 12, 14, 15] as $day) {
        app(AttendanceService::class)->saveManual($employee, [
            'work_date' => sprintf('2026-12-%02d', $day), 'time_in' => '08:00', 'time_out' => '17:00', 'overtime_minutes' => 0, 'notes' => null,
        ], test()->manager);
    }

    $payroll = app(PayrollService::class);
    $payroll->finalize($payroll->create([
        'frequency' => 'semi_monthly', 'period_start' => '2026-12-01', 'period_end' => '2026-12-15', 'pay_date' => '2026-12-15', 'notes' => null,
    ], test()->manager));
    $payroll->finalize($payroll->createThirteenthMonth(['year' => 2026, 'pay_date' => '2026-12-20', 'notes' => null], test()->manager));

    $payroll->create([
        'frequency' => 'semi_monthly', 'period_start' => '2026-12-16', 'period_end' => '2026-12-31', 'pay_date' => '2026-12-31', 'notes' => null,
    ], test()->manager);

    return $employee;
}

it('splits the year\'s compensation into non-taxable and taxable parts and compares tax due with tax withheld', function () {
    $employee = employeePaidInDecember();

    $this->actingAs($this->manager)->get(route('tax-certificates.index', ['year' => 2026]))->assertOk()
        ->assertInertia(fn ($page) => $page->component('tax-certificates/index')->where('employees.0', fn ($row) => collect($row)->only([
            'tin', 'period_from', 'period_to', 'gross', 'thirteenth_month_non_taxable', 'contributions', 'non_taxable_total', 'basic_salary',
            'taxable_total', 'tax_due', 'tax_withheld', 'difference',
        ])->all() === [
            'tin' => '123-456-789-000', 'period_from' => '2026-12-01', 'period_to' => '2026-12-31', 'gross' => '15000.00',
            'thirteenth_month_non_taxable' => '1153.85', 'contributions' => '1225.00', 'non_taxable_total' => '2378.85',
            'basic_salary' => '12621.15', 'taxable_total' => '12621.15', 'tax_due' => '0.00', 'tax_withheld' => '330.67', 'difference' => '-330.67',
        ]));

    $this->actingAs($this->manager)->get(route('tax-certificates.print', ['year' => 2026, 'employee' => $employee->id]))->assertOk()
        ->assertInertia(fn ($page) => $page->component('print/bir-2316')->has('employees', 1));

    $csv = $this->actingAs($this->manager)->get(route('tax-certificates.export', ['year' => 2026]));
    $csv->assertOk()->assertDownload('alphalist-2026.csv');
    expect($csv->streamedContent())->toContain('123-456-789-000')->toContain('12621.15');

    $this->actingAs($this->manager)->get(route('tax-certificates.index', ['year' => 2025]))
        ->assertInertia(fn ($page) => $page->where('employees', []));
});

it('prints a certificate of employment and records that it was issued', function () {
    $employee = Employee::factory()->create(['position' => 'Sales clerk', 'hired_on' => '2024-03-01']);

    $this->actingAs($this->manager)->get(route('employees.certificate', ['employee' => $employee, 'purpose' => 'bank loan application', 'compensation' => 1]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('print/certificate-of-employment')
            ->where('employee.name', $employee->fullName())
            ->where('employee.hired_on', '2024-03-01')
            ->where('employee.separated_on', null)
            ->where('purpose', 'bank loan application')
            ->where('show_compensation', true));

    expect(AuditLog::query()->where('event', 'certificate_issued')->where('auditable_id', $employee->id)->sole()->description)
        ->toBe('Certificate of employment issued for bank loan application');
});

it('keeps tax certificates and certificates of employment away from cashiers', function () {
    $employee = Employee::factory()->create();
    $cashier = userWithRole(Role::Cashier);

    $this->actingAs($cashier)->get(route('tax-certificates.index'))->assertForbidden();
    $this->actingAs($cashier)->get(route('employees.certificate', $employee))->assertForbidden();
});
