<?php

namespace App\Http\Controllers;

use App\Enums\DeliveryStatus;
use App\Enums\TripStatus;
use App\Models\Agent;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\DeliveryRoute;
use App\Models\Sale;
use App\Models\Trip;
use App\Models\TripStop;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warehouse;
use App\Services\CompanySettings;
use App\Services\TripService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class TripController extends Controller
{
    public function __construct(private TripService $trips) {}

    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'status' => ['nullable', Rule::enum(TripStatus::class)],
            'date' => ['nullable', 'date'],
        ]);

        return Inertia::render('trips/index', [
            'trips' => Trip::query()
                ->with(['route:id,code,name', 'vehicle:id,plate_number', 'driver.user:id,name'])
                ->withCount(['stops', 'deliveries'])
                ->when($validated['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
                ->when($validated['date'] ?? null, fn ($query, string $date) => $query->whereDate('trip_date', $date))
                ->latest('trip_date')
                ->latest('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (Trip $trip): array => [
                    'id' => $trip->id,
                    'number' => $trip->number,
                    'trip_date' => $trip->trip_date->toDateString(),
                    'route' => $trip->route ? "{$trip->route->code} {$trip->route->name}" : null,
                    'vehicle' => $trip->vehicle?->plate_number,
                    'driver' => $trip->driver?->user->name,
                    'stops_count' => (int) $trip->getAttribute('stops_count'),
                    'deliveries_count' => (int) $trip->getAttribute('deliveries_count'),
                    'status' => $trip->status->value,
                    'status_label' => $trip->status->label(),
                ]),
            'filters' => ['status' => $validated['status'] ?? null, 'date' => $validated['date'] ?? null],
            'statuses' => TripStatus::options(),
            ...$this->formOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $trip = $this->trips->create($this->validated($request), $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Trip {$trip->number} planned."]);

        return redirect()->route('trips.show', $trip);
    }

    public function show(Trip $trip): Response
    {
        $trip->load([
            'route:id,code,name', 'vehicle:id,plate_number,name', 'warehouse:id,name',
            'driver.user:id,name', 'helper.user:id,name', 'salesAgent.user:id,name',
            'stops.customer:id,code,name,address,phone,latitude,longitude',
            'deliveries.sale:id,number,amount_due,balance', 'deliveries.customer:id,name', 'deliveries.items',
        ]);

        return Inertia::render('trips/show', [
            'trip' => [
                ...$trip->only(['id', 'number', 'route_id', 'vehicle_id', 'warehouse_id', 'driver_id', 'helper_id', 'sales_agent_id', 'notes']),
                'trip_date' => $trip->trip_date->toDateString(),
                'status' => $trip->status->value,
                'status_label' => $trip->status->label(),
                'next_status_label' => $trip->status->next()?->label(),
                'is_editable' => $trip->status->isEditable(),
                'route' => $trip->route ? "{$trip->route->code} {$trip->route->name}" : null,
                'vehicle' => $trip->vehicle ? "{$trip->vehicle->plate_number} {$trip->vehicle->name}" : null,
                'warehouse' => $trip->warehouse->name,
                'driver' => $trip->driver?->user->name,
                'helper' => $trip->helper?->user->name,
                'sales_agent' => $trip->salesAgent?->user->name,
            ],
            'stops' => $trip->stops->map(fn (TripStop $stop): array => [
                'id' => $stop->id,
                'sequence' => $stop->sequence,
                'customer_id' => $stop->customer_id,
                'customer' => $stop->customer->name,
                'code' => $stop->customer->code,
                'address' => $stop->customer->address,
                'phone' => $stop->customer->phone,
                'latitude' => $stop->customer->latitude !== null ? (float) $stop->customer->latitude : null,
                'longitude' => $stop->customer->longitude !== null ? (float) $stop->customer->longitude : null,
                'status' => $stop->status->value,
                'status_label' => $stop->status->label(),
                'checked_in_at' => $stop->checked_in_at?->toIso8601String(),
                'notes' => $stop->notes,
            ]),
            'deliveries' => $trip->deliveries->map(fn (Delivery $delivery): array => $this->presentDelivery($delivery)),
            'pendingDeliveries' => $trip->status->isEditable() ? Delivery::query()
                ->whereNull('trip_id')
                ->where('status', DeliveryStatus::Pending)
                ->with(['customer:id,name', 'sale:id,number,amount_due'])
                ->latest('id')
                ->limit(100)
                ->get()
                ->map(fn (Delivery $delivery): array => [
                    'id' => $delivery->id,
                    'number' => $delivery->number,
                    'customer' => $delivery->customer->name,
                    'sale' => $delivery->sale->number,
                    'amount' => $delivery->sale->amount_due,
                ]) : [],
            ...$this->formOptions(),
        ]);
    }

    public function update(Request $request, Trip $trip): RedirectResponse
    {
        $this->trips->update($trip, $this->validated($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Trip updated.']);

        return back();
    }

    public function advance(Request $request, Trip $trip): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->trips->advance($trip, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Trip {$trip->number}: {$trip->status->label()}."]);

        return back();
    }

    public function cancel(Trip $trip): RedirectResponse
    {
        $this->trips->cancel($trip);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Trip {$trip->number} cancelled. Its deliveries are pending again."]);

        return back();
    }

    public function addDeliveries(Request $request, Trip $trip): RedirectResponse
    {
        $validated = $request->validate([
            'delivery_ids' => ['required', 'array', 'min:1'],
            'delivery_ids.*' => ['integer', Rule::exists('deliveries', 'id')],
        ]);

        $this->trips->addDeliveries($trip, array_values(array_map('intval', $validated['delivery_ids'])));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Deliveries added to the trip.']);

        return back();
    }

    public function removeDelivery(Trip $trip, Delivery $delivery): RedirectResponse
    {
        $this->trips->removeDelivery($trip, $delivery);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$delivery->number} taken off the trip."]);

        return back();
    }

    public function reorderStops(Request $request, Trip $trip): RedirectResponse
    {
        $validated = $request->validate(['stop_ids' => ['required', 'array'], 'stop_ids.*' => ['integer']]);
        $this->trips->reorderStops($trip, array_values(array_map('intval', $validated['stop_ids'])));

        return back();
    }

    /**
     * Products to pull from the warehouse for the whole trip, in base units.
     */
    public function pickList(Trip $trip): Response
    {
        $trip->load(['warehouse:id,name', 'vehicle:id,plate_number', 'driver.user:id,name', 'deliveries.items.saleItem.product:id,sku,name,unit_id', 'deliveries.items.saleItem.product.unit:id,abbreviation']);

        /** @var Collection<int, DeliveryItem> $items */
        $items = $trip->deliveries->flatMap(fn (Delivery $delivery) => $delivery->items);

        return Inertia::render('print/pick-list', [
            'trip' => $this->printHeader($trip),
            'lines' => $items
                ->groupBy(fn (DeliveryItem $item): int => $item->saleItem->product_id)
                ->map(function (Collection $group): array {
                    /** @var DeliveryItem $first */
                    $first = $group->first();

                    return [
                        'sku' => $first->saleItem->product->sku,
                        'name' => $first->saleItem->product->name,
                        'unit' => $first->saleItem->product->unit->abbreviation,
                        'quantity' => round($group->sum(fn (DeliveryItem $item): float => (float) $item->quantity * (float) $item->saleItem->conversion_factor), 3),
                    ];
                })
                ->sortBy('name')
                ->values(),
        ]);
    }

    /**
     * What goes to each stop, in stop order, for loading the vehicle and checking off at the door.
     */
    public function loadingSheet(Trip $trip): Response
    {
        $trip->load(['warehouse:id,name', 'vehicle:id,plate_number', 'driver.user:id,name', 'stops.customer:id,name,address,phone', 'deliveries.sale:id,number,balance', 'deliveries.items.saleItem.product:id,name']);
        $deliveriesByCustomer = $trip->deliveries->groupBy('customer_id');

        return Inertia::render('print/loading-sheet', [
            'trip' => $this->printHeader($trip),
            'stops' => $trip->stops->map(fn (TripStop $stop): array => [
                'sequence' => $stop->sequence,
                'customer' => $stop->customer->name,
                'address' => $stop->customer->address,
                'phone' => $stop->customer->phone,
                'deliveries' => ($deliveriesByCustomer[$stop->customer_id] ?? collect())->map(fn (Delivery $delivery): array => [
                    'number' => $delivery->number,
                    'sale' => $delivery->sale->number,
                    'balance' => $delivery->sale->balance,
                    'items' => $delivery->items->map(fn (DeliveryItem $item): array => [
                        'name' => $item->saleItem->product->name,
                        'quantity' => (float) $item->quantity,
                        'unit' => $item->saleItem->unit_name,
                    ])->values(),
                ])->values(),
            ]),
        ]);
    }

    /**
     * Unpaid invoices of every customer on the trip, for the collector.
     */
    public function collectionList(Trip $trip): Response
    {
        $trip->load(['warehouse:id,name', 'vehicle:id,plate_number', 'driver.user:id,name', 'stops.customer:id,name,address']);

        $invoices = Sale::query()->outstanding()
            ->whereIn('customer_id', $trip->stops->pluck('customer_id'))
            ->orderByRaw('COALESCE(due_date, sold_at)')
            ->get(['id', 'number', 'customer_id', 'sold_at', 'due_date', 'balance'])
            ->groupBy('customer_id');

        return Inertia::render('print/collection-list', [
            'trip' => $this->printHeader($trip),
            'stops' => $trip->stops
                ->filter(fn (TripStop $stop): bool => isset($invoices[$stop->customer_id]))
                ->map(fn (TripStop $stop): array => [
                    'sequence' => $stop->sequence,
                    'customer' => $stop->customer->name,
                    'address' => $stop->customer->address,
                    'invoices' => $invoices[$stop->customer_id]->map(fn (Sale $sale): array => [
                        'number' => $sale->number,
                        'sold_at' => $sale->sold_at->toDateString(),
                        'due_date' => $sale->due_date?->toDateString(),
                        'balance' => $sale->balance,
                    ])->values(),
                ])
                ->values(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentDelivery(Delivery $delivery): array
    {
        return [
            'id' => $delivery->id,
            'number' => $delivery->number,
            'customer_id' => $delivery->customer_id,
            'customer' => $delivery->customer->name,
            'sale_id' => $delivery->sale_id,
            'sale' => $delivery->sale->number,
            'amount' => $delivery->sale->amount_due,
            'balance' => $delivery->sale->balance,
            'items_count' => $delivery->items->count(),
            'status' => $delivery->status->value,
            'status_label' => $delivery->status->label(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function printHeader(Trip $trip): array
    {
        return [
            'number' => $trip->number,
            'trip_date' => $trip->trip_date->toDateString(),
            'warehouse' => $trip->warehouse->name,
            'vehicle' => $trip->vehicle?->plate_number,
            'driver' => $trip->driver?->user->name,
            'company' => app(CompanySettings::class)->all(),
        ];
    }

    /**
     * @return array{route_id: int|null, trip_date: string, vehicle_id: int|null, warehouse_id: int, driver_id: int|null, helper_id: int|null, sales_agent_id: int|null, notes: string|null}
     */
    private function validated(Request $request): array
    {
        $request->validate([
            'route_id' => ['nullable', 'integer', Rule::exists('routes', 'id')],
            'trip_date' => ['required', 'date'],
            'vehicle_id' => ['nullable', 'integer', Rule::exists('vehicles', 'id')->where('is_active', true)],
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'driver_id' => ['nullable', 'integer', Rule::exists('agents', 'id')->where('is_driver', true)->where('is_active', true)],
            'helper_id' => ['nullable', 'integer', Rule::exists('agents', 'id')->where('is_active', true), 'different:driver_id'],
            'sales_agent_id' => ['nullable', 'integer', Rule::exists('agents', 'id')->where('is_active', true)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ], ['driver_id.exists' => 'Choose an active agent who is a driver.']);

        $optionalId = fn (string $key): ?int => $request->filled($key) ? $request->integer($key) : null;

        return [
            'route_id' => $optionalId('route_id'),
            'trip_date' => $request->string('trip_date')->value(),
            'vehicle_id' => $optionalId('vehicle_id'),
            'warehouse_id' => $request->integer('warehouse_id'),
            'driver_id' => $optionalId('driver_id'),
            'helper_id' => $optionalId('helper_id'),
            'sales_agent_id' => $optionalId('sales_agent_id'),
            'notes' => $request->filled('notes') ? $request->string('notes')->value() : null,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        $agents = Agent::query()->where('is_active', true)->with('user:id,name')->get();

        return [
            'routes' => DeliveryRoute::query()->where('is_active', true)->orderBy('code')->get(['id', 'code', 'name', 'visit_days']),
            'vehicles' => Vehicle::query()->where('is_active', true)->orderBy('plate_number')->get(['id', 'plate_number', 'name']),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'agents' => $agents->map(fn (Agent $agent): array => [
                'id' => $agent->id,
                'name' => "{$agent->user->name} ({$agent->code})",
                'is_driver' => $agent->is_driver,
            ])->values(),
        ];
    }
}
