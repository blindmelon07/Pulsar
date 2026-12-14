<?php

namespace App\Http\Controllers;

use App\Enums\LoanStatus;
use App\Enums\LoanType;
use App\Models\Employee;
use App\Models\EmployeeLoan;
use App\Models\EmployeeLoanPayment;
use App\Models\User;
use App\Services\EmployeeLoanService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class EmployeeLoanController extends Controller
{
    public function __construct(private EmployeeLoanService $loans) {}

    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::in(['open', 'paid', 'cancelled'])],
            'employee' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::enum(LoanType::class)],
        ]);
        $filters = [
            'status' => $validated['status'] ?? 'open',
            'employee' => isset($validated['employee']) ? (int) $validated['employee'] : null,
            'type' => $validated['type'] ?? null,
        ];

        $loans = EmployeeLoan::query()
            ->with('employee:id,code,first_name,last_name')
            ->withSum('payments', 'amount')
            ->when($filters['employee'], fn ($query, int $employee) => $query->where('employee_id', $employee))
            ->when($filters['type'], fn ($query, string $type) => $query->where('type', $type))
            ->when($filters['status'] === 'cancelled', fn ($query) => $query->where('status', LoanStatus::Cancelled))
            ->when($filters['status'] !== 'cancelled', fn ($query) => $query->where('status', LoanStatus::Active))
            ->when($filters['status'] === 'open', fn ($query) => $query->whereRaw('principal > (select coalesce(sum(amount), 0) from employee_loan_payments where employee_loan_id = employee_loans.id)'))
            ->when($filters['status'] === 'paid', fn ($query) => $query->whereRaw('principal <= (select coalesce(sum(amount), 0) from employee_loan_payments where employee_loan_id = employee_loans.id)'))
            ->latest('granted_on')
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (EmployeeLoan $loan): array => $this->row($loan));

        $outstanding = EmployeeLoan::query()
            ->where('status', LoanStatus::Active)
            ->withSum('payments', 'amount')
            ->get()
            ->sum(fn (EmployeeLoan $loan): int => max(0, Money::toCents($loan->principal) - Money::toCents((string) ($loan->payments_sum_amount ?? 0))));

        return Inertia::render('employee-loans/index', [
            'loans' => $loans,
            'outstanding' => Money::fromCents($outstanding),
            'employees' => Employee::query()->where('is_active', true)->orderBy('last_name')->orderBy('first_name')->get()
                ->map(fn (Employee $employee): array => ['id' => $employee->id, 'name' => "{$employee->code} {$employee->fullName()}"]),
            'types' => LoanType::options(),
            'company_types' => collect(LoanType::cases())->filter->isDisbursedByCompany()->map->value->values(),
            'filters' => $filters,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'type' => ['required', Rule::enum(LoanType::class)],
            'principal' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'deduction_per_period' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'granted_on' => ['required', 'date'],
            'starts_on' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:64'],
            'notes' => ['nullable', 'string', 'max:255'],
            'from_register' => ['boolean'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $loan = $this->loans->create([
            'employee_id' => (int) $validated['employee_id'],
            'type' => $validated['type'],
            'principal' => (string) $validated['principal'],
            'deduction_per_period' => (string) $validated['deduction_per_period'],
            'granted_on' => $validated['granted_on'],
            'starts_on' => $validated['starts_on'],
            'reference' => $validated['reference'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'from_register' => $request->boolean('from_register'),
        ], $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Loan {$loan->number} recorded."]);

        return to_route('employee-loans.show', $loan);
    }

    public function show(EmployeeLoan $employeeLoan): Response
    {
        $employeeLoan->load(['employee:id,code,first_name,last_name', 'user:id,name', 'payments.payslip.payrollRun:id,number,status', 'payments.user:id,name']);
        $employeeLoan->loadSum('payments', 'amount');

        return Inertia::render('employee-loans/show', [
            'loan' => [
                ...$this->row($employeeLoan),
                'reference' => $employeeLoan->reference,
                'notes' => $employeeLoan->notes,
                'from_register' => $employeeLoan->register_cash_movement_id !== null,
                'recorded_by' => $employeeLoan->user->name,
            ],
            'payments' => $employeeLoan->payments->sortBy([['paid_on', 'asc'], ['id', 'asc']])->values()->map(fn (EmployeeLoanPayment $payment): array => [
                'id' => $payment->id,
                'paid_on' => $payment->paid_on->toDateString(),
                'amount' => $payment->amount,
                'notes' => $payment->notes,
                'payroll' => $payment->payslip !== null ? [
                    'id' => $payment->payslip->payrollRun->id,
                    'number' => $payment->payslip->payrollRun->number,
                    'status' => $payment->payslip->payrollRun->status->value,
                    'status_label' => $payment->payslip->payrollRun->status->label(),
                ] : null,
                'recorded_by' => $payment->user?->name,
            ]),
        ]);
    }

    public function repay(Request $request, EmployeeLoan $employeeLoan): RedirectResponse
    {
        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'gt:0', 'max:99999999'],
            'paid_on' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $this->loans->repay($employeeLoan, [
            'amount' => (string) $validated['amount'],
            'paid_on' => $validated['paid_on'],
            'notes' => $validated['notes'] ?? null,
        ], $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Repayment recorded.']);

        return back();
    }

    public function destroyPayment(EmployeeLoan $employeeLoan, EmployeeLoanPayment $payment): RedirectResponse
    {
        abort_unless($payment->employee_loan_id === $employeeLoan->id, 404);

        $this->loans->removePayment($payment);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Repayment removed.']);

        return back();
    }

    public function cancel(EmployeeLoan $employeeLoan): RedirectResponse
    {
        $this->loans->cancel($employeeLoan);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Loan {$employeeLoan->number} cancelled."]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function row(EmployeeLoan $loan): array
    {
        $paid = Money::toCents((string) ($loan->payments_sum_amount ?? 0));
        $balance = max(0, Money::toCents($loan->principal) - $paid);
        $status = $loan->status === LoanStatus::Cancelled ? 'cancelled' : ($balance === 0 ? 'paid' : 'open');

        return [
            'id' => $loan->id,
            'number' => $loan->number,
            'employee' => "{$loan->employee->code} {$loan->employee->fullName()}",
            'employee_id' => $loan->employee_id,
            'type' => $loan->type->value,
            'type_label' => $loan->type->label(),
            'principal' => $loan->principal,
            'deduction_per_period' => $loan->deduction_per_period,
            'paid' => Money::fromCents($paid),
            'balance' => Money::fromCents($balance),
            'granted_on' => $loan->granted_on->toDateString(),
            'starts_on' => $loan->starts_on->toDateString(),
            'status' => $status,
        ];
    }
}
