<?php

use App\Enums\Role;
use App\Enums\StockCountStatus;
use App\Enums\StockMovementType;
use App\Enums\TransferStatus;
use App\Models\Customer;
use App\Models\DeliveryRoute;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\RoutePlanner;
use App\Services\StockCountService;
use App\Services\StockLedger;
use App\Services\StockTransferService;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->user = userWithRole(Role::Manager);
    $this->ledger = app(StockLedger::class);
});

describe('route planning', function () {
    it('orders stops by nearest neighbour from the first stop, leaving unmapped customers last', function () {
        $route = DeliveryRoute::factory()->create();
        $start = Customer::factory()->create(['latitude' => 14.5500, 'longitude' => 121.0000]);
        $far = Customer::factory()->create(['latitude' => 14.6500, 'longitude' => 121.0000]);
        $near = Customer::factory()->create(['latitude' => 14.5600, 'longitude' => 121.0000]);
        $middle = Customer::factory()->create(['latitude' => 14.6000, 'longitude' => 121.0000]);
        $unmapped = Customer::factory()->create(['latitude' => null, 'longitude' => null]);
        $planner = app(RoutePlanner::class);
        $planner->setStops($route, [$start->id, $unmapped->id, $far->id, $near->id, $middle->id]);

        $distance = $planner->optimize($route);

        expect($route->stops()->pluck('customer_id')->all())->toBe([$start->id, $near->id, $middle->id, $far->id, $unmapped->id])
            ->and($distance)->toBeGreaterThan(11.0)->toBeLessThan(11.2);
    });

    it('refuses the same customer twice on a route', function () {
        $customer = Customer::factory()->create();

        app(RoutePlanner::class)->setStops(DeliveryRoute::factory()->create(), [$customer->id, $customer->id]);
    })->throws(ValidationException::class, 'A customer can only appear once on a route.');
});

describe('stock transfers', function () {
    beforeEach(function () {
        $this->main = Warehouse::factory()->create();
        $this->van = Warehouse::factory()->van()->create();
        $this->product = stockedProduct($this->main, 50);
        $this->service = app(StockTransferService::class);
    });

    it('takes stock out on dispatch and brings what arrived in on receipt', function () {
        $transfer = $this->service->save(null, ['from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->van->id, 'notes' => null, 'items' => [['product_id' => $this->product->id, 'quantity' => '20']]], $this->user);

        $this->service->dispatch($transfer, $this->user);
        expect($this->ledger->onHand($this->main, $this->product))->toBe('30.000')
            ->and($this->ledger->onHand($this->van, $this->product))->toBe('0.000')
            ->and($transfer->fresh()->status)->toBe(TransferStatus::InTransit);

        $item = $transfer->items()->sole();
        $this->service->receive($transfer->fresh(), [$item->id => '18'], $this->user);

        expect($this->ledger->onHand($this->van, $this->product))->toBe('18.000')
            ->and($item->fresh()->received_quantity)->toBe('18.000')
            ->and($transfer->fresh()->status)->toBe(TransferStatus::Received);
    });

    it('refuses to dispatch more than the source has', function () {
        $transfer = $this->service->save(null, ['from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->van->id, 'notes' => null, 'items' => [['product_id' => $this->product->id, 'quantity' => '60']]], $this->user);

        expect(fn () => $this->service->dispatch($transfer, $this->user))->toThrow(ValidationException::class);
        expect($this->ledger->onHand($this->main, $this->product))->toBe('50.000');
    });

    it('refuses a transfer to the same warehouse', function () {
        $this->service->save(null, ['from_warehouse_id' => $this->main->id, 'to_warehouse_id' => $this->main->id, 'notes' => null, 'items' => [['product_id' => $this->product->id, 'quantity' => '1']]], $this->user);
    })->throws(ValidationException::class, 'Choose a different destination warehouse.');
});

describe('cycle counts', function () {
    beforeEach(function () {
        $this->warehouse = Warehouse::factory()->create();
        $this->soap = stockedProduct($this->warehouse, 40);
        $this->rice = stockedProduct($this->warehouse, 10);
        $this->service = app(StockCountService::class);
    });

    it('freezes system quantities and posts variances on approval', function () {
        $count = $this->service->start($this->warehouse, [], null, $this->user);
        $items = $count->items()->get()->keyBy('product_id');

        $this->ledger->record($this->warehouse, $this->soap, StockMovementType::Sale, 5);
        $this->service->record($count, [$items[$this->soap->id]->id => '37', $items[$this->rice->id]->id => '10']);
        $this->service->submit($count);
        $this->service->approve($count->fresh(), $this->user, 'OK');

        // counted 37 vs frozen 40 → -3, applied to the 35 now on hand
        expect($this->ledger->onHand($this->warehouse, $this->soap))->toBe('32.000')
            ->and($this->ledger->onHand($this->warehouse, $this->rice))->toBe('10.000')
            ->and($count->fresh()->status)->toBe(StockCountStatus::Approved);
    });

    it('will not submit until every item is counted', function () {
        $count = $this->service->start($this->warehouse, [$this->soap->id, $this->rice->id], null, $this->user);
        $this->service->record($count, [$count->items()->first()->id => '1']);

        $this->service->submit($count);
    })->throws(ValidationException::class, 'Enter a counted quantity for every item before submitting (0 if none were found).');

    it('allows only one open count per warehouse', function () {
        $this->service->start($this->warehouse, [], null, $this->user);

        $this->service->start($this->warehouse, [], null, $this->user);
    })->throws(ValidationException::class, 'already has a count in progress');

    it('leaves stock alone when a count is rejected', function () {
        $count = $this->service->start($this->warehouse, [$this->soap->id], null, $this->user);
        $this->service->record($count, [$count->items()->sole()->id => '0']);
        $this->service->submit($count);
        $this->service->reject($count->fresh(), $this->user, 'Recount aisle 3');

        expect($this->ledger->onHand($this->warehouse, $this->soap))->toBe('40.000');
    });
});

it('counts products that have no stock record as zero on hand', function () {
    $warehouse = Warehouse::factory()->create();
    $new = Product::factory()->create();

    $count = app(StockCountService::class)->start($warehouse, [$new->id], null, $this->user);

    expect($count->items()->sole()->system_quantity)->toBe('0.000');
});
