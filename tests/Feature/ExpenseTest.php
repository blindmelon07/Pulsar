<?php

use App\Enums\Role;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\Warehouse;
use App\Services\ExpenseService;
use App\Services\RegisterSessionService;

beforeEach(function () {
    $this->manager = userWithRole(Role::Manager);
    $this->category = ExpenseCategory::factory()->create(['name' => 'Fuel', 'report_group' => 'Selling and delivery']);
});

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function expensePayload(int $categoryId, array $overrides = []): array
{
    return [
        'expense_category_id' => $categoryId,
        'expense_date' => now()->toDateString(),
        'payee' => 'Petron Ortigas',
        'description' => 'Diesel for van 01',
        'amount' => '1500',
        'method' => 'cash',
        'from_register' => false,
        ...$overrides,
    ];
}

it('records an expense', function () {
    $this->actingAs($this->manager)
        ->post(route('expenses.store'), expensePayload($this->category->id))
        ->assertSessionHasNoErrors();

    $expense = Expense::query()->sole();
    expect($expense->number)->toBe('EX-000001')
        ->and($expense->amount)->toBe('1500.00')
        ->and($expense->register_cash_movement_id)->toBeNull();
});

it('pays a cash expense from the register drawer and lowers expected cash', function () {
    $session = openSession($this->manager, Warehouse::factory()->create(), 2000);

    $this->actingAs($this->manager)
        ->post(route('expenses.store'), expensePayload($this->category->id, ['from_register' => true]))
        ->assertSessionHasNoErrors();

    $expense = Expense::query()->sole();
    expect($expense->cashMovement->register_session_id)->toBe($session->id)
        ->and($expense->cashMovement->reason)->toBe('Expense EX-000001: Diesel for van 01')
        ->and(app(RegisterSessionService::class)->summary($session)['expected_cash'])->toBe('500.00');
});

it('refuses to pay from the drawer without an open session or with a non-cash method', function () {
    $this->actingAs($this->manager)
        ->post(route('expenses.store'), expensePayload($this->category->id, ['from_register' => true]))
        ->assertSessionHasErrors(['from_register' => 'You have no open register session to pay this from.']);

    openSession($this->manager, Warehouse::factory()->create());
    $this->actingAs($this->manager)
        ->post(route('expenses.store'), expensePayload($this->category->id, ['from_register' => true, 'method' => 'gcash']))
        ->assertSessionHasErrors(['from_register' => 'Only cash expenses can be paid from the register drawer.']);

    expect(Expense::query()->count())->toBe(0);
});

it('keeps the drawer movement in step when an expense is edited or deleted', function () {
    $session = openSession($this->manager, Warehouse::factory()->create(), 2000);
    $expense = app(ExpenseService::class)->create([...expensePayload($this->category->id, ['from_register' => true]), 'reference' => null], $this->manager);

    $this->actingAs($this->manager)
        ->put(route('expenses.update', $expense), expensePayload($this->category->id, ['amount' => '1200']))
        ->assertSessionHasNoErrors();

    expect(app(RegisterSessionService::class)->summary($session)['expected_cash'])->toBe('800.00');

    $this->actingAs($this->manager)->delete(route('expenses.destroy', $expense))->assertSessionHasNoErrors();

    expect(app(RegisterSessionService::class)->summary($session)['expected_cash'])->toBe('2000.00');
});

it('locks the amount of a drawer expense once the session is closed', function () {
    $session = openSession($this->manager, Warehouse::factory()->create(), 2000);
    $expense = app(ExpenseService::class)->create([...expensePayload($this->category->id, ['from_register' => true]), 'reference' => null], $this->manager);
    app(RegisterSessionService::class)->close($session, $this->manager, []);

    $this->actingAs($this->manager)
        ->put(route('expenses.update', $expense), expensePayload($this->category->id, ['amount' => '100']))
        ->assertSessionHasErrors('amount');

    $this->actingAs($this->manager)
        ->put(route('expenses.update', $expense), expensePayload($this->category->id, ['description' => 'Diesel, van 01 trip to Batangas']))
        ->assertSessionHasNoErrors();
});

it('totals expenses by report group for the period', function () {
    $rent = ExpenseCategory::factory()->create(['report_group' => 'Operating']);
    $service = app(ExpenseService::class);
    $service->create([...expensePayload($this->category->id), 'reference' => null], $this->manager);
    $service->create([...expensePayload($this->category->id, ['amount' => '500']), 'reference' => null], $this->manager);
    $service->create([...expensePayload($rent->id, ['amount' => '20000']), 'reference' => null], $this->manager);
    $service->create([...expensePayload($rent->id, ['amount' => '999', 'expense_date' => now()->subMonths(2)->toDateString()]), 'reference' => null], $this->manager);

    $this->actingAs($this->manager)
        ->get(route('expenses.index'))
        ->assertInertia(fn ($page) => $page
            ->component('expenses/index')
            ->has('expenses.data', 3)
            ->where('totals.all', 22000)
            ->where('totals.byGroup.0.group', 'Operating')
            ->where('totals.byGroup.1.total', 2000));
});

it('rejects an unknown report group and protects categories in use', function () {
    $this->actingAs($this->manager)
        ->post(route('expense-categories.store'), ['name' => 'Bribes', 'report_group' => 'Secret'])
        ->assertSessionHasErrors('report_group');

    app(ExpenseService::class)->create([...expensePayload($this->category->id), 'reference' => null], $this->manager);
    $this->actingAs($this->manager)->delete(route('expense-categories.destroy', $this->category));

    expect($this->category->fresh())->not->toBeNull();
});

it('forbids cashiers from expenses', function () {
    $this->actingAs(userWithRole(Role::Cashier))->get(route('expenses.index'))->assertForbidden();
});
