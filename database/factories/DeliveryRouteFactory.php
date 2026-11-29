<?php

namespace Database\Factories;

use App\Models\DeliveryRoute;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DeliveryRoute>
 */
class DeliveryRouteFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('RT-##'),
            'name' => fake()->city().' loop',
            'territory_id' => null,
            'visit_days' => [1, 4],
            'is_active' => true,
        ];
    }
}
