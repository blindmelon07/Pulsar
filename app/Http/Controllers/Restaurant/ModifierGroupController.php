<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Http\Requests\ModifierGroupRequest;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ModifierGroupController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('modifier-groups/index', [
            'groups' => ModifierGroup::query()
                ->with('options')
                ->withCount('products')
                ->orderBy('name')
                ->get()
                ->map(fn (ModifierGroup $group): array => [
                    'id' => $group->id,
                    'name' => $group->name,
                    'min_select' => $group->min_select,
                    'max_select' => $group->max_select,
                    'products_count' => $group->getAttribute('products_count'),
                    'options' => $group->options->map(fn (ModifierOption $option): array => [
                        'id' => $option->id,
                        'name' => $option->name,
                        'price' => $option->price,
                        'ingredient_id' => $option->ingredient_id,
                        'ingredient_quantity' => $option->ingredient_quantity === null ? null : (float) $option->ingredient_quantity,
                    ]),
                ]),
            'ingredients' => MenuController::ingredientOptions(),
        ]);
    }

    public function store(ModifierGroupRequest $request): RedirectResponse
    {
        DB::transaction(fn () => $this->save(new ModifierGroup, $request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Modifier group created.']);

        return back();
    }

    public function update(ModifierGroupRequest $request, ModifierGroup $modifierGroup): RedirectResponse
    {
        DB::transaction(fn () => $this->save($modifierGroup, $request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Modifier group updated.']);

        return back();
    }

    public function destroy(ModifierGroup $modifierGroup): RedirectResponse
    {
        $modifierGroup->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Modifier group deleted.']);

        return back();
    }

    /**
     * Save the group and its choices. Existing choices keep their id, because open orders refer to it.
     */
    private function save(ModifierGroup $group, ModifierGroupRequest $request): void
    {
        $group->fill(Arr::except($request->validated(), 'options'))->save();
        $existing = $group->options()->get()->keyBy('id');
        $kept = [];

        foreach (array_values((array) $request->validated('options')) as $position => $data) {
            $values = [
                'name' => $data['name'],
                'price' => $data['price'],
                'ingredient_id' => $data['ingredient_id'] ?? null,
                'ingredient_quantity' => empty($data['ingredient_id']) ? null : $data['ingredient_quantity'],
                'position' => $position,
            ];
            $option = $existing->get($data['id'] ?? 0);

            if ($option === null) {
                $option = $group->options()->create($values);
            } else {
                $option->update($values);
            }

            $kept[] = $option->id;
        }

        $existing->except($kept)->each(fn (ModifierOption $option) => $option->delete());
    }
}
