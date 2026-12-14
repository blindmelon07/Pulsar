<?php

namespace Database\Seeders;

use App\Enums\WarehouseType;
use App\Models\CashRegister;
use App\Models\ExpenseCategory;
use App\Models\Unit;
use App\Models\Warehouse;
use Illuminate\Database\Seeder;

/**
 * The minimum a new business needs to start selling: common units, a main warehouse with one counter, and the
 * usual expense categories. Run for every new sign-up and before the local demo data.
 */
class StarterDataSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        foreach ([
            'pc' => 'Piece', 'box' => 'Box', 'cs' => 'Case', 'pack' => 'Pack', 'kg' => 'Kilogram',
        ] as $abbreviation => $name) {
            Unit::query()->create(['name' => $name, 'abbreviation' => $abbreviation]);
        }

        $main = Warehouse::query()->create([
            'code' => 'WH-MAIN', 'name' => 'Main Warehouse', 'type' => WarehouseType::Main, 'is_active' => true,
        ]);

        CashRegister::query()->create(['code' => 'REG-01', 'name' => 'Counter 1', 'warehouse_id' => $main->id, 'is_active' => true]);

        foreach ([
            'Rent' => 'Operating', 'Electricity' => 'Utilities', 'Water' => 'Utilities', 'Internet and phone' => 'Utilities',
            'Fuel' => 'Selling and delivery', 'Delivery van maintenance' => 'Selling and delivery', 'Office supplies' => 'Administrative',
            'Salaries' => 'Salaries and benefits', 'Business permits' => 'Taxes and licenses', 'Meals and snacks' => 'Miscellaneous',
        ] as $name => $group) {
            ExpenseCategory::query()->create(['name' => $name, 'report_group' => $group]);
        }
    }
}
