<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\DeliveryRoute;
use App\Models\RouteStop;
use App\Models\Territory;
use App\Services\RoutePlanner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class DeliveryRouteController extends Controller
{
    public function __construct(private RoutePlanner $planner) {}

    public function index(): Response
    {
        return Inertia::render('routes/index', [
            'routes' => DeliveryRoute::query()
                ->with('territory:id,name')
                ->withCount('stops')
                ->orderBy('code')
                ->get()
                ->map(fn (DeliveryRoute $route): array => [
                    'id' => $route->id,
                    'code' => $route->code,
                    'name' => $route->name,
                    'territory' => $route->territory?->name,
                    'visit_days' => $route->visit_days,
                    'stops_count' => (int) $route->getAttribute('stops_count'),
                    'is_active' => $route->is_active,
                ]),
            'territories' => Territory::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $route = DeliveryRoute::query()->create($this->validated($request, null));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Route created. Add its stops.']);

        return redirect()->route('delivery-routes.show', $route);
    }

    public function show(DeliveryRoute $deliveryRoute): Response
    {
        $deliveryRoute->load(['territory:id,name', 'stops.customer:id,code,name,address,latitude,longitude,area_id', 'stops.customer.area:id,name']);
        $customers = $deliveryRoute->stops->map(fn (RouteStop $stop): Customer => $stop->customer)->all();

        return Inertia::render('routes/show', [
            'route' => [
                ...$deliveryRoute->only(['id', 'code', 'name', 'territory_id', 'visit_days', 'notes', 'is_active']),
                'territory' => $deliveryRoute->territory?->name,
            ],
            'stops' => $deliveryRoute->stops->map(fn (RouteStop $stop): array => [
                'customer_id' => $stop->customer_id,
                'code' => $stop->customer->code,
                'name' => $stop->customer->name,
                'address' => $stop->customer->address,
                'area' => $stop->customer->area?->name,
                'latitude' => $stop->customer->latitude !== null ? (float) $stop->customer->latitude : null,
                'longitude' => $stop->customer->longitude !== null ? (float) $stop->customer->longitude : null,
            ]),
            'distanceKm' => $this->planner->distance(array_values(array_filter($customers, fn (Customer $customer): bool => $customer->latitude !== null))),
            'territories' => Territory::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function update(Request $request, DeliveryRoute $deliveryRoute): RedirectResponse
    {
        $deliveryRoute->update($this->validated($request, $deliveryRoute));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Route updated.']);

        return back();
    }

    public function updateStops(Request $request, DeliveryRoute $deliveryRoute): RedirectResponse
    {
        $validated = $request->validate([
            'customer_ids' => ['present', 'array', 'max:300'],
            'customer_ids.*' => ['integer', Rule::exists('customers', 'id')->whereNull('deleted_at')],
        ]);

        /** @var list<int> $customerIds */
        $customerIds = array_values(array_map('intval', $validated['customer_ids']));
        $this->planner->setStops($deliveryRoute, $customerIds);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Stops saved.']);

        return back();
    }

    public function optimize(DeliveryRoute $deliveryRoute): RedirectResponse
    {
        $distance = $this->planner->optimize($deliveryRoute);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Stops reordered by distance: about {$distance} km in a straight line."]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?DeliveryRoute $route): array
    {
        return $request->validate([
            'code' => ['required', 'string', 'max:32', Rule::unique('routes')->ignore($route)],
            'name' => ['required', 'string', 'max:255'],
            'territory_id' => ['nullable', 'integer', Rule::exists('territories', 'id')],
            'visit_days' => ['present', 'array'],
            'visit_days.*' => ['integer', 'between:1,7', 'distinct'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'is_active' => ['boolean'],
        ]);
    }
}
