<?php

namespace App\Http\Controllers\Restaurant;

use App\Enums\KitchenStation;
use App\Http\Controllers\Controller;
use App\Http\Requests\RecipeRequest;
use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\RecipeItem;
use App\Services\RecipeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Restaurant setup of products: what is on the menu, where it is prepared, its recipe and its modifiers.
 */
class MenuController extends Controller
{
    public function __construct(private RecipeService $recipes) {}

    public function index(Request $request): Response
    {
        $filters = [
            'search' => $request->string('search')->trim()->value(),
            'category' => $request->integer('category') ?: null,
            'show' => $request->string('show')->value() ?: 'all',
        ];

        return Inertia::render('menu/index', [
            'products' => Product::query()
                ->where('is_active', true)
                ->with(['category:id,name', 'recipeItems.ingredient:id,cost,deleted_at', 'modifierGroups:id,name'])
                ->search($filters['search'])
                ->when($filters['category'], fn ($query, int $category) => $query->where('category_id', $category))
                ->when($filters['show'] !== 'all', fn ($query) => $query->where('show_on_menu', $filters['show'] === 'menu'))
                ->orderBy('name')
                ->paginate(30)
                ->withQueryString()
                ->through(fn (Product $product): array => [
                    'id' => $product->id,
                    'name' => $product->name,
                    'category' => $product->category?->name,
                    'price' => $product->price,
                    'cost' => $this->recipes->unitCost($product) ?? $product->cost,
                    'show_on_menu' => $product->show_on_menu,
                    'track_stock' => $product->track_stock,
                    'kitchen_station' => $product->kitchen_station?->value,
                    'ingredients_count' => $product->recipeItems->count(),
                    'modifier_groups' => $product->modifierGroups->pluck('name'),
                ]),
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'stations' => KitchenStation::options(),
            'filters' => $filters,
        ]);
    }

    public function update(Request $request, Product $product): RedirectResponse
    {
        $product->update($request->validate([
            'show_on_menu' => ['sometimes', 'boolean'],
            'track_stock' => ['sometimes', 'boolean'],
            'kitchen_station' => ['sometimes', 'nullable', Rule::enum(KitchenStation::class)],
        ]));

        return back();
    }

    public function editRecipe(Product $product): Response
    {
        $product->load(['unit:id,name,abbreviation', 'recipeItems', 'modifierGroups:id,name']);

        return Inertia::render('menu/recipe', [
            'product' => [
                'id' => $product->id,
                'name' => $product->name,
                'price' => $product->price,
                'unit' => $product->unit->name,
                'ingredients' => $product->recipeItems->map(fn (RecipeItem $item): array => [
                    'ingredient_id' => $item->ingredient_id,
                    'quantity' => (string) (float) $item->quantity,
                ]),
                'modifier_group_ids' => $product->modifierGroups->pluck('id'),
            ],
            'ingredients' => self::ingredientOptions($product),
            'modifierGroups' => ModifierGroup::query()->with('options:id,modifier_group_id,name')->orderBy('name')->get()
                ->map(fn (ModifierGroup $group): array => [
                    'id' => $group->id,
                    'name' => $group->name,
                    'options' => $group->options->pluck('name')->implode(', '),
                ]),
        ]);
    }

    public function updateRecipe(RecipeRequest $request, Product $product): RedirectResponse
    {
        DB::transaction(function () use ($request, $product): void {
            /** @var list<array{ingredient_id: int, quantity: string|float}> $ingredients */
            $ingredients = $request->validated('ingredients');
            $product->recipeItems()->whereNotIn('ingredient_id', array_column($ingredients, 'ingredient_id'))->get()
                ->each(fn (RecipeItem $item) => $item->delete());

            foreach ($ingredients as $ingredient) {
                $product->recipeItems()->updateOrCreate(['ingredient_id' => $ingredient['ingredient_id']], ['quantity' => $ingredient['quantity']]);
            }

            $product->modifierGroups()->sync((array) $request->validated('modifier_group_ids'));
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$product->name} saved."]);

        return back();
    }

    /**
     * Stocked products that can be an ingredient: those without a recipe of their own.
     *
     * @return Collection<int, array{id: int, name: string, unit: string, cost: string}>
     */
    public static function ingredientOptions(?Product $except = null): Collection
    {
        return Product::query()
            ->where('is_active', true)
            ->whereDoesntHave('recipeItems')
            ->when($except, fn ($query, Product $product) => $query->whereKeyNot($product->id))
            ->with('unit:id,abbreviation')
            ->orderBy('name')
            ->get(['id', 'name', 'unit_id', 'cost'])
            ->toBase()
            ->map(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'unit' => $product->unit->abbreviation,
                'cost' => $product->cost,
            ]);
    }
}
