<?php

namespace App\Http\Requests;

use App\Models\Product;
use App\Models\RecipeItem;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class RecipeRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'ingredients' => ['present', 'array', 'max:100'],
            'ingredients.*.ingredient_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'ingredients.*.quantity' => ['required', 'numeric', 'min:0.001', 'max:999999'],
            'modifier_group_ids' => ['present', 'array'],
            'modifier_group_ids.*' => ['integer', 'distinct', Rule::exists('modifier_groups', 'id')],
        ];
    }

    /**
     * Recipes are one level deep: an ingredient is a stocked product, never something that has a recipe itself.
     *
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            /** @var list<array{ingredient_id: int|string}> $ingredients */
            $ingredients = $this->input('ingredients', []);

            if ($validator->errors()->isNotEmpty() || $ingredients === []) {
                return;
            }

            /** @var Product $product */
            $product = $this->route('product');
            $withRecipe = RecipeItem::query()->whereIn('product_id', array_column($ingredients, 'ingredient_id'))->pluck('product_id');

            foreach ($ingredients as $index => $ingredient) {
                $id = (int) $ingredient['ingredient_id'];

                if ($id === $product->id) {
                    $validator->errors()->add("ingredients.{$index}.ingredient_id", 'A product cannot be its own ingredient.');
                } elseif ($withRecipe->contains($id)) {
                    $validator->errors()->add("ingredients.{$index}.ingredient_id", 'This product has a recipe of its own. Add its ingredients instead.');
                }
            }

            if (RecipeItem::query()->where('ingredient_id', $product->id)->exists()) {
                $validator->errors()->add('ingredients', "{$product->name} is an ingredient of another product, so it cannot have a recipe.");
            }
        }];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['ingredients.*.ingredient_id' => 'ingredient', 'ingredients.*.quantity' => 'quantity'];
    }
}
