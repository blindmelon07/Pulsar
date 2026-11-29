<?php

namespace Database\Factories;

use App\Enums\StockMovementType;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<StockMovement>
 */
class StockMovementFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $quantity = fake()->numberBetween(1, 100);

        return [
            'warehouse_id' => Warehouse::factory(),
            'product_id' => Product::factory(),
            'type' => StockMovementType::AdjustmentIn,
            'quantity' => $quantity,
            'balance_after' => $quantity,
            'unit_cost' => null,
            'notes' => null,
            'user_id' => null,
        ];
    }
}
