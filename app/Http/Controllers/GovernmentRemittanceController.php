<?php

namespace App\Http\Controllers;

use App\Enums\GovernmentAgency;
use App\Enums\PaymentMethod;
use App\Models\ExpenseCategory;
use App\Models\GovernmentRemittance;
use App\Models\User;
use App\Services\GovernmentRemittanceService;
use App\Services\Reports\ReportResult;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GovernmentRemittanceController extends Controller
{
    public function __construct(private GovernmentRemittanceService $remittances) {}

    public function index(Request $request): Response
    {
        $month = $this->month($request);
        $report = $this->remittances->report($month);
        $recorded = GovernmentRemittance::query()
            ->with('user:id,name', 'expense:id,number')
            ->whereDate('month', $month->toDateString())
            ->get()
            ->keyBy(fn (GovernmentRemittance $remittance): string => $remittance->agency->value);

        return Inertia::render('government-remittances/index', [
            'month' => $month->format('Y-m'),
            'monthLabel' => $month->format('F Y'),
            'agencies' => collect(GovernmentAgency::cases())->map(function (GovernmentAgency $agency) use ($report, $recorded): array {
                $totals = $report['agencies'][$agency->value];
                $remittance = $recorded->get($agency->value);

                return [
                    'agency' => $agency->value,
                    'label' => $agency->label(),
                    'employee_share' => Money::fromCents($totals['employee_share']),
                    'employer_share' => Money::fromCents($totals['employer_share']),
                    'loans' => Money::fromCents($totals['loans']),
                    'total' => Money::fromCents($totals['total']),
                    'remittance' => $remittance === null ? null : [
                        'id' => $remittance->id,
                        'total' => $remittance->total,
                        'paid_on' => $remittance->paid_on->toDateString(),
                        'reference' => $remittance->reference,
                        'expense' => $remittance->expense?->number,
                        'recorded_by' => $remittance->user->name,
                        'differs' => Money::toCents($remittance->total) !== $totals['total'],
                    ],
                ];
            }),
            'employees' => collect($report['employees'])->map(fn (array $row): array => [
                ...$row,
                ...collect($row)->only(['gross', 'sss', 'sss_employer', 'sss_ec', 'sss_loan', 'philhealth', 'philhealth_employer', 'pagibig', 'pagibig_employer', 'pagibig_loan', 'tax'])
                    ->map(fn (int $cents): string => Money::fromCents($cents))
                    ->all(),
            ]),
            'runs' => $report['runs'],
            'drafts' => $report['drafts'],
            'expenseCategories' => ExpenseCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'report_group']),
            'paymentMethods' => PaymentMethod::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'agency' => ['required', Rule::enum(GovernmentAgency::class)],
            'paid_on' => ['required', 'date'],
            'reference' => ['nullable', 'string', 'max:64'],
            'method' => ['required', Rule::enum(PaymentMethod::class)->except([PaymentMethod::Exchange])],
            'expense_category_id' => ['nullable', 'integer', Rule::exists('expense_categories', 'id')],
        ]);

        /** @var User $user */
        $user = $request->user();
        $agency = GovernmentAgency::from($validated['agency']);
        $this->remittances->record(CarbonImmutable::createFromFormat('!Y-m', $validated['month'])->startOfMonth(), $agency, [
            'paid_on' => $validated['paid_on'],
            'reference' => $validated['reference'] ?? null,
            'method' => $validated['method'],
            'expense_category_id' => isset($validated['expense_category_id']) ? (int) $validated['expense_category_id'] : null,
        ], $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$agency->label()} remittance recorded."]);

        return back();
    }

    public function destroy(GovernmentRemittance $governmentRemittance): RedirectResponse
    {
        $this->remittances->delete($governmentRemittance);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$governmentRemittance->agency->label()} remittance removed."]);

        return back();
    }

    public function export(Request $request): StreamedResponse
    {
        $month = $this->month($request);
        $report = $this->remittances->report($month);
        $money = fn (int $cents): string => Money::fromCents($cents);
        $column = ReportResult::column(...);

        $result = new ReportResult("Government remittances {$month->format('F Y')}", '');
        $result->table(
            [$column('agency', 'Agency'), $column('employee_share', 'Employee share', 'money'), $column('employer_share', 'Employer share', 'money'), $column('loans', 'Loans', 'money'), $column('total', 'Total', 'money')],
            collect(GovernmentAgency::cases())->map(fn (GovernmentAgency $agency): array => [
                'agency' => $agency->label(),
                ...array_map($money, $report['agencies'][$agency->value]),
            ])->all(),
            null,
            'Summary',
        );

        $employees = collect($report['employees']);
        $table = fn (string $title, array $columns, array $keys) => $result->table(
            [$column('code', 'Code'), $column('name', 'Employee'), ...$columns],
            $employees->filter(fn (array $row): bool => array_sum(array_map(fn (string $key): int => $row[$key], $keys)) > 0)
                ->map(fn (array $row): array => [...$row, ...array_map($money, collect($row)->only([...$keys, 'gross'])->all())])
                ->all(),
            null,
            $title,
        );

        $table('SSS', [$column('sss_number', 'SSS no.'), $column('sss', 'Employee share', 'money'), $column('sss_employer', 'Employer share', 'money'), $column('sss_ec', 'EC', 'money'), $column('sss_loan', 'Salary loan', 'money')], ['sss', 'sss_employer', 'sss_ec', 'sss_loan']);
        $table('PhilHealth', [$column('philhealth_number', 'PhilHealth no.'), $column('philhealth', 'Employee share', 'money'), $column('philhealth_employer', 'Employer share', 'money')], ['philhealth', 'philhealth_employer']);
        $table('Pag-IBIG', [$column('pagibig_number', 'Pag-IBIG no.'), $column('pagibig', 'Employee share', 'money'), $column('pagibig_employer', 'Employer share', 'money'), $column('pagibig_loan', 'Loan', 'money')], ['pagibig', 'pagibig_employer', 'pagibig_loan']);
        $table('BIR withholding tax', [$column('tin', 'TIN'), $column('gross', 'Gross pay', 'money'), $column('tax', 'Tax withheld', 'money')], ['tax']);

        return $result->toCsv("government-remittances-{$month->format('Y-m')}.csv");
    }

    private function month(Request $request): CarbonImmutable
    {
        $validated = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);

        return isset($validated['month'])
            ? CarbonImmutable::createFromFormat('!Y-m', $validated['month'])->startOfMonth()
            : CarbonImmutable::now()->subMonthNoOverflow()->startOfMonth();
    }
}
