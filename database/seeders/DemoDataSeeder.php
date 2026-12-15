<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\Agent;
use App\Models\CashRegister;
use App\Models\Category;
use App\Models\Customer;
use App\Models\DeliveryRoute;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Supplier;
use App\Models\Territory;
use App\Models\Unit;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\Warehouse;
use App\Services\RoutePlanner;
use App\Services\StockLedger;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Sample catalog, parties, warehouses, opening stock and staff logins. Runs locally after DatabaseSeeder, or on a
 * live business with `php artisan tenants:seed --tenants=<id> --class=DemoDataSeeder --force`: it uses the
 * business's first admin, adds starter data only if missing, and refuses a business that already has products.
 * Outside local development the demo staff logins get one random password, printed once.
 */
class DemoDataSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(StockLedger $ledger, RoutePlanner $planner): void
    {
        if (Product::query()->exists()) {
            $this->command?->warn('This business already has products, so no demo data was added.');

            return;
        }

        $admin = User::role(Role::Admin->value)->orderBy('id')->firstOrFail();
        $staffPassword = app()->isLocal() ? 'password' : Str::password(16, symbols: false);

        foreach ([Role::Manager, Role::Cashier, Role::Warehouse, Role::Agent] as $role) {
            User::factory()
                ->create(['name' => ucfirst($role->value).' User', 'email' => "{$role->value}@pulsar.test", 'password' => $staffPassword])
                ->assignRole($role->value);
        }

        if (! Unit::query()->exists()) {
            $this->call(StarterDataSeeder::class);
        }

        $units = Unit::query()->get()->keyBy('abbreviation');

        $categories = collect(['Beverages', 'Snacks', 'Canned Goods', 'Personal Care', 'Household'])
            ->map(fn (string $name) => Category::query()->create(['name' => $name]));

        $main = Warehouse::query()->where('code', 'WH-MAIN')->firstOrFail();
        $branch = Warehouse::factory()->create(['code' => 'WH-BR1', 'name' => 'Branch 1', 'type' => WarehouseType::Branch]);
        $vehicle = Vehicle::factory()->create(['plate_number' => 'NAB-1234', 'name' => 'L300 delivery van']);
        $van = Warehouse::factory()->van()->create(['code' => 'VAN-01', 'name' => 'Van 01', 'vehicle_id' => $vehicle->id]);

        CashRegister::factory()->create(['code' => 'REG-02', 'name' => 'Counter 2', 'warehouse_id' => $main->id]);
        CashRegister::factory()->create(['code' => 'REG-BR1', 'name' => 'Branch 1 Counter', 'warehouse_id' => $branch->id]);

        foreach (range(1, 30) as $index) {
            $product = Product::factory()->create([
                'sku' => sprintf('PRD-%04d', $index),
                'category_id' => $categories->random()->id,
                'unit_id' => $units['pc']->id,
                'reorder_level' => 20,
            ]);

            if ($index % 3 === 0) {
                ProductUnit::factory()->create([
                    'product_id' => $product->id,
                    'unit_id' => $units['cs']->id,
                    'conversion_factor' => 24,
                    'price' => round((float) $product->price * 24 * 0.95, 2),
                ]);
            }

            $ledger->record($main, $product, StockMovementType::OpeningBalance, fake()->numberBetween(1, 300), 'Demo opening stock', $admin, unitCost: $product->cost);
            $ledger->record($branch, $product, StockMovementType::OpeningBalance, fake()->numberBetween(5, 80), 'Demo opening stock', $admin, unitCost: $product->cost);

            if ($index <= 10) {
                $ledger->record($van, $product, StockMovementType::OpeningBalance, 24, 'Demo van stock', $admin, unitCost: $product->cost);
            }
        }

        $territory = Territory::query()->create(['name' => 'Metro North', 'description' => 'Quezon City and Caloocan']);
        $areas = collect(['Cubao', 'Fairview', 'Novaliches'])->map(fn (string $name) => $territory->areas()->create(['name' => $name]));

        $customers = Customer::factory(25)->create();
        $customers->each(fn (Customer $customer) => $customer->update(['area_id' => $areas->random()->id]));

        $agentUser = User::query()->where('email', 'agent@pulsar.test')->firstOrFail();
        Agent::factory()->create([
            'user_id' => $agentUser->id, 'code' => 'AG-001', 'is_sales_agent' => true, 'is_collector' => true,
            'territory_id' => $territory->id, 'van_warehouse_id' => $van->id, 'commission_rate' => 2.5,
        ]);

        $driverUser = User::factory()->create(['name' => 'Driver User', 'email' => 'driver@pulsar.test', 'password' => $staffPassword])->assignRole(Role::Agent->value);
        Agent::factory()->driver()->create(['user_id' => $driverUser->id, 'code' => 'DR-001', 'territory_id' => $territory->id]);

        $route = DeliveryRoute::factory()->create(['code' => 'RT-01', 'name' => 'Metro North loop', 'territory_id' => $territory->id, 'visit_days' => [1, 4]]);
        $planner->setStops($route, array_values($customers->take(8)->map(fn (Customer $customer): int => $customer->id)->all()));
        $planner->optimize($route);
        Supplier::factory(8)->create();

        $this->command?->info("Demo staff logins (manager, cashier, warehouse, agent, driver @pulsar.test) use the password: {$staffPassword}");
    }
}
