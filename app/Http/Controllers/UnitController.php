<?php

namespace App\Http\Controllers;

use App\Http\Requests\UnitRequest;
use App\Models\Unit;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class UnitController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('units/index', [
            'units' => Unit::query()->withCount(['products', 'productUnits'])->orderBy('name')->get(),
        ]);
    }

    public function store(UnitRequest $request): RedirectResponse
    {
        Unit::query()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Unit created.']);

        return back();
    }

    public function update(UnitRequest $request, Unit $unit): RedirectResponse
    {
        $unit->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Unit updated.']);

        return back();
    }

    public function destroy(Unit $unit): RedirectResponse
    {
        $inUse = $unit->products()->withTrashed()->exists() || $unit->productUnits()->exists();

        if ($inUse) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'This unit is used by products and cannot be deleted.']);

            return back();
        }

        $unit->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Unit deleted.']);

        return back();
    }
}
