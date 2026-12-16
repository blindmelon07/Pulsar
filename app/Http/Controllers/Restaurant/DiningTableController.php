<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Http\Requests\DiningTableRequest;
use App\Models\DiningTable;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class DiningTableController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('dining-tables/index', [
            'tables' => DiningTable::query()->orderBy('area')->orderBy('name')->get(['id', 'name', 'area', 'seats', 'is_active']),
        ]);
    }

    public function store(DiningTableRequest $request): RedirectResponse
    {
        DiningTable::query()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Table added.']);

        return back();
    }

    public function update(DiningTableRequest $request, DiningTable $diningTable): RedirectResponse
    {
        $diningTable->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Table updated.']);

        return back();
    }

    public function destroy(DiningTable $diningTable): RedirectResponse
    {
        if ($diningTable->orders()->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'This table has past orders. Mark it inactive instead.']);

            return back();
        }

        $diningTable->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Table deleted.']);

        return back();
    }
}
