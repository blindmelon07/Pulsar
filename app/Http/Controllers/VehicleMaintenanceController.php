<?php

namespace App\Http\Controllers;

use App\Http\Requests\FuelLogRequest;
use App\Http\Requests\VehicleServiceRequest;
use App\Models\FuelLog;
use App\Models\MaintenanceSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleServiceLog;
use App\Services\FleetMaintenanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * Maintenance schedules, service logs and fuel logs on the vehicle page.
 */
class VehicleMaintenanceController extends Controller
{
    public function __construct(private FleetMaintenanceService $maintenance) {}

    public function storeSchedule(Request $request, Vehicle $vehicle): RedirectResponse
    {
        $vehicle->maintenanceSchedules()->create($this->validatedSchedule($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Maintenance item added.']);

        return back();
    }

    public function updateSchedule(Request $request, MaintenanceSchedule $schedule): RedirectResponse
    {
        $schedule->update($this->validatedSchedule($request));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Maintenance item updated.']);

        return back();
    }

    public function destroySchedule(MaintenanceSchedule $schedule): RedirectResponse
    {
        $schedule->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Maintenance item removed. Its service history is kept.']);

        return back();
    }

    public function storeService(VehicleServiceRequest $request, Vehicle $vehicle): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $log = $this->maintenance->recordService($vehicle, $request->serviceData(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => $log->expense_id ? 'Service recorded and posted as an expense.' : 'Service recorded.']);

        return back();
    }

    public function destroyService(VehicleServiceLog $log): RedirectResponse
    {
        $this->maintenance->deleteService($log);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Service record deleted.']);

        return back();
    }

    public function storeFuel(FuelLogRequest $request, Vehicle $vehicle): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $log = $this->maintenance->recordFuel($vehicle, $request->fuelData(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => $log->expense_id ? 'Fill-up recorded and posted as an expense.' : 'Fill-up recorded.']);

        return back();
    }

    public function destroyFuel(FuelLog $log): RedirectResponse
    {
        $this->maintenance->deleteFuel($log);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fill-up deleted.']);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validatedSchedule(Request $request): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'interval_km' => ['nullable', 'required_without:interval_days', 'integer', 'min:1', 'max:1000000'],
            'interval_days' => ['nullable', 'required_without:interval_km', 'integer', 'min:1', 'max:3650'],
            'last_done_on' => ['nullable', 'date', 'before_or_equal:today'],
            'last_done_km' => ['nullable', 'integer', 'min:0', 'max:9999999'],
            'is_active' => ['boolean'],
        ], [
            'interval_km.required_without' => 'Set a distance or a time interval.',
            'interval_days.required_without' => 'Set a distance or a time interval.',
        ]);
    }
}
