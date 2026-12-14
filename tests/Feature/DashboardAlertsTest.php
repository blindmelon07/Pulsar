<?php

use App\Enums\Role;
use App\Models\Customer;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\MaintenanceSchedule;
use App\Models\Sale;
use App\Models\Vehicle;
use App\Models\Warehouse;
use App\Services\DashboardAlerts;
use App\Services\SaleService;
use Carbon\CarbonImmutable;

beforeEach(function () {
    $this->manager = userWithRole(Role::Manager);
});

/**
 * @param  list<array{key: string}>  $alerts
 * @return array<string, array<string, mixed>>
 */
function alertsByKey(array $alerts): array
{
    return collect($alerts)->keyBy('key')->all();
}

it('flags overdue receivables, pending leaves and vehicles needing service, most urgent first', function () {
    $warehouse = Warehouse::factory()->create();
    $product = stockedProduct($warehouse);
    $customer = Customer::factory()->create(['credit_limit' => 0]);
    app(SaleService::class)->create(['customer_id' => $customer->id, 'items' => [['product_id' => $product->id, 'quantity' => 3]]], $this->manager, $warehouse);
    Sale::query()->update(['due_date' => now()->subDays(5)->toDateString()]);

    LeaveRequest::factory()->create();
    MaintenanceSchedule::factory()->create(['vehicle_id' => Vehicle::factory()->create(['odometer_km' => 9000])->id, 'last_done_km' => 3000]);

    $alerts = app(DashboardAlerts::class)->for($this->manager);
    $byKey = alertsByKey($alerts);

    expect($alerts[0]['tone'])->toBe('red')
        ->and($byKey['overdue_receivables']['count'])->toBe(1)
        ->and($byKey['overdue_receivables']['detail'])->toBe('Total ₱300.00')
        ->and($byKey['overdue_receivables']['href'])->toBe('/reports/receivables')
        ->and($byKey['leaves']['count'])->toBe(1)
        ->and($byKey['fleet_overdue']['count'])->toBe(1)
        ->and($byKey)->not->toHaveKey('void_requests');
});

it('only shows alerts the user is allowed to act on', function () {
    LeaveRequest::factory()->create();

    $alerts = alertsByKey(app(DashboardAlerts::class)->for(userWithRole(Role::Cashier)));

    expect($alerts)->not->toHaveKey('leaves');
});

it('counts employees who should have clocked in by now', function () {
    // Monday Dec 14, 2026 at 9 AM: the 8 AM employee is late, the 10 AM one is not due yet, the third is on leave.
    $now = CarbonImmutable::parse('2026-12-14 09:00:00');
    Employee::factory()->create();
    Employee::factory()->create(['shift_start' => '10:00:00', 'shift_end' => '19:00:00']);
    LeaveRequest::factory()->approved()->create(['employee_id' => Employee::factory()->create()->id, 'starts_on' => '2026-12-14', 'ends_on' => '2026-12-14']);

    expect(alertsByKey(app(DashboardAlerts::class)->for($this->manager, $now))['not_clocked_in']['count'])->toBe(1);
});

it('loads the alerts on the dashboard as a deferred prop', function () {
    LeaveRequest::factory()->create();

    $this->actingAs($this->manager)->get(route('dashboard'))
        ->assertInertia(fn ($page) => $page->missing('alerts')->loadDeferredProps(fn ($reload) => $reload->where('alerts.0.key', 'leaves')));
});
