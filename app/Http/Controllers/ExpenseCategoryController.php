<?php

namespace App\Http\Controllers;

use App\Http\Requests\ExpenseCategoryRequest;
use App\Models\ExpenseCategory;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class ExpenseCategoryController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('expense-categories/index', [
            'categories' => ExpenseCategory::query()->withCount('expenses')->orderBy('report_group')->orderBy('name')->get(),
            'reportGroups' => config('pulsar.expense_report_groups'),
        ]);
    }

    public function store(ExpenseCategoryRequest $request): RedirectResponse
    {
        ExpenseCategory::query()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Expense category created.']);

        return back();
    }

    public function update(ExpenseCategoryRequest $request, ExpenseCategory $expenseCategory): RedirectResponse
    {
        $expenseCategory->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Expense category updated.']);

        return back();
    }

    public function destroy(ExpenseCategory $expenseCategory): RedirectResponse
    {
        if ($expenseCategory->expenses()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'This category has expenses. Mark it inactive instead.']);

            return back();
        }

        $expenseCategory->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Expense category deleted.']);

        return back();
    }
}
