<?php

namespace App\Services;

use App\Enums\CashMovementType;
use App\Enums\LoanStatus;
use App\Enums\LoanType;
use App\Enums\PayrollStatus;
use App\Models\EmployeeLoan;
use App\Models\EmployeeLoanPayment;
use App\Models\PayrollRun;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cash advances and loans: granting (optionally paid out of the user's register drawer), manual repayments and
 * cancellation. Payroll deductions are planned by PayrollService.
 *
 * @phpstan-type LoanData array{employee_id: int, type: string, principal: string, deduction_per_period: string, granted_on: string, starts_on: string, reference: string|null, notes: string|null, from_register: bool}
 * @phpstan-type RepaymentData array{amount: string, paid_on: string, notes: string|null}
 */
class EmployeeLoanService
{
    public function __construct(
        private DocumentNumber $numbers,
        private RegisterSessionService $sessions,
        private PayrollService $payroll,
    ) {}

    /**
     * @param  LoanData  $data
     */
    public function create(array $data, User $user): EmployeeLoan
    {
        $type = LoanType::from($data['type']);

        if (Money::toCents($data['deduction_per_period']) > Money::toCents($data['principal'])) {
            throw ValidationException::withMessages(['deduction_per_period' => 'The deduction per payroll cannot be more than the amount.']);
        }

        if ($data['from_register'] && ! $type->isDisbursedByCompany()) {
            throw ValidationException::withMessages(['from_register' => 'Only cash advances and company loans are paid out by the company.']);
        }

        return DB::transaction(function () use ($data, $type, $user): EmployeeLoan {
            $loan = EmployeeLoan::query()->create([
                'number' => $this->numbers->next('employee_loan'),
                'employee_id' => $data['employee_id'],
                'type' => $type,
                'principal' => Money::fromCents(Money::toCents($data['principal'])),
                'deduction_per_period' => Money::fromCents(Money::toCents($data['deduction_per_period'])),
                'granted_on' => $data['granted_on'],
                'starts_on' => $data['starts_on'],
                'status' => LoanStatus::Active,
                'reference' => $data['reference'],
                'notes' => $data['notes'],
                'user_id' => $user->id,
            ]);

            if ($data['from_register']) {
                $session = $this->sessions->currentFor($user);

                if ($session === null) {
                    throw ValidationException::withMessages(['from_register' => 'You have no open register session to pay this from.']);
                }

                $loan->load('employee');
                $movement = $this->sessions->addCashMovement(
                    $session,
                    CashMovementType::CashOut,
                    $loan->principal,
                    mb_substr("{$type->label()} {$loan->number}: {$loan->employee->name}", 0, 255),
                    $user,
                );

                $loan->update(['register_cash_movement_id' => $movement->id]);
            }

            return $loan;
        });
    }

    /**
     * Record a repayment made outside payroll (e.g. the employee paid back in cash).
     *
     * @param  RepaymentData  $data
     */
    public function repay(EmployeeLoan $loan, array $data, User $user): EmployeeLoanPayment
    {
        $this->ensureActive($loan);
        $amount = Money::toCents($data['amount']);

        if ($amount > $loan->balanceCents()) {
            throw ValidationException::withMessages(['amount' => 'The repayment is more than the balance of '.Money::fromCents($loan->balanceCents()).'.']);
        }

        return $loan->payments()->create([
            'amount' => Money::fromCents($amount),
            'paid_on' => $data['paid_on'],
            'notes' => $data['notes'],
            'user_id' => $user->id,
        ]);
    }

    /**
     * Remove a manual repayment. Payroll deductions are removed by regenerating the draft payroll instead.
     */
    public function removePayment(EmployeeLoanPayment $payment): void
    {
        if ($payment->payslip_id !== null) {
            throw ValidationException::withMessages(['payment' => 'This is a payroll deduction; change it through the payroll.']);
        }

        $payment->delete();
    }

    /**
     * Stop further deductions. Deductions on finalized or paid payrolls stay; draft payrolls that deduct the loan
     * are regenerated without it.
     */
    public function cancel(EmployeeLoan $loan): void
    {
        $this->ensureActive($loan);

        DB::transaction(function () use ($loan): void {
            $loan->update(['status' => LoanStatus::Cancelled]);

            PayrollRun::query()
                ->where('status', PayrollStatus::Draft)
                ->whereHas('payslips.loanPayments', fn ($query) => $query->where('employee_loan_id', $loan->id))
                ->get()
                ->each(fn (PayrollRun $run) => $this->payroll->generate($run));
        });
    }

    private function ensureActive(EmployeeLoan $loan): void
    {
        if ($loan->status !== LoanStatus::Active) {
            throw ValidationException::withMessages(['loan' => "Loan {$loan->number} is cancelled."]);
        }
    }
}
