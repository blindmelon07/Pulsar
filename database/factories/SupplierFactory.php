<?php

namespace Database\Factories;

use App\Models\Supplier;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Supplier>
 */
class SupplierFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => fake()->unique()->bothify('S-#####'),
            'name' => fake()->company(),
            'contact_person' => fake()->name(),
            'phone' => fake()->numerify('09#########'),
            'email' => fake()->optional()->companyEmail(),
            'address' => fake()->address(),
            'tin' => fake()->optional()->numerify('###-###-###-000'),
            'payment_terms_days' => fake()->randomElement([0, 15, 30, 60]),
            'notes' => null,
            'is_active' => true,
        ];
    }
}
