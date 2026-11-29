<?php

namespace Database\Factories;

use App\Enums\VehicleType;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 */
class VehicleFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'plate_number' => strtoupper(fake()->unique()->bothify('???-####')),
            'name' => 'Delivery van '.fake()->numberBetween(1, 99),
            'type' => VehicleType::Van,
            'capacity_kg' => 1500,
            'is_active' => true,
        ];
    }
}
