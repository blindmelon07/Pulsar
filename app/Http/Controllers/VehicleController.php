<?php

namespace App\Http\Controllers;

use App\Enums\VehicleType;
use App\Models\Vehicle;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class VehicleController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('vehicles/index', [
            'vehicles' => Vehicle::query()->with('warehouse:id,name,vehicle_id')->orderBy('name')->get()->map(fn (Vehicle $vehicle): array => [
                'id' => $vehicle->id,
                'plate_number' => $vehicle->plate_number,
                'name' => $vehicle->name,
                'type' => $vehicle->type->value,
                'type_label' => $vehicle->type->label(),
                'capacity_kg' => $vehicle->capacity_kg,
                'is_active' => $vehicle->is_active,
                'warehouse' => $vehicle->warehouse?->name,
            ]),
            'types' => VehicleType::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Vehicle::query()->create($this->validated($request, null));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Vehicle added.']);

        return back();
    }

    public function update(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $vehicle->update($this->validated($request, $vehicle));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Vehicle updated.']);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Vehicle $vehicle): array
    {
        return $request->validate([
            'plate_number' => ['required', 'string', 'max:16', Rule::unique('vehicles')->ignore($vehicle)],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(VehicleType::class)],
            'capacity_kg' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['boolean'],
        ]);
    }
}
