<?php

use App\Enums\ChequeStatus;
use App\Enums\Role;
use App\Models\Agent;
use App\Models\AgentTarget;
use App\Models\Cheque;
use App\Models\Customer;
use App\Models\Sale;
use App\Models\Warehouse;
use App\Services\AgentPerformance;
use App\Services\CollectionService;
use App\Services\RegisterSessionService;
use App\Services\RemittanceService;
use App\Services\SaleService;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->manager = userWithRole(Role::Manager);
    $this->warehouse = Warehouse::factory()->create();
    $this->product = stockedProduct($this->warehouse, 200);
    $this->customer = Customer::factory()->create(['credit_limit' => 0, 'payment_terms_days' => 30]);
    $this->agent = Agent::factory()->create(['commission_rate' => '3.00']);
    $this->agent->user->assignRole('agent');
    $this->collections = app(CollectionService::class);
    $this->remittances = app(RemittanceService::class);
});

function openInvoice(int $quantity): Sale
{
    $test = test();

    return app(SaleService::class)->create([
        'customer_id' => $test->customer->id,
        'items' => [['product_id' => $test->product->id, 'quantity' => $quantity]],
        'payments' => [],
    ], $test->manager, $test->warehouse);
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function collection(array $overrides = []): array
{
    return [
        'method' => 'cash',
        'reference' => null,
        'or_number' => 'OR-1001',
        'allocations' => [],
        'cheque' => null,
        'latitude' => '14.55',
        'longitude' => '121.02',
        ...$overrides,
    ];
}

it('applies a field collection to invoices immediately with the OR number', function () {
    $first = openInvoice(3);
    $second = openInvoice(2);

    $payments = $this->collections->collect($this->agent, $this->customer, collection([
        'allocations' => [['sale_id' => $first->id, 'amount' => '300'], ['sale_id' => $second->id, 'amount' => '50']],
    ]));

    expect($payments)->toHaveCount(2)
        ->and($first->fresh()->balance)->toBe('0.00')
        ->and($second->fresh()->balance)->toBe('150.00')
        ->and($payments[0]->or_number)->toBe('OR-1001')
        ->and($payments[0]->user_id)->toBe($this->agent->user_id)
        ->and($payments[0]->register_session_id)->toBeNull();
});

it('refuses to collect more than an invoice balance or for another customer', function () {
    $invoice = openInvoice(1);
    $otherCustomersInvoice = app(SaleService::class)->create([
        'customer_id' => Customer::factory()->create(['credit_limit' => 0])->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
    ], $this->manager, $this->warehouse);

    expect(fn () => $this->collections->collect($this->agent, $this->customer, collection(['allocations' => [['sale_id' => $invoice->id, 'amount' => '150']]])))
        ->toThrow(ValidationException::class, 'more than the balance');
    expect(fn () => $this->collections->collect($this->agent, $this->customer, collection(['allocations' => [['sale_id' => $otherCustomersInvoice->id, 'amount' => '10']]])))
        ->toThrow(ValidationException::class, 'does not belong to this customer');
});

it('records one cheque across several invoices and reverses all of them when it bounces', function () {
    $first = openInvoice(2);
    $second = openInvoice(1);

    $this->collections->collect($this->agent, $this->customer, collection([
        'method' => 'cheque',
        'cheque' => ['bank' => 'BDO', 'cheque_number' => '000123', 'cheque_date' => now()->toDateString()],
        'allocations' => [['sale_id' => $first->id, 'amount' => '200'], ['sale_id' => $second->id, 'amount' => '100']],
    ]));

    $cheque = Cheque::query()->sole();
    expect($cheque->amount)->toBe('300.00')
        ->and($cheque->payments()->count())->toBe(2);

    $this->collections->bounceCheque($cheque, 'Insufficient funds');

    expect($cheque->fresh()->status)->toBe(ChequeStatus::Bounced)
        ->and($first->fresh()->balance)->toBe('200.00')
        ->and($second->fresh()->balance)->toBe('100.00');
});

it('will not deposit a post-dated cheque before its date', function () {
    $invoice = openInvoice(1);
    $this->collections->collect($this->agent, $this->customer, collection([
        'method' => 'cheque',
        'cheque' => ['bank' => 'BPI', 'cheque_number' => '777', 'cheque_date' => now()->addDays(10)->toDateString()],
        'allocations' => [['sale_id' => $invoice->id, 'amount' => '100']],
    ]));

    $this->collections->depositCheque(Cheque::query()->sole());
})->throws(ValidationException::class, 'cannot be deposited yet');

it('remits collections and van sales to a cashier and flags a cash shortage', function () {
    $invoice = openInvoice(5);
    $this->collections->collect($this->agent, $this->customer, collection(['allocations' => [['sale_id' => $invoice->id, 'amount' => '300']]]));
    $this->collections->collect($this->agent, $this->customer, collection([
        'method' => 'gcash', 'reference' => 'GC-9', 'or_number' => 'OR-1002',
        'allocations' => [['sale_id' => $invoice->id, 'amount' => '100']],
    ]));
    app(SaleService::class)->create([
        'agent_id' => $this->agent->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 1]],
        'payments' => [['method' => 'cash', 'amount' => '100']],
    ], $this->agent->user, $this->warehouse);

    expect($this->remittances->pending($this->agent))->toMatchArray(['cash' => '400.00', 'other' => '100.00', 'payments_count' => 3]);

    $cashier = userWithRole(Role::Cashier);
    $session = openSession($cashier, $this->warehouse, 1000);
    $remittance = $this->remittances->receive($this->agent, '380', 'Short 20', $cashier);

    expect($remittance->number)->toBe('RM-000001')
        ->and($remittance->cash_expected)->toBe('400.00')
        ->and($remittance->variance)->toBe('-20.00')
        ->and($remittance->payments()->count())->toBe(3)
        ->and($this->remittances->pending($this->agent)['payments_count'])->toBe(0)
        ->and(app(RegisterSessionService::class)->summary($session)['expected_cash'])->toBe('1380.00');
});

it('refuses an empty remittance', function () {
    $this->remittances->receive($this->agent, '0', null, userWithRole(Role::Cashier));
})->throws(ValidationException::class, 'This agent has nothing to remit.');

it('computes monthly sales, collections, targets and commission for an agent', function () {
    $this->travelTo('2026-11-10 10:00:00');
    $invoice = app(SaleService::class)->create([
        'customer_id' => $this->customer->id,
        'agent_id' => $this->agent->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 10]],
    ], $this->manager, $this->warehouse);
    $this->collections->collect($this->agent, $this->customer, collection(['allocations' => [['sale_id' => $invoice->id, 'amount' => '500']]]));
    AgentTarget::query()->create(['agent_id' => $this->agent->id, 'month' => '2026-11-01', 'sales_target' => 5000, 'collection_target' => 2000]);

    $numbers = app(AgentPerformance::class)->forMonth($this->agent, CarbonImmutable::parse('2026-11-01'));

    expect($numbers)->toBe([
        'sales' => '1000.00',
        'sales_target' => '5000.00',
        'collections' => '500.00',
        'collection_target' => '2000.00',
        'commission' => '15.00',
    ]);
});
