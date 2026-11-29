<?php

namespace Database\Factories;

use App\Enums\WarehouseType;
use App\Models\Warehouse;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Warehouse>
 */
class WarehouseFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('WH-###'),
            'name' => fake()->city().' Warehouse',
            'type' => WarehouseType::Main,
            'vehicle_id' => null,
            'address' => fake()->address(),
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the warehouse is a delivery van.
     */
    public function van(): static
    {
        return $this->state(fn (array $attributes) => [
            'type' => WarehouseType::Van,
            'name' => 'Van '.fake()->bothify('???-####'),
            'address' => null,
        ]);
    }
}
