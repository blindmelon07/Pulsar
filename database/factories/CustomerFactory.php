<?php

namespace Database\Factories;

use App\Models\Customer;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Customer>
 */
class CustomerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('C-#####'),
            'name' => fake()->company(),
            'contact_person' => fake()->name(),
            'phone' => fake()->numerify('09#########'),
            'email' => fake()->optional()->companyEmail(),
            'address' => fake()->address(),
            'tin' => fake()->optional()->numerify('###-###-###-000'),
            'payment_terms_days' => fake()->randomElement([0, 7, 15, 30]),
            'credit_limit' => fake()->randomElement([0, 10000, 25000, 50000]),
            'latitude' => fake()->latitude(13.5, 14.8),
            'longitude' => fake()->longitude(120.8, 121.3),
            'notes' => null,
            'is_active' => true,
        ];
    }
}
