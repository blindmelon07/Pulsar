<?php

use App\Enums\DeliveryStatus;
use App\Enums\Role;
use App\Models\Agent;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\DeliveryRoute;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\Trip;
use App\Models\Warehouse;
use App\Services\DeliveryService;
use App\Services\SaleService;
use App\Services\TripService;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
    $this->manager = userWithRole(Role::Manager);
    $this->warehouse = Warehouse::factory()->create();
    $this->product = stockedProduct($this->warehouse, 100);
    $this->customer = Customer::factory()->create(['credit_limit' => 0]);
});

function chargeTo(Customer $customer, int $quantity = 2): Sale
{
    $test = test();

    return app(SaleService::class)->create(['customer_id' => $customer->id, 'items' => [['product_id' => $test->product->id, 'quantity' => $quantity]]], $test->manager, $test->warehouse);
}

function fieldAgent(bool $driver = true): Agent
{
    $agent = $driver ? Agent::factory()->driver()->create() : Agent::factory()->create();
    $agent->user->assignRole(Role::Agent->value);

    return $agent;
}

function tripOnTheRoad(Agent $driver, Delivery $delivery): Trip
{
    $test = test();
    $trips = app(TripService::class);
    $trip = $trips->create([
        'route_id' => null, 'trip_date' => now()->toDateString(), 'vehicle_id' => null, 'warehouse_id' => $test->warehouse->id,
        'driver_id' => $driver->id, 'helper_id' => null, 'sales_agent_id' => null, 'notes' => null,
    ], $test->manager);
    $trips->addDeliveries($trip, [$delivery->id]);
    foreach (range(1, 3) as $step) {
        $trips->advance($trip->fresh(), $test->manager);
    }

    return $trip->fresh();
}

it('renders every distribution page for a manager', function (string $routeName, string $component) {
    $this->actingAs($this->manager)->get(route($routeName))->assertOk()->assertInertia(fn ($page) => $page->component($component));
})->with([
    ['vehicles.index', 'vehicles/index'],
    ['territories.index', 'territories/index'],
    ['agents.index', 'agents/index'],
    ['agents.create', 'agents/form'],
    ['delivery-routes.index', 'routes/index'],
    ['trips.index', 'trips/index'],
    ['deliveries.index', 'deliveries/index'],
    ['stock-transfers.index', 'stock-transfers/index'],
    ['stock-transfers.create', 'stock-transfers/form'],
    ['stock-counts.index', 'stock-counts/index'],
    ['remittances.index', 'remittances/index'],
    ['cheques.index', 'cheques/index'],
]);

it('creates a delivery from the sale page and shows it', function () {
    $sale = chargeTo($this->customer);

    $this->actingAs($this->manager)->post(route('sales.deliveries.store', $sale))->assertRedirect();

    $delivery = Delivery::query()->sole();
    $this->actingAs($this->manager)->get(route('deliveries.show', $delivery))->assertInertia(fn ($page) => $page->component('deliveries/show')->where('delivery.can_complete', true));
    $this->actingAs($this->manager)->get(route('sales.show', $sale))->assertInertia(fn ($page) => $page->where('can.deliver', false)->has('deliveries', 1));
});

it('renders a trip with its print documents', function () {
    $driver = fieldAgent();
    $route = DeliveryRoute::factory()->create();
    $trip = tripOnTheRoad($driver, app(DeliveryService::class)->createFromSale(chargeTo($this->customer, 3), $this->manager));

    $this->actingAs($this->manager)->get(route('delivery-routes.show', $route))->assertInertia(fn ($page) => $page->component('routes/show'));
    $this->actingAs($this->manager)->get(route('trips.show', $trip))->assertInertia(fn ($page) => $page->component('trips/show')->has('deliveries', 1)->has('stops', 1));
    $this->actingAs($this->manager)->get(route('trips.pick-list', $trip))->assertInertia(fn ($page) => $page->component('print/pick-list')->where('lines.0.quantity', 3));
    $this->actingAs($this->manager)->get(route('trips.loading-sheet', $trip))->assertInertia(fn ($page) => $page->component('print/loading-sheet')->has('stops.0.deliveries', 1));
    $this->actingAs($this->manager)->get(route('trips.collection-list', $trip))->assertInertia(fn ($page) => $page->component('print/collection-list')->has('stops', 1));
});

it('lets the driver complete a delivery in the field app with a signature', function () {
    $driver = fieldAgent();
    $delivery = app(DeliveryService::class)->createFromSale(chargeTo($this->customer), $this->manager);
    $trip = tripOnTheRoad($driver, $delivery);

    $this->actingAs($driver->user)->get(route('field.home'))->assertInertia(fn ($page) => $page->component('field/home')->has('trips', 1));
    $this->actingAs($driver->user)->get(route('field.trips.show', $trip))->assertInertia(fn ($page) => $page->component('field/trip')->where('stops.0.deliveries.0.is_open', true));

    $this->actingAs($driver->user)
        ->post(route('field.deliveries.complete', $delivery), [
            'failed' => false,
            'received_by' => 'Mang Jose',
            'signature' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==',
            'items' => [$delivery->items()->value('id') => 2],
            'latitude' => '14.6',
            'longitude' => '121.0',
        ])
        ->assertRedirect(route('field.trips.show', $trip));

    expect($delivery->fresh()->status)->toBe(DeliveryStatus::Delivered);
    $this->actingAs($this->manager)->get(route('deliveries.proof', ['delivery' => $delivery, 'type' => 'signature']))->assertOk();
});

it('keeps agents out of trips they are not crew on', function () {
    $driver = fieldAgent();
    $stranger = fieldAgent();
    $delivery = app(DeliveryService::class)->createFromSale(chargeTo($this->customer), $this->manager);
    $trip = tripOnTheRoad($driver, $delivery);

    $this->actingAs($stranger->user)->get(route('field.trips.show', $trip))->assertForbidden();
    $this->actingAs($stranger->user)->post(route('field.deliveries.complete', $delivery), ['failed' => true, 'failure_reason' => 'x'])->assertForbidden();
});

it('refuses the field app to users without an agent profile', function () {
    $user = userWithRole(Role::Agent);

    $this->actingAs($user)->get(route('field.home'))->assertForbidden();
});

it('records a field collection with an OR number and remits it to a cashier', function () {
    $collector = fieldAgent(driver: false);
    $sale = chargeTo($this->customer, 3);

    $this->actingAs($collector->user)->get(route('field.collect', $this->customer))->assertInertia(fn ($page) => $page->component('field/collect')->has('invoices', 1));
    $this->actingAs($collector->user)
        ->post(route('field.collect.store', $this->customer), [
            'method' => 'cash',
            'or_number' => 'OR-55',
            'allocations' => [['sale_id' => $sale->id, 'amount' => '250']],
        ])
        ->assertRedirect(route('field.home'));

    expect($sale->fresh()->balance)->toBe('50.00')
        ->and(Payment::query()->where('or_number', 'OR-55')->exists())->toBeTrue();

    $cashier = userWithRole(Role::Cashier);
    $this->actingAs($cashier)->get(route('remittances.index'))->assertInertia(fn ($page) => $page->has('agents', 1)->where('agents.0.pending.cash', '250.00'));
    $this->actingAs($cashier)->post(route('remittances.store'), ['agent_id' => $collector->id, 'cash_received' => '250'])->assertSessionHasNoErrors();

    expect(Payment::query()->where('or_number', 'OR-55')->value('remittance_id'))->not->toBeNull();
});

it('requires an OR number for field collections', function () {
    $collector = fieldAgent(driver: false);
    $sale = chargeTo($this->customer);

    $this->actingAs($collector->user)
        ->post(route('field.collect.store', $this->customer), ['method' => 'cash', 'allocations' => [['sale_id' => $sale->id, 'amount' => '10']]])
        ->assertSessionHasErrors(['or_number' => 'The official receipt (OR) number field is required.']);
});

it('sells from the agent\'s van and credits the agent', function () {
    $van = Warehouse::factory()->van()->create();
    $vanProduct = stockedProduct($van, 10);
    $agent = fieldAgent(driver: false);
    $agent->update(['van_warehouse_id' => $van->id]);

    $this->actingAs($agent->user)->get(route('field.van-sale'))->assertInertia(fn ($page) => $page->component('field/van-sale')->where('van.id', $van->id));
    $this->actingAs($agent->user)
        ->post(route('field.van-sale.store'), ['items' => [['product_id' => $vanProduct->id, 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => '500']]])
        ->assertSessionHasNoErrors();

    $sale = Sale::query()->latest('id')->firstOrFail();
    expect($sale->agent_id)->toBe($agent->id)
        ->and($sale->warehouse_id)->toBe($van->id)
        ->and($sale->register_session_id)->toBeNull();
});

it('forbids warehouse staff from fleet setup and remittances', function () {
    $warehouseUser = userWithRole(Role::Warehouse);

    $this->actingAs($warehouseUser)->get(route('agents.index'))->assertForbidden();
    $this->actingAs($warehouseUser)->get(route('remittances.index'))->assertForbidden();
    $this->actingAs($warehouseUser)->get(route('trips.index'))->assertOk();
});

it('saves route stops in the order given and suggests an order', function () {
    $route = DeliveryRoute::factory()->create();
    $customers = Customer::factory()->count(3)->sequence(
        ['latitude' => 14.50, 'longitude' => 121.0],
        ['latitude' => 14.70, 'longitude' => 121.0],
        ['latitude' => 14.55, 'longitude' => 121.0],
    )->create();

    $this->actingAs($this->manager)->put(route('delivery-routes.stops.update', $route), ['customer_ids' => $customers->pluck('id')->all()])->assertSessionHasNoErrors();
    $this->actingAs($this->manager)->post(route('delivery-routes.optimize', $route))->assertSessionHasNoErrors();

    expect($route->stops()->pluck('customer_id')->all())->toBe([$customers[0]->id, $customers[2]->id, $customers[1]->id]);
});
