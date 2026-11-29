<?php

namespace App\Http\Controllers;

use App\Models\Area;
use App\Models\Territory;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Territories and the areas inside them. Customers belong to an area; agents and routes to a territory.
 */
class TerritoryController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('territories/index', [
            'territories' => Territory::query()
                ->withCount('agents')
                ->with(['areas' => fn ($query) => $query->withCount('customers')->orderBy('name')])
                ->orderBy('name')
                ->get()
                ->map(fn (Territory $territory): array => [
                    'id' => $territory->id,
                    'name' => $territory->name,
                    'description' => $territory->description,
                    'agents_count' => (int) $territory->getAttribute('agents_count'),
                    'areas' => $territory->areas->map(fn (Area $area): array => [
                        'id' => $area->id,
                        'name' => $area->name,
                        'customers_count' => (int) $area->getAttribute('customers_count'),
                    ]),
                ]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Territory::query()->create($request->validate([
            'name' => ['required', 'string', 'max:255', 'unique:territories,name'],
            'description' => ['nullable', 'string', 'max:255'],
        ]));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Territory created.']);

        return back();
    }

    public function update(Request $request, Territory $territory): RedirectResponse
    {
        $territory->update($request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('territories')->ignore($territory)],
            'description' => ['nullable', 'string', 'max:255'],
        ]));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Territory updated.']);

        return back();
    }

    public function destroy(Territory $territory): RedirectResponse
    {
        $territory->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Territory deleted. Its customers are now without an area.']);

        return back();
    }

    public function storeArea(Request $request, Territory $territory): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255', Rule::unique('areas')->where('territory_id', $territory->id)],
        ]);
        $territory->areas()->create($validated);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Area added.']);

        return back();
    }

    public function destroyArea(Area $area): RedirectResponse
    {
        $area->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Area deleted.']);

        return back();
    }
}
