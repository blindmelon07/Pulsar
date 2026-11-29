<?php

namespace Database\Factories;

use App\Models\Agent;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Agent>
 */
class AgentFactory extends Factory
{
    /**
     * Define the model's default state: a sales agent who also collects.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'code' => fake()->unique()->bothify('AG-###'),
            'is_sales_agent' => true,
            'is_driver' => false,
            'is_collector' => true,
            'phone' => fake()->numerify('09#########'),
            'commission_rate' => 2,
            'is_active' => true,
        ];
    }

    public function driver(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_sales_agent' => false,
            'is_driver' => true,
            'is_collector' => true,
            'license_number' => fake()->bothify('N##-##-######'),
        ]);
    }
}
