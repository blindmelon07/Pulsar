<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Http\Requests\ExpenseRequest;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\User;
use App\Services\ExpenseService;
use App\Services\RegisterSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseController extends Controller
{
    public function __construct(private ExpenseService $expenses) {}

    public function index(Request $request, RegisterSessionService $sessions): Response
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'category' => ['nullable', 'integer'],
            'group' => ['nullable', 'string', 'max:32'],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $filters = [
            'search' => $validated['search'] ?? '',
            'category' => isset($validated['category']) ? (int) $validated['category'] : null,
            'group' => $validated['group'] ?? null,
            'from' => $validated['from'] ?? now()->startOfMonth()->toDateString(),
            'to' => $validated['to'] ?? now()->toDateString(),
        ];

        $query = Expense::query()
            ->when($filters['search'], fn ($query, string $search) => $query->where(
                fn ($query) => $query->where('description', 'like', "%{$search}%")
                    ->orWhere('payee', 'like', "%{$search}%")
                    ->orWhere('number', 'like', "%{$search}%"),
            ))
            ->when($filters['category'], fn ($query, int $category) => $query->where('expense_category_id', $category))
            ->when($filters['group'], fn ($query, string $group) => $query->whereHas('category', fn ($query) => $query->where('report_group', $group)))
            ->whereDate('expense_date', '>=', $filters['from'])
            ->whereDate('expense_date', '<=', $filters['to']);

        $byGroup = (clone $query)
            ->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->selectRaw('expense_categories.report_group as report_group, SUM(expenses.amount) as total')
            ->groupBy('expense_categories.report_group')
            ->orderBy('expense_categories.report_group')
            ->toBase()
            ->get()
            ->map(fn (object $row): array => ['group' => (string) $row->report_group, 'total' => (float) $row->total]);

        /** @var User $user */
        $user = $request->user();

        return Inertia::render('expenses/index', [
            'expenses' => $query
                ->with(['category:id,name,report_group', 'user:id,name', 'cashMovement:id,register_session_id'])
                ->latest('expense_date')
                ->latest('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (Expense $expense): array => [
                    'id' => $expense->id,
                    'number' => $expense->number,
                    'expense_category_id' => $expense->expense_category_id,
                    'category' => $expense->category->name,
                    'report_group' => $expense->category->report_group,
                    'expense_date' => $expense->expense_date->toDateString(),
                    'payee' => $expense->payee,
                    'description' => $expense->description,
                    'amount' => $expense->amount,
                    'method' => $expense->method->value,
                    'method_label' => $expense->method->label(),
                    'reference' => $expense->reference,
                    'register_session_id' => $expense->cashMovement?->register_session_id,
                    'user' => $expense->user->name,
                ]),
            'totals' => ['all' => $byGroup->sum('total'), 'byGroup' => $byGroup->values()],
            'filters' => $filters,
            'categories' => ExpenseCategory::query()->orderBy('name')->get(['id', 'name', 'report_group', 'is_active']),
            'reportGroups' => config('pulsar.expense_report_groups'),
            'paymentMethods' => PaymentMethod::options(),
            'hasOpenSession' => $sessions->currentFor($user) !== null,
        ]);
    }

    public function store(ExpenseRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $expense = $this->expenses->create($request->expenseData(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Expense {$expense->number} recorded."]);

        return back();
    }

    public function update(ExpenseRequest $request, Expense $expense): RedirectResponse
    {
        $this->expenses->update($expense, $request->expenseData());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Expense updated.']);

        return back();
    }

    public function destroy(Expense $expense): RedirectResponse
    {
        $this->expenses->delete($expense);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Expense deleted.']);

        return back();
    }
}
