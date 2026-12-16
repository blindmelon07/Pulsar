<?php

namespace App\Services;

use App\Models\ModifierOption;
use App\Models\Product;
use App\Models\RecipeItem;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;

/**
 * Works out which ingredients a sold line uses up: its product's recipe plus any ingredients of the chosen modifiers.
 *
 * @phpstan-import-type PricedLine from CartPricing
 *
 * @phpstan-type Ingredient array{product: Product, quantity: float}
 */
class RecipeService
{
    /**
     * Ingredients per line, in the same order as the lines. Quantities are for the whole line, in base units.
     *
     * @param  list<PricedLine>  $lines
     * @return list<list<Ingredient>>
     */
    public function ingredientsFor(array $lines): array
    {
        (new Collection(array_column($lines, 'product')))->loadMissing('recipeItems.ingredient');

        $optionIds = [];

        foreach ($lines as $line) {
            array_push($optionIds, ...array_column($line['modifiers'] ?? [], 'option_id'));
        }

        $options = ModifierOption::query()
            ->whereNotNull('ingredient_id')
            ->with('ingredient')
            ->findMany(array_unique($optionIds))
            ->keyBy('id');

        return array_map(function (array $line) use ($options): array {
            $ingredients = [];
            $add = function (Product $product, float $quantity) use (&$ingredients): void {
                $ingredients[$product->id] ??= ['product' => $product, 'quantity' => 0.0];
                $ingredients[$product->id]['quantity'] += $quantity;
            };

            foreach ($line['product']->recipeItems as $recipeItem) {
                $add($recipeItem->ingredient, (float) $recipeItem->quantity * (float) $line['base_quantity']);
            }

            foreach ($line['modifiers'] ?? [] as $modifier) {
                $option = $options->get($modifier['option_id']);

                if ($option?->ingredient !== null) {
                    $add($option->ingredient, (float) $option->ingredient_quantity * (float) $line['quantity']);
                }
            }

            // Stock is kept to three decimals; a trace amount that rounds to nothing is not deducted.
            $rounded = array_map(fn (array $row): array => [...$row, 'quantity' => round($row['quantity'], 3)], $ingredients);

            return array_values(array_filter($rounded, fn (array $row): bool => $row['quantity'] > 0));
        }, $lines);
    }

    /**
     * Cost in centavos of a list of ingredients.
     *
     * @param  list<Ingredient>  $ingredients
     */
    public function costCents(array $ingredients): int
    {
        return (int) round(array_sum(array_map(
            fn (array $row): float => Money::toCents($row['product']->cost) * $row['quantity'],
            $ingredients,
        )));
    }

    /**
     * What one base unit of the product costs to make. Needs recipeItems.ingredient loaded; null without a recipe.
     */
    public function unitCost(Product $product): ?string
    {
        if ($product->recipeItems->isEmpty()) {
            return null;
        }

        return Money::fromCents($this->costCents(array_values($product->recipeItems
            ->map(fn (RecipeItem $item): array => ['product' => $item->ingredient, 'quantity' => (float) $item->quantity])
            ->all())));
    }
}
