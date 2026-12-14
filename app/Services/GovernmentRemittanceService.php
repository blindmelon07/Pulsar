<?php

namespace App\Services;

use App\Enums\GovernmentAgency;
use App\Enums\LoanType;
use App\Enums\PaymentMethod;
use App\Enums\PayrollStatus;
use App\Models\Employee;
use App\Models\EmployeeLoanPayment;
use App\Models\GovernmentRemittance;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\User;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Monthly SSS, PhilHealth, Pag-IBIG and BIR withholding remittances, built from the payslips of finalized and paid
 * payroll runs whose pay date falls in the month. Recording a remittance posts the employer share as an expense
 * (the employee share, loan amortizations and withheld tax were already part of the payroll's gross pay expense).
 *
 * @phpstan-type EmployeeRow array{employee_id: int, code: string, name: string, tin: string|null, sss_number: string|null, philhealth_number: string|null, pagibig_number: string|null, gross: int, sss: int, sss_employer: int, sss_ec: int, sss_loan: int, philhealth: int, philhealth_employer: int, pagibig: int, pagibig_employer: int, pagibig_loan: int, tax: int}
 * @phpstan-type AgencyTotals array{employee_share: int, employer_share: int, loans: int, total: int}
 * @phpstan-type Report array{employees: list<EmployeeRow>, agencies: array<string, AgencyTotals>, runs: list<array{id: int, number: string, pay_date: string, status: string}>, drafts: list<array{id: int, number: string}>}
 * @phpstan-type RecordData array{paid_on: string, reference: string|null, method: string, expense_category_id: int|null}
 */
class GovernmentRemittanceService
{
    public function __construct(private ExpenseService $expenses) {}

    /**
     * @return Report
     */
    public function report(CarbonImmutable $month): array
    {
        [$start, $end] = [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()];

        $payslips = Payslip::query()
            ->whereHas('payrollRun', fn ($query) => $query
                ->whereIn('status', [PayrollStatus::Finalized, PayrollStatus::Paid])
                ->whereDate('pay_date', '>=', $start)
                ->whereDate('pay_date', '<=', $end))
            ->with(['employee', 'payrollRun:id,number,pay_date,status'])
            ->get();

        $loanPayments = EmployeeLoanPayment::query()
            ->whereIn('payslip_id', $payslips->pluck('id'))
            ->with('loan:id,type')
            ->get()
            ->groupBy('payslip_id');

        /** @var array<int, EmployeeRow> $rows */
        $rows = [];

        foreach ($payslips as $payslip) {
            $employee = $payslip->employee;
            $rows[$employee->id] ??= $this->emptyRow($employee);
            $row = &$rows[$employee->id];

            $row['gross'] += Money::toCents($payslip->gross_pay);
            $row['sss'] += Money::toCents($payslip->sss);
            $row['sss_employer'] += Money::toCents($payslip->sss_employer);
            $row['sss_ec'] += Money::toCents($payslip->sss_ec);
            $row['philhealth'] += Money::toCents($payslip->philhealth);
            $row['philhealth_employer'] += Money::toCents($payslip->philhealth_employer);
            $row['pagibig'] += Money::toCents($payslip->pagibig);
            $row['pagibig_employer'] += Money::toCents($payslip->pagibig_employer);
            $row['tax'] += Money::toCents($payslip->withholding_tax);

            foreach ($loanPayments->get($payslip->id, collect()) as $payment) {
                match ($payment->loan->type) {
                    LoanType::SssLoan => $row['sss_loan'] += Money::toCents($payment->amount),
                    LoanType::PagibigLoan => $row['pagibig_loan'] += Money::toCents($payment->amount),
                    default => null,
                };
            }

            unset($row);
        }

        $rows = collect($rows)
            ->filter(fn (array $row): bool => $row['sss'] + $row['sss_employer'] + $row['sss_ec'] + $row['sss_loan'] + $row['philhealth'] + $row['philhealth_employer']
                + $row['pagibig'] + $row['pagibig_employer'] + $row['pagibig_loan'] + $row['tax'] > 0)
            ->sortBy('name')
            ->values();

        $sum = fn (string ...$keys): int => $rows->sum(fn (array $row): int => array_sum(array_map(fn (string $key): int => $row[$key], $keys)));
        $agencies = [
            GovernmentAgency::Sss->value => $this->totals($sum('sss'), $sum('sss_employer', 'sss_ec'), $sum('sss_loan')),
            GovernmentAgency::Philhealth->value => $this->totals($sum('philhealth'), $sum('philhealth_employer'), 0),
            GovernmentAgency::Pagibig->value => $this->totals($sum('pagibig'), $sum('pagibig_employer'), $sum('pagibig_loan')),
            GovernmentAgency::Bir->value => $this->totals($sum('tax'), 0, 0),
        ];

        return [
            'employees' => $rows->all(),
            'agencies' => $agencies,
            'runs' => $payslips->pluck('payrollRun')->unique('id')->sortBy('pay_date')->values()->map(fn ($run): array => [
                'id' => $run->id,
                'number' => $run->number,
                'pay_date' => $run->pay_date->toDateString(),
                'status' => $run->status->value,
            ])->all(),
            'drafts' => PayrollRun::query()
                ->where('status', PayrollStatus::Draft)
                ->whereDate('pay_date', '>=', $start)
                ->whereDate('pay_date', '<=', $end)
                ->orderBy('pay_date')
                ->get(['id', 'number'])
                ->map(fn ($run): array => ['id' => $run->id, 'number' => $run->number])
                ->all(),
        ];
    }

    /**
     * When a month's remittance to an agency is due, from config('pulsar.remittances.due_days'): a day of the
     * following month, or its last day.
     */
    public function dueDate(CarbonImmutable $month, GovernmentAgency $agency): CarbonImmutable
    {
        $next = $month->startOfMonth()->addMonthNoOverflow();
        $day = config("pulsar.remittances.due_days.{$agency->value}", 'last');

        return $day === 'last' ? $next->endOfMonth()->startOfDay() : $next->setDay(min((int) $day, $next->daysInMonth));
    }

    /**
     * Record that a month's remittance to one agency was paid, using the amounts in the report.
     *
     * @param  RecordData  $data
     */
    public function record(CarbonImmutable $month, GovernmentAgency $agency, array $data, User $user): GovernmentRemittance
    {
        $month = $month->startOfMonth();

        if (GovernmentRemittance::query()->whereDate('month', $month->toDateString())->where('agency', $agency)->exists()) {
            throw ValidationException::withMessages(['agency' => "{$agency->label()} for {$month->format('F Y')} is already recorded."]);
        }

        $totals = $this->report($month)['agencies'][$agency->value];

        if ($totals['total'] === 0) {
            throw ValidationException::withMessages(['agency' => "There is nothing to remit to {$agency->label()} for {$month->format('F Y')}."]);
        }

        if ($totals['employer_share'] > 0 && $data['expense_category_id'] === null) {
            throw ValidationException::withMessages(['expense_category_id' => 'Choose the expense category for the employer share.']);
        }

        return DB::transaction(function () use ($month, $agency, $data, $user, $totals): GovernmentRemittance {
            $expense = null;

            if ($totals['employer_share'] > 0) {
                $expense = $this->expenses->create([
                    'expense_category_id' => (int) $data['expense_category_id'],
                    'expense_date' => $data['paid_on'],
                    'payee' => $agency->label(),
                    'description' => "{$agency->label()} employer share, {$month->format('F Y')}",
                    'amount' => Money::fromCents($totals['employer_share']),
                    'method' => PaymentMethod::from($data['method'])->value,
                    'reference' => $data['reference'],
                    'from_register' => false,
                ], $user);
            }

            return GovernmentRemittance::query()->create([
                'month' => $month->toDateString(),
                'agency' => $agency,
                'employee_share' => Money::fromCents($totals['employee_share']),
                'employer_share' => Money::fromCents($totals['employer_share']),
                'loans' => Money::fromCents($totals['loans']),
                'total' => Money::fromCents($totals['total']),
                'paid_on' => $data['paid_on'],
                'reference' => $data['reference'],
                'expense_id' => $expense?->id,
                'user_id' => $user->id,
            ]);
        });
    }

    /**
     * Undo a recorded remittance and its employer-share expense.
     */
    public function delete(GovernmentRemittance $remittance): void
    {
        DB::transaction(function () use ($remittance): void {
            $expense = $remittance->expense;
            $remittance->delete();

            if ($expense !== null) {
                $this->expenses->delete($expense);
            }
        });
    }

    /**
     * @return EmployeeRow
     */
    private function emptyRow(Employee $employee): array
    {
        return [
            'employee_id' => $employee->id,
            'code' => $employee->code,
            'name' => $employee->fullName(),
            'tin' => $employee->tin,
            'sss_number' => $employee->sss_number,
            'philhealth_number' => $employee->philhealth_number,
            'pagibig_number' => $employee->pagibig_number,
            'gross' => 0,
            'sss' => 0,
            'sss_employer' => 0,
            'sss_ec' => 0,
            'sss_loan' => 0,
            'philhealth' => 0,
            'philhealth_employer' => 0,
            'pagibig' => 0,
            'pagibig_employer' => 0,
            'pagibig_loan' => 0,
            'tax' => 0,
        ];
    }

    /**
     * @return AgencyTotals
     */
    private function totals(int $employeeShare, int $employerShare, int $loans): array
    {
        return [
            'employee_share' => $employeeShare,
            'employer_share' => $employerShare,
            'loans' => $loans,
            'total' => $employeeShare + $employerShare + $loans,
        ];
    }
}
