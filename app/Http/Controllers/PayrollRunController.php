<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\PayrollFrequency;
use App\Enums\PayrollKind;
use App\Models\EmployeeLoanPayment;
use App\Models\ExpenseCategory;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipAdjustment;
use App\Models\User;
use App\Services\CompanySettings;
use App\Services\PayrollService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PayrollRunController extends Controller
{
    public function __construct(private PayrollService $payroll) {}

    public function index(): Response
    {
        $today = CarbonImmutable::today();
        $firstHalf = $today->day <= 15;

        return Inertia::render('payroll/index', [
            'runs' => PayrollRun::query()->with('employee:id,first_name,last_name')->withCount('payslips')->latest('pay_date')->latest('id')->paginate(25)->through(fn (PayrollRun $run): array => [
                'id' => $run->id,
                'number' => $run->number,
                'kind' => $run->kind->value,
                'frequency' => $this->kindLabel($run),
                'period' => $run->periodLabel(),
                'pay_date' => $run->pay_date->toDateString(),
                'status' => $run->status->value,
                'status_label' => $run->status->label(),
                'payslips_count' => (int) $run->getAttribute('payslips_count'),
                'gross_total' => $run->gross_total,
                'deductions_total' => $run->deductions_total,
                'net_total' => $run->net_total,
            ]),
            'frequencies' => PayrollFrequency::options(),
            'kinds' => PayrollKind::options(),
            'suggested' => [
                'year' => $today->month >= 6 ? $today->year : $today->year - 1,
                'thirteenth_month_pay_date' => $today->month === 12 && $today->day <= 24 ? $today->setDay(24)->toDateString() : $today->toDateString(),
                'period_start' => ($firstHalf ? $today->startOfMonth() : $today->setDay(16))->toDateString(),
                'period_end' => ($firstHalf ? $today->setDay(15) : $today->endOfMonth())->toDateString(),
            ],
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if ($request->input('kind') === PayrollKind::ThirteenthMonth->value) {
            return $this->storeThirteenthMonth($request);
        }

        if ($request->input('kind') === PayrollKind::FinalPay->value) {
            return $this->storeFinalPay($request);
        }

        $validated = $request->validate([
            'frequency' => ['required', Rule::enum(PayrollFrequency::class)],
            'period_start' => ['required', 'date'],
            'period_end' => ['required', 'date', 'after_or_equal:period_start'],
            'pay_date' => ['required', 'date', 'after_or_equal:period_start'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $run = $this->payroll->create([...collect($validated)->except('kind')->all(), 'notes' => $validated['notes'] ?? null], $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Payroll {$run->number} generated."]);

        return to_route('payroll-runs.show', $run);
    }

    private function storeThirteenthMonth(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'year' => ['required', 'integer', 'between:2000,2100'],
            'pay_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $run = $this->payroll->createThirteenthMonth([
            'year' => (int) $validated['year'],
            'pay_date' => $validated['pay_date'],
            'notes' => $validated['notes'] ?? null,
        ], $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => "13th month payroll {$run->number} generated."]);

        return to_route('payroll-runs.show', $run);
    }

    private function storeFinalPay(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'employee_id' => ['required', 'integer', Rule::exists('employees', 'id')],
            'frequency' => ['required', Rule::enum(PayrollFrequency::class)],
            'pay_date' => ['required', 'date'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $run = $this->payroll->createFinalPay([
            'employee_id' => (int) $validated['employee_id'],
            'frequency' => $validated['frequency'],
            'pay_date' => $validated['pay_date'],
            'notes' => $validated['notes'] ?? null,
        ], $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Final pay {$run->number} computed."]);

        return to_route('payroll-runs.show', $run);
    }

    private function kindLabel(PayrollRun $run): string
    {
        return match ($run->kind) {
            PayrollKind::ThirteenthMonth => '13th month pay',
            PayrollKind::FinalPay => 'Final pay · '.$run->employee?->fullName(),
            PayrollKind::Regular => $run->frequency->label(),
        };
    }

    public function show(PayrollRun $payrollRun): Response
    {
        $payrollRun->load(['payslips' => fn ($query) => $query->with(['employee:id,code,first_name,last_name,position', 'adjustments', 'loanPayments.loan:id,number,type']), 'expense:id,number', 'user:id,name', 'employee:id,first_name,last_name']);

        return Inertia::render('payroll/show', [
            'run' => [
                'id' => $payrollRun->id,
                'number' => $payrollRun->number,
                'kind' => $payrollRun->kind->value,
                'frequency' => $this->kindLabel($payrollRun),
                'period' => $payrollRun->periodLabel(),
                'period_start' => $payrollRun->period_start->toDateString(),
                'period_end' => $payrollRun->period_end->toDateString(),
                'pay_date' => $payrollRun->pay_date->toDateString(),
                'status' => $payrollRun->status->value,
                'status_label' => $payrollRun->status->label(),
                'gross_total' => $payrollRun->gross_total,
                'deductions_total' => $payrollRun->deductions_total,
                'net_total' => $payrollRun->net_total,
                'notes' => $payrollRun->notes,
                'expense' => $payrollRun->expense?->number,
                'user' => $payrollRun->user->name,
                'finalized_at' => $payrollRun->finalized_at?->toIso8601String(),
                'paid_at' => $payrollRun->paid_at?->toIso8601String(),
            ],
            'payslips' => $payrollRun->payslips
                ->sortBy(fn (Payslip $payslip): string => $payslip->employee->last_name.' '.$payslip->employee->first_name)
                ->values()
                ->map(fn (Payslip $payslip): array => $this->payslipData($payslip, $payrollRun)),
            'totals' => collect([...Payslip::MONEY, ...Payslip::EMPLOYER])->mapWithKeys(fn (string $column): array => [
                $column => number_format($payrollRun->payslips->sum(fn (Payslip $payslip): float => (float) $payslip->{$column}), 2, '.', ''),
            ]),
            'expenseCategories' => ExpenseCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'report_group']),
            'paymentMethods' => PaymentMethod::options(),
        ]);
    }

    public function regenerate(PayrollRun $payrollRun): RedirectResponse
    {
        $this->payroll->generate($payrollRun);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payslips recomputed from current attendance and rates.']);

        return back();
    }

    public function finalize(PayrollRun $payrollRun): RedirectResponse
    {
        $this->payroll->finalize($payrollRun);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Payroll {$payrollRun->number} finalized."]);

        return back();
    }

    public function reopen(PayrollRun $payrollRun): RedirectResponse
    {
        $this->payroll->reopen($payrollRun);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Payroll {$payrollRun->number} reopened as a draft."]);

        return back();
    }

    public function pay(Request $request, PayrollRun $payrollRun): RedirectResponse
    {
        $validated = $request->validate([
            'expense_category_id' => ['required', 'integer', Rule::exists('expense_categories', 'id')],
            'method' => ['required', Rule::enum(PaymentMethod::class)->except([PaymentMethod::Exchange])],
            'reference' => ['nullable', 'string', 'max:64'],
        ], [], ['expense_category_id' => 'expense category']);

        /** @var User $user */
        $user = $request->user();
        $this->payroll->pay($payrollRun, [
            'expense_category_id' => (int) $validated['expense_category_id'],
            'method' => $validated['method'],
            'reference' => $validated['reference'] ?? null,
        ], $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Payroll {$payrollRun->number} marked paid and posted as an expense."]);

        return back();
    }

    public function destroy(PayrollRun $payrollRun): RedirectResponse
    {
        $this->payroll->delete($payrollRun);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Draft payroll {$payrollRun->number} deleted."]);

        return to_route('payroll-runs.index');
    }

    /**
     * Printable payslips: every payslip of the run, or one when ?payslip= is given.
     */
    public function print(Request $request, PayrollRun $payrollRun): Response
    {
        $payslipId = $request->integer('payslip') ?: null;
        $payrollRun->load(['payslips' => fn ($query) => $query
            ->when($payslipId, fn ($query, int $id) => $query->whereKey($id))
            ->with(['employee', 'adjustments', 'loanPayments.loan:id,number,type'])]);

        return Inertia::render('print/payslips', [
            'company' => app(CompanySettings::class)->all(),
            'run' => [
                'number' => $payrollRun->number,
                'period' => $payrollRun->periodLabel(),
                'pay_date' => $payrollRun->pay_date->toDateString(),
                'status_label' => $payrollRun->status->label(),
            ],
            'payslips' => $payrollRun->payslips
                ->sortBy(fn (Payslip $payslip): string => $payslip->employee->last_name.' '.$payslip->employee->first_name)
                ->values()
                ->map(fn (Payslip $payslip): array => [
                    ...$this->payslipData($payslip, $payrollRun),
                    'tin' => $payslip->employee->tin,
                    'sss_number' => $payslip->employee->sss_number,
                    'philhealth_number' => $payslip->employee->philhealth_number,
                    'pagibig_number' => $payslip->employee->pagibig_number,
                ]),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function payslipData(Payslip $payslip, PayrollRun $run): array
    {
        return [
            'id' => $payslip->id,
            'employee' => [
                'code' => $payslip->employee->code,
                'name' => $payslip->employee->fullName(),
                'position' => $payslip->employee->position,
            ],
            'is_thirteenth_month' => $run->isThirteenthMonth(),
            'is_final_pay' => $run->isFinalPay(),
            'leave_conversion_days' => $payslip->leave_conversion_days,
            'year' => $run->period_start->year,
            'year_basic_pay' => $payslip->year_basic_pay,
            'thirteenth_month_paid_before' => $payslip->thirteenth_month_paid_before,
            'pay_basis' => $payslip->pay_basis->value,
            'pay_basis_label' => $payslip->pay_basis->label(),
            ...$payslip->only([
                'rate', 'daily_rate', 'days_worked', 'paid_leave_days', 'absent_days', 'holiday_days', 'rest_days_worked',
                'late_minutes', 'undertime_minutes', 'overtime_minutes', ...Payslip::MONEY, ...Payslip::EMPLOYER,
            ]),
            'adjustments' => $payslip->adjustments->map(fn (PayslipAdjustment $adjustment): array => [
                'id' => $adjustment->id,
                'kind' => $adjustment->kind->value,
                'description' => $adjustment->description,
                'amount' => $adjustment->amount,
                'is_taxable' => $adjustment->is_taxable,
            ]),
            'loans' => $payslip->loanPayments->map(fn (EmployeeLoanPayment $payment): array => [
                'id' => $payment->id,
                'label' => "{$payment->loan->type->label()} {$payment->loan->number}",
                'amount' => $payment->amount,
            ]),
        ];
    }
}
