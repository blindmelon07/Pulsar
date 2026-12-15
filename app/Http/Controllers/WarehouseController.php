<?php

namespace App\Http\Controllers;

use App\Enums\WarehouseType;
use App\Http\Requests\WarehouseRequest;
use App\Models\Vehicle;
use App\Models\Warehouse;
use App\Services\PlanLimits;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class WarehouseController extends Controller
{
    public function index(): Response
    {
        $warehouses = Warehouse::query()
            ->withCount(['stocks as products_count' => fn ($query) => $query->where('quantity', '>', 0)])
            ->withSum('stocks as total_quantity', 'quantity')
            ->orderBy('type')
            ->orderBy('name')
            ->get()
            ->map(fn (Warehouse $warehouse): array => [
                'id' => $warehouse->id,
                'code' => $warehouse->code,
                'name' => $warehouse->name,
                'type' => $warehouse->type->value,
                'type_label' => $warehouse->type->label(),
                'address' => $warehouse->address,
                'is_active' => $warehouse->is_active,
                'products_count' => (int) $warehouse->getAttribute('products_count'),
                'total_quantity' => (float) $warehouse->getAttribute('total_quantity'),
            ]);

        return Inertia::render('warehouses/index', ['warehouses' => $warehouses]);
    }

    public function create(): Response
    {
        return Inertia::render('warehouses/form', [
            'warehouse' => null,
            'types' => WarehouseType::options(),
            'vehicles' => Vehicle::query()->where('is_active', true)->orderBy('plate_number')->get(['id', 'plate_number', 'name']),
        ]);
    }

    public function store(WarehouseRequest $request, PlanLimits $limits): RedirectResponse
    {
        if ($request->boolean('is_active', true) && $limits->reached(PlanLimits::WAREHOUSES)) {
            return $this->refuseOverLimit($limits);
        }

        $warehouse = Warehouse::query()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Warehouse {$warehouse->name} created."]);

        return redirect()->route('warehouses.index');
    }

    public function edit(Warehouse $warehouse): Response
    {
        return Inertia::render('warehouses/form', [
            'warehouse' => $warehouse,
            'types' => WarehouseType::options(),
            'vehicles' => Vehicle::query()->where('is_active', true)->orderBy('plate_number')->get(['id', 'plate_number', 'name']),
        ]);
    }

    public function update(WarehouseRequest $request, Warehouse $warehouse, PlanLimits $limits): RedirectResponse
    {
        if (! $warehouse->is_active && $request->boolean('is_active') && $limits->reached(PlanLimits::WAREHOUSES)) {
            return $this->refuseOverLimit($limits);
        }

        $warehouse->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Warehouse updated.']);

        return redirect()->route('warehouses.index');
    }

    private function refuseOverLimit(PlanLimits $limits): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $limits->reachedMessage(PlanLimits::WAREHOUSES)]);

        return back();
    }
}
