<?php

use App\Enums\Role;
use App\Models\Expense;
use App\Models\ExpenseCategory;
use App\Models\MaintenanceSchedule;
use App\Models\Vehicle;
use App\Models\VehicleServiceLog;

beforeEach(function () {
    $this->manager = userWithRole(Role::Manager);
    $this->vehicle = Vehicle::factory()->create(['odometer_km' => 12000]);
    $this->category = ExpenseCategory::factory()->create(['name' => 'Vehicle maintenance', 'report_group' => 'Selling and delivery']);
});

it('records a scheduled service, posts it as an expense and moves the schedule and odometer forward', function () {
    $schedule = MaintenanceSchedule::factory()->create(['vehicle_id' => $this->vehicle->id, 'last_done_km' => 7000, 'last_done_on' => now()->subDays(100)->toDateString()]);
    expect($schedule->dueStatus($this->vehicle->odometer_km))->toBe('overdue');

    $this->actingAs($this->manager)->post(route('vehicles.services.store', $this->vehicle), [
        'maintenance_schedule_id' => $schedule->id, 'service_date' => now()->toDateString(), 'odometer_km' => 12500,
        'description' => 'Oil and filter', 'vendor' => 'Petron Service', 'cost' => '2500',
        'post_expense' => true, 'expense_category_id' => $this->category->id, 'method' => 'cash',
    ])->assertSessionHasNoErrors();

    $log = VehicleServiceLog::query()->sole();
    $schedule->refresh();
    expect($log->expense->amount)->toBe('2500.00')
        ->and($log->expense->description)->toBe("{$this->vehicle->plate_number} service: Oil and filter")
        ->and($schedule->last_done_km)->toBe(12500)
        ->and($schedule->dueStatus(12500))->toBe('ok')
        ->and($this->vehicle->fresh()->odometer_km)->toBe(12500);

    $this->actingAs($this->manager)->delete(route('vehicle-services.destroy', $log))->assertSessionHasNoErrors();

    expect(Expense::query()->count())->toBe(0)
        ->and($schedule->fresh()->last_done_km)->toBeNull();
});

it('flags maintenance coming due and documents about to expire', function () {
    MaintenanceSchedule::factory()->create(['vehicle_id' => $this->vehicle->id, 'name' => 'Tire rotation', 'interval_km' => 10000, 'interval_days' => null, 'last_done_km' => 2300]);
    $this->vehicle->update(['registration_expires_on' => now()->addDays(5)->toDateString(), 'insurance_expires_on' => now()->addYear()->toDateString()]);

    $this->actingAs($this->manager)->get(route('vehicles.show', $this->vehicle))
        ->assertInertia(fn ($page) => $page->component('vehicles/show')
            ->has('alerts', 2)
            ->where('alerts.0.label', 'Tire rotation')
            ->where('alerts.0.status', 'due_soon')
            ->where('alerts.0.detail', 'Due at 12,300 km')
            ->where('alerts.1.label', 'Registration')
            ->where('alerts.1.status', 'due_soon'));
});

it('logs fill-ups, works out fuel economy and rejects an odometer reading that goes backwards', function () {
    $fill = fn (int $odometer, string $liters) => $this->actingAs($this->manager)->post(route('vehicles.fuel.store', $this->vehicle), [
        'fuel_date' => now()->toDateString(), 'odometer_km' => $odometer, 'liters' => $liters, 'amount' => '2000', 'post_expense' => false,
    ]);

    $fill(12000, '30')->assertSessionHasNoErrors();
    $fill(12400, '40')->assertSessionHasNoErrors();
    $fill(12300, '10')->assertSessionHasErrors(['odometer_km' => "The odometer must be above the last fill-up's reading (12,400 km)."]);

    $this->actingAs($this->manager)->get(route('vehicles.show', $this->vehicle))
        ->assertInertia(fn ($page) => $page->has('fuelLogs', 2)
            ->where('fuelLogs.0.distance_km', 400)
            ->where('fuelLogs.0.km_per_liter', 10)
            ->where('fuelLogs.1.km_per_liter', null)
            ->where('costs.fuel_year', '4000.00'));

    expect(Expense::query()->count())->toBe(0);
});

it('requires an interval on a maintenance item', function () {
    $this->actingAs($this->manager)->post(route('vehicles.schedules.store', $this->vehicle), ['name' => 'Check brakes'])
        ->assertSessionHasErrors(['interval_km' => 'Set a distance or a time interval.']);

    $this->actingAs($this->manager)->post(route('vehicles.schedules.store', $this->vehicle), ['name' => 'Check brakes', 'interval_days' => 180])
        ->assertSessionHasNoErrors();

    expect($this->vehicle->maintenanceSchedules()->sole()->dueStatus(0))->toBe('never');
});
