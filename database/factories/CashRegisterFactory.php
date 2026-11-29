<?php

namespace Database\Factories;

use App\Models\CashRegister;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CashRegister>
 */
class CashRegisterFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('REG-##'),
            'name' => 'Counter '.fake()->unique()->numberBetween(1, 99),
            'warehouse_id' => Warehouse::factory(),
            'is_active' => true,
        ];
    }
}
