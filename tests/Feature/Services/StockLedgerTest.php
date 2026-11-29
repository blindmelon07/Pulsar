<?php

use App\Enums\StockMovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockLedger;

beforeEach(function () {
    $this->ledger = app(StockLedger::class);
    $this->warehouse = Warehouse::factory()->create();
    $this->product = Product::factory()->create(['name' => 'Cola 1L']);
});

it('adds inbound quantities and records the running balance', function () {
    $user = User::factory()->create();

    $this->ledger->record($this->warehouse, $this->product, StockMovementType::OpeningBalance, 10);
    $movement = $this->ledger->record($this->warehouse, $this->product, StockMovementType::AdjustmentIn, '2.5', 'Found in back room', $user, unitCost: 12.5);

    expect($this->ledger->onHand($this->warehouse, $this->product))->toBe('12.500')
        ->and($movement->quantity)->toBe('2.500')
        ->and($movement->balance_after)->toBe('12.500')
        ->and($movement->user_id)->toBe($user->id)
        ->and($movement->notes)->toBe('Found in back room')
        ->and($movement->unit_cost)->toBe('12.50');
});

it('stores outbound movements as negative quantities', function () {
    $this->ledger->record($this->warehouse, $this->product, StockMovementType::OpeningBalance, 10);

    $movement = $this->ledger->record($this->warehouse, $this->product, StockMovementType::AdjustmentOut, 4);

    expect($movement->quantity)->toBe('-4.000')
        ->and($movement->balance_after)->toBe('6.000')
        ->and($this->ledger->onHand($this->warehouse, $this->product))->toBe('6.000');
});

it('refuses to take stock below zero and leaves the balance untouched', function () {
    $this->ledger->record($this->warehouse, $this->product, StockMovementType::OpeningBalance, 3);

    expect(fn () => $this->ledger->record($this->warehouse, $this->product, StockMovementType::Sale, 5))
        ->toThrow(InsufficientStockException::class, 'Not enough stock for Cola 1L: 3.000 on hand, 5.000 requested.');

    expect($this->ledger->onHand($this->warehouse, $this->product))->toBe('3.000')
        ->and(StockMovement::query()->count())->toBe(1);
});

it('keeps balances separate per warehouse', function () {
    $van = Warehouse::factory()->van()->create();

    $this->ledger->record($this->warehouse, $this->product, StockMovementType::OpeningBalance, 50);
    $this->ledger->record($van, $this->product, StockMovementType::TransferIn, 8);

    expect($this->ledger->onHand($this->warehouse, $this->product))->toBe('50.000')
        ->and($this->ledger->onHand($van, $this->product))->toBe('8.000');
});

it('applies a count variance in the direction given', function () {
    $this->ledger->record($this->warehouse, $this->product, StockMovementType::OpeningBalance, 20);

    $this->ledger->record($this->warehouse, $this->product, StockMovementType::CountVariance, -3);

    expect($this->ledger->onHand($this->warehouse, $this->product))->toBe('17.000');
});

it('links the movement to the document that caused it', function () {
    $reference = User::factory()->create();

    $movement = $this->ledger->record($this->warehouse, $this->product, StockMovementType::AdjustmentIn, 1, reference: $reference);

    expect($movement->reference_type)->toBe($reference->getMorphClass())
        ->and($movement->reference_id)->toBe($reference->id);
});

it('rejects a non-positive quantity for a typed movement', function (int|string $quantity) {
    $this->ledger->record($this->warehouse, $this->product, StockMovementType::AdjustmentIn, $quantity);
})->throws(InvalidArgumentException::class, 'Quantity must be greater than zero.')->with([0, -5, '0.000']);

it('rejects a zero count variance', function () {
    $this->ledger->record($this->warehouse, $this->product, StockMovementType::CountVariance, 0);
})->throws(InvalidArgumentException::class, 'A count variance cannot be zero.');
