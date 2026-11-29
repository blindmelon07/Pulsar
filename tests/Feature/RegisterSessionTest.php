<?php

use App\Enums\CashMovementType;
use App\Enums\Role;
use App\Models\CashRegister;
use App\Models\RegisterSession;
use App\Models\Warehouse;
use App\Services\RegisterSessionService;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create();
    $this->cashier = userWithRole(Role::Cashier);
    $this->service = app(RegisterSessionService::class);
});

it('opens a session with an opening float', function () {
    $register = CashRegister::factory()->create(['warehouse_id' => $this->warehouse->id]);

    $this->actingAs($this->cashier)
        ->post(route('register-sessions.store'), ['cash_register_id' => $register->id, 'opening_float' => '2000'])
        ->assertRedirect(route('pos.index'));

    $session = RegisterSession::query()->sole();
    expect($session->opened_by)->toBe($this->cashier->id)
        ->and($session->opening_float)->toBe('2000.00')
        ->and($session->isOpen())->toBeTrue();
});

it('refuses a second open session on the same register', function () {
    $register = CashRegister::factory()->create(['warehouse_id' => $this->warehouse->id]);
    $this->service->open($register, userWithRole(Role::Cashier), 0);

    $this->actingAs($this->cashier)
        ->post(route('register-sessions.store'), ['cash_register_id' => $register->id, 'opening_float' => '0'])
        ->assertSessionHasErrors(['cash_register_id' => 'This register already has an open session.']);
});

it('refuses a second open session for the same cashier', function () {
    openSession($this->cashier, $this->warehouse);
    $other = CashRegister::factory()->create(['warehouse_id' => $this->warehouse->id]);

    $this->actingAs($this->cashier)
        ->post(route('register-sessions.store'), ['cash_register_id' => $other->id, 'opening_float' => '0'])
        ->assertSessionHasErrors(['cash_register_id' => 'You already have an open session on another register.']);
});

it('computes expected cash from float, cash sales, refunds and drawer movements', function () {
    $session = openSession($this->cashier, $this->warehouse, 1000);
    $product = stockedProduct($this->warehouse, 10);

    $this->actingAs($this->cashier)->post(route('pos.sales.store'), [
        'items' => [['product_id' => $product->id, 'quantity' => 3]],
        'payments' => [['method' => 'cash', 'amount' => '500']],
    ]);
    $this->actingAs($this->cashier)->post(route('pos.sales.store'), [
        'items' => [['product_id' => $product->id, 'quantity' => 1]],
        'payments' => [['method' => 'gcash', 'amount' => '100', 'reference' => 'G1']],
    ]);
    $this->service->addCashMovement($session, CashMovementType::CashIn, 200, 'Change fund top-up', $this->cashier);
    $this->service->addCashMovement($session, CashMovementType::CashOut, 50, 'Ice for chiller', $this->cashier);

    $summary = $this->service->summary($session);

    expect($summary['cash_sales'])->toBe('300.00')
        ->and($summary['cash_in'])->toBe('200.00')
        ->and($summary['cash_out'])->toBe('50.00')
        ->and($summary['expected_cash'])->toBe('1450.00')
        ->and($summary['sales_count'])->toBe(2)
        ->and(collect($summary['by_method'])->firstWhere('method', 'gcash')['amount'])->toBe('100.00');
});

it('closes with a denomination count and records the variance', function () {
    $session = openSession($this->cashier, $this->warehouse, 1000);

    $this->actingAs($this->cashier)
        ->post(route('register-sessions.close', $session), [
            'breakdown' => ['500' => 1, '100' => 4, '20' => 4],
            'closing_notes' => 'Short 20',
        ])
        ->assertRedirect(route('register-sessions.show', $session));

    $session->refresh();
    expect($session->isOpen())->toBeFalse()
        ->and($session->expected_cash)->toBe('1000.00')
        ->and($session->counted_cash)->toBe('980.00')
        ->and($session->variance)->toBe('-20.00')
        ->and($session->cash_breakdown['500'])->toBe(1);
});

it('refuses cash out beyond what is in the drawer', function () {
    $session = openSession($this->cashier, $this->warehouse, 100);

    $this->actingAs($this->cashier)
        ->post(route('register-sessions.movements.store', $session), ['type' => 'cash_out', 'amount' => '150', 'reason' => 'Pull-out'])
        ->assertSessionHasErrors(['amount' => 'There is not that much cash in the drawer.']);
});

it('stops another cashier from closing someone else\'s session', function () {
    $session = openSession($this->cashier, $this->warehouse);

    $this->actingAs(userWithRole(Role::Cashier))
        ->post(route('register-sessions.close', $session), ['breakdown' => []])
        ->assertForbidden();
});

it('lets a manager review and close any session', function () {
    $session = openSession($this->cashier, $this->warehouse);
    $manager = userWithRole(Role::Manager);

    $this->actingAs($manager)->get(route('register-sessions.show', $session))->assertOk();
    $this->actingAs($manager)
        ->post(route('register-sessions.close', $session), ['breakdown' => ['1000' => 1]])
        ->assertSessionHasNoErrors();

    expect($session->fresh()->closed_by)->toBe($manager->id);
});

it('cannot close a session twice', function () {
    $session = openSession($this->cashier, $this->warehouse);
    $this->service->close($session, $this->cashier, []);

    $this->actingAs($this->cashier)
        ->post(route('register-sessions.close', $session), ['breakdown' => []])
        ->assertSessionHasErrors(['session' => 'This register session is already closed.']);
});
