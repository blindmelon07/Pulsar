<?php

use App\Enums\DeliveryStatus;
use App\Enums\RefundMode;
use App\Enums\Role;
use App\Enums\TripStatus;
use App\Models\Agent;
use App\Models\Customer;
use App\Models\DeliveryRoute;
use App\Models\Sale;
use App\Models\Warehouse;
use App\Services\DeliveryService;
use App\Services\RoutePlanner;
use App\Services\SaleService;
use App\Services\StockLedger;
use App\Services\TripService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

const SIGNATURE = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

beforeEach(function () {
    Storage::fake('local');
    $this->manager = userWithRole(Role::Manager);
    $this->warehouse = Warehouse::factory()->create();
    $this->product = stockedProduct($this->warehouse, 100);
    $this->customer = Customer::factory()->create(['credit_limit' => 0, 'payment_terms_days' => 15]);
    $this->driver = Agent::factory()->driver()->create();
    $this->ledger = app(StockLedger::class);
    $this->trips = app(TripService::class);
    $this->deliveries = app(DeliveryService::class);
});

function chargedSale(int $quantity): Sale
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
function tripData(array $overrides = []): array
{
    $test = test();

    return [
        'route_id' => null,
        'trip_date' => now()->toDateString(),
        'vehicle_id' => null,
        'warehouse_id' => $test->warehouse->id,
        'driver_id' => $test->driver->id,
        'helper_id' => null,
        'sales_agent_id' => null,
        'notes' => null,
        ...$overrides,
    ];
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function proof(array $overrides = []): array
{
    return [
        'failed' => false,
        'failure_reason' => null,
        'received_by' => 'Aling Nena',
        'items' => [],
        'signature' => SIGNATURE,
        'photo' => null,
        'latitude' => '14.5547',
        'longitude' => '121.0244',
        'notes' => null,
        ...$overrides,
    ];
}

it('creates a delivery for what is left on the sale', function () {
    $sale = chargedSale(10);
    app(SaleService::class)->processReturn($sale, [['sale_item_id' => $sale->items()->value('id'), 'quantity' => 2]], RefundMode::Credit, 'Wrong item', $this->manager, null);

    $delivery = $this->deliveries->createFromSale($sale->fresh(), $this->manager);

    expect($delivery->number)->toBe('DR-000001')
        ->and($delivery->status)->toBe(DeliveryStatus::Pending)
        ->and($delivery->items()->sole()->quantity)->toBe('8.000');

    expect(fn () => $this->deliveries->createFromSale($sale->fresh(), $this->manager))->toThrow(ValidationException::class, 'already has a delivery in progress');
});

it('builds a trip from a route and adds stops for delivery customers', function () {
    $route = DeliveryRoute::factory()->create();
    $onRoute = Customer::factory()->create();
    app(RoutePlanner::class)->setStops($route, [$onRoute->id]);

    $trip = $this->trips->create(tripData(['route_id' => $route->id]), $this->manager);
    $delivery = $this->deliveries->createFromSale(chargedSale(3), $this->manager);
    $this->trips->addDeliveries($trip, [$delivery->id]);

    expect($trip->number)->toBe('TP-000001')
        ->and($trip->stops()->pluck('customer_id')->all())->toBe([$onRoute->id, $this->customer->id])
        ->and($delivery->fresh()->trip_id)->toBe($trip->id);
});

it('moves deliveries through picked, loaded and in transit with the trip', function () {
    $trip = $this->trips->create(tripData(), $this->manager);
    $delivery = $this->deliveries->createFromSale(chargedSale(3), $this->manager);
    $this->trips->addDeliveries($trip, [$delivery->id]);

    foreach ([DeliveryStatus::Picked, DeliveryStatus::Loaded, DeliveryStatus::InTransit] as $expected) {
        $this->trips->advance($trip->fresh(), $this->manager);
        expect($delivery->fresh()->status)->toBe($expected);
    }

    expect($trip->fresh()->status)->toBe(TripStatus::InProgress);
});

it('needs a driver before the trip leaves', function () {
    $trip = $this->trips->create(tripData(['driver_id' => null]), $this->manager);
    $this->trips->addDeliveries($trip, [$this->deliveries->createFromSale(chargedSale(1), $this->manager)->id]);
    $this->trips->advance($trip, $this->manager);
    $this->trips->advance($trip->fresh(), $this->manager);

    $this->trips->advance($trip->fresh(), $this->manager);
})->throws(ValidationException::class, 'Assign a driver before the trip leaves.');

it('records proof of delivery and returns the undelivered part when the trip completes', function () {
    $sale = chargedSale(10);
    $trip = $this->trips->create(tripData(), $this->manager);
    $delivery = $this->deliveries->createFromSale($sale, $this->manager);
    $this->trips->addDeliveries($trip, [$delivery->id]);
    foreach (range(1, 3) as $step) {
        $this->trips->advance($trip->fresh(), $this->manager);
    }

    $item = $delivery->items()->sole();
    $this->deliveries->complete($delivery->fresh(), proof(['items' => [$item->id => '7'], 'photo' => UploadedFile::fake()->image('door.jpg')]), $this->manager);

    $delivery->refresh();
    expect($delivery->status)->toBe(DeliveryStatus::PartiallyDelivered)
        ->and($delivery->received_by)->toBe('Aling Nena')
        ->and($delivery->latitude)->toBe('14.5547000')
        ->and($delivery->sale_return_id)->toBeNull();
    Storage::disk('local')->assertExists($delivery->signature_path);
    Storage::disk('local')->assertExists($delivery->photo_path);

    $this->trips->advance($trip->fresh(), $this->manager);

    $delivery->refresh();
    expect($trip->fresh()->status)->toBe(TripStatus::Completed)
        ->and($delivery->sale_return_id)->not->toBeNull()
        ->and($this->ledger->onHand($this->warehouse, $this->product))->toBe('93.000')
        ->and($sale->fresh()->balance)->toBe('700.00');
});

it('fails deliveries that were not attempted and returns all their goods', function () {
    $sale = chargedSale(4);
    $trip = $this->trips->create(tripData(), $this->manager);
    $delivery = $this->deliveries->createFromSale($sale, $this->manager);
    $this->trips->addDeliveries($trip, [$delivery->id]);
    foreach (range(1, 4) as $step) {
        $this->trips->advance($trip->fresh(), $this->manager);
    }

    $delivery->refresh();
    expect($delivery->status)->toBe(DeliveryStatus::Returned)
        ->and($delivery->failure_reason)->toBe('Not attempted on the trip')
        ->and($this->ledger->onHand($this->warehouse, $this->product))->toBe('100.000')
        ->and($sale->fresh()->balance)->toBe('0.00');
});

it('refunds cash for undelivered goods that were already paid for', function () {
    $sale = app(SaleService::class)->create([
        'customer_id' => $this->customer->id,
        'items' => [['product_id' => $this->product->id, 'quantity' => 2]],
        'payments' => [['method' => 'cash', 'amount' => '200']],
    ], $this->manager, $this->warehouse);
    $delivery = $this->deliveries->createFromSale($sale, $this->manager);

    $this->deliveries->complete($delivery, proof(['failed' => true, 'failure_reason' => 'Store closed', 'received_by' => null, 'signature' => null]), $this->manager);

    expect($delivery->fresh()->status)->toBe(DeliveryStatus::Returned)
        ->and($sale->fresh()->amount_paid)->toBe('0.00')
        ->and($sale->payments()->where('amount', '<', 0)->value('amount'))->toBe('-200.00');
});

it('requires a signature for a successful delivery and a reason for a failed one', function () {
    $delivery = $this->deliveries->createFromSale(chargedSale(1), $this->manager);

    expect(fn () => $this->deliveries->complete($delivery, proof(['signature' => null]), $this->manager))
        ->toThrow(ValidationException::class, 'Get the receiver\'s name and signature.');
    expect(fn () => $this->deliveries->complete($delivery, proof(['failed' => true]), $this->manager))
        ->toThrow(ValidationException::class, 'Say why the delivery failed.');
});

it('will not complete a delivery before its trip has left', function () {
    $trip = $this->trips->create(tripData(), $this->manager);
    $delivery = $this->deliveries->createFromSale(chargedSale(1), $this->manager);
    $this->trips->addDeliveries($trip, [$delivery->id]);

    $this->deliveries->complete($delivery->fresh(), proof(), $this->manager);
})->throws(ValidationException::class, 'Start the trip before completing its deliveries.');

it('releases deliveries when a trip is cancelled', function () {
    $trip = $this->trips->create(tripData(), $this->manager);
    $delivery = $this->deliveries->createFromSale(chargedSale(1), $this->manager);
    $this->trips->addDeliveries($trip, [$delivery->id]);
    $this->trips->advance($trip, $this->manager);

    $this->trips->cancel($trip->fresh());

    expect($delivery->fresh())->trip_id->toBeNull()->status->toBe(DeliveryStatus::Pending);
});
