<?php

namespace Database\Factories;

use App\Models\Category;
use App\Models\Product;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $cost = fake()->randomFloat(2, 5, 900);

        return [
            'sku' => fake()->unique()->bothify('SKU-#####'),
            'barcode' => fake()->unique()->ean13(),
            'name' => ucwords(fake()->word().' '.fake()->word().' '.fake()->word()),
            'description' => fake()->optional()->sentence(),
            'category_id' => Category::factory(),
            'unit_id' => Unit::factory(),
            'cost' => $cost,
            'price' => round($cost * fake()->randomFloat(2, 1.1, 1.6), 2),
            'reorder_level' => fake()->numberBetween(0, 50),
            'is_active' => true,
        ];
    }

    /**
     * Indicate that the product is not sold anymore.
     */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'is_active' => false,
        ]);
    }
}
