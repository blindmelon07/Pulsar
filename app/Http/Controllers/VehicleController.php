<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\VehicleType;
use App\Models\Agent;
use App\Models\ExpenseCategory;
use App\Models\FuelLog;
use App\Models\MaintenanceSchedule;
use App\Models\Vehicle;
use App\Models\VehicleServiceLog;
use App\Services\FleetMaintenanceService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class VehicleController extends Controller
{
    public function __construct(private FleetMaintenanceService $maintenance) {}

    public function index(): Response
    {
        return Inertia::render('vehicles/index', [
            'vehicles' => Vehicle::query()->with(['warehouse:id,name,vehicle_id', 'maintenanceSchedules'])->orderBy('name')->get()->map(fn (Vehicle $vehicle): array => [
                'id' => $vehicle->id,
                'plate_number' => $vehicle->plate_number,
                'name' => $vehicle->name,
                'type' => $vehicle->type->value,
                'type_label' => $vehicle->type->label(),
                'capacity_kg' => $vehicle->capacity_kg,
                'odometer_km' => $vehicle->odometer_km,
                'registration_expires_on' => $vehicle->registration_expires_on?->toDateString(),
                'insurance_expires_on' => $vehicle->insurance_expires_on?->toDateString(),
                'is_active' => $vehicle->is_active,
                'warehouse' => $vehicle->warehouse?->name,
                'alerts' => $this->maintenance->alerts($vehicle),
            ]),
            'types' => VehicleType::options(),
        ]);
    }

    public function show(Vehicle $vehicle): Response
    {
        $vehicle->load(['maintenanceSchedules' => fn ($query) => $query->orderBy('name'), 'warehouse:id,name,vehicle_id']);

        $fuelLogs = $vehicle->fuelLogs()->with(['agent.user:id,name'])->orderByDesc('odometer_km')->limit(50)->get();
        $previousOdometer = FuelLog::query()->where('vehicle_id', $vehicle->id)->orderBy('odometer_km')->pluck('odometer_km');

        return Inertia::render('vehicles/show', [
            'vehicle' => [
                'id' => $vehicle->id,
                'plate_number' => $vehicle->plate_number,
                'name' => $vehicle->name,
                'type_label' => $vehicle->type->label(),
                'odometer_km' => $vehicle->odometer_km,
                'registration_expires_on' => $vehicle->registration_expires_on?->toDateString(),
                'insurance_expires_on' => $vehicle->insurance_expires_on?->toDateString(),
                'warehouse' => $vehicle->warehouse?->name,
                'is_active' => $vehicle->is_active,
            ],
            'alerts' => $this->maintenance->alerts($vehicle),
            'schedules' => $vehicle->maintenanceSchedules->map(fn (MaintenanceSchedule $schedule): array => [
                'id' => $schedule->id,
                'name' => $schedule->name,
                'interval_km' => $schedule->interval_km,
                'interval_days' => $schedule->interval_days,
                'last_done_on' => $schedule->last_done_on?->toDateString(),
                'last_done_km' => $schedule->last_done_km,
                'is_active' => $schedule->is_active,
                'status' => $schedule->dueStatus($vehicle->odometer_km),
                'due' => $this->maintenance->dueDetail($schedule),
            ]),
            'services' => $vehicle->serviceLogs()->with(['schedule:id,name', 'expense:id,number', 'user:id,name'])
                ->latest('service_date')->latest('id')->limit(50)->get()
                ->map(fn (VehicleServiceLog $log): array => [
                    'id' => $log->id,
                    'service_date' => $log->service_date->toDateString(),
                    'odometer_km' => $log->odometer_km,
                    'description' => $log->description,
                    'schedule' => $log->schedule?->name,
                    'vendor' => $log->vendor,
                    'cost' => $log->cost,
                    'expense' => $log->expense?->number,
                    'notes' => $log->notes,
                    'user' => $log->user->name,
                ]),
            'fuelLogs' => $fuelLogs->map(function (FuelLog $log) use ($previousOdometer): array {
                $previous = $previousOdometer->filter(fn (int $odometer): bool => $odometer < $log->odometer_km)->last();
                $distance = $previous !== null ? $log->odometer_km - $previous : null;

                return [
                    'id' => $log->id,
                    'fuel_date' => $log->fuel_date->toDateString(),
                    'odometer_km' => $log->odometer_km,
                    'distance_km' => $distance,
                    'liters' => $log->liters,
                    'amount' => $log->amount,
                    'km_per_liter' => $distance !== null && (float) $log->liters > 0 ? round($distance / (float) $log->liters, 2) : null,
                    'station' => $log->station,
                    'driver' => $log->agent?->user->name,
                ];
            }),
            'costs' => $this->costSummary($vehicle),
            'agents' => Agent::query()->where('is_active', true)->where('is_driver', true)->with('user:id,name')->get()
                ->map(fn (Agent $agent): array => ['id' => $agent->id, 'name' => "{$agent->code} {$agent->user->name}"]),
            'expenseCategories' => ExpenseCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'paymentMethods' => PaymentMethod::options(),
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
     * Service and fuel spending this year and all time.
     *
     * @return array{service_year: string, fuel_year: string, service_total: string, fuel_total: string, liters_year: string}
     */
    private function costSummary(Vehicle $vehicle): array
    {
        $year = now()->year;

        return [
            'service_year' => Money::fromCents(Money::toCents($vehicle->serviceLogs()->whereYear('service_date', $year)->sum('cost'))),
            'fuel_year' => Money::fromCents(Money::toCents($vehicle->fuelLogs()->whereYear('fuel_date', $year)->sum('amount'))),
            'service_total' => Money::fromCents(Money::toCents($vehicle->serviceLogs()->sum('cost'))),
            'fuel_total' => Money::fromCents(Money::toCents($vehicle->fuelLogs()->sum('amount'))),
            'liters_year' => Money::fromCents(Money::toCents($vehicle->fuelLogs()->whereYear('fuel_date', $year)->sum('liters'))),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Vehicle $vehicle): array
    {
        $data = $request->validate([
            'plate_number' => ['required', 'string', 'max:16', Rule::unique('vehicles')->ignore($vehicle)],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(VehicleType::class)],
            'capacity_kg' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'odometer_km' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'registration_expires_on' => ['nullable', 'date'],
            'insurance_expires_on' => ['nullable', 'date'],
            'is_active' => ['boolean'],
        ]);
        $data['odometer_km'] ??= $vehicle?->odometer_km ?? 0;

        return $data;
    }
}
