<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Enums\StockMovementType;
use App\Enums\WarehouseType;
use App\Models\Category;
use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Supplier;
use App\Models\Unit;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockLedger;
use Illuminate\Database\Seeder;

/**
 * Sample catalog, parties, warehouses and opening stock for local development.
 */
class DemoDataSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(StockLedger $ledger): void
    {
        $admin = User::query()->where('email', 'admin@pulsar.test')->firstOrFail();

        foreach ([Role::Manager, Role::Cashier, Role::Warehouse, Role::Agent] as $role) {
            User::factory()
                ->create(['name' => ucfirst($role->value).' User', 'email' => "{$role->value}@pulsar.test"])
                ->assignRole($role->value);
        }

        $units = collect([
            ['name' => 'Piece', 'abbreviation' => 'pc'],
            ['name' => 'Box', 'abbreviation' => 'box'],
            ['name' => 'Case', 'abbreviation' => 'cs'],
            ['name' => 'Pack', 'abbreviation' => 'pack'],
            ['name' => 'Kilogram', 'abbreviation' => 'kg'],
        ])->mapWithKeys(fn (array $unit) => [$unit['abbreviation'] => Unit::query()->create($unit)]);

        $categories = collect(['Beverages', 'Snacks', 'Canned Goods', 'Personal Care', 'Household'])
            ->map(fn (string $name) => Category::query()->create(['name' => $name]));

        $main = Warehouse::factory()->create(['code' => 'WH-MAIN', 'name' => 'Main Warehouse', 'type' => WarehouseType::Main]);
        $branch = Warehouse::factory()->create(['code' => 'WH-BR1', 'name' => 'Branch 1', 'type' => WarehouseType::Branch]);
        Warehouse::factory()->van()->create(['code' => 'VAN-01', 'name' => 'Van 01']);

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

            $ledger->record($main, $product, StockMovementType::OpeningBalance, fake()->numberBetween(0, 300), 'Demo opening stock', $admin, unitCost: $product->cost);
            $ledger->record($branch, $product, StockMovementType::OpeningBalance, fake()->numberBetween(5, 80), 'Demo opening stock', $admin, unitCost: $product->cost);
        }

        Customer::factory(25)->create();
        Supplier::factory(8)->create();
    }
}
