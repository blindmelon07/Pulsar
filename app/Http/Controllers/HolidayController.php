<?php

namespace App\Http\Controllers;

use App\Enums\HolidayType;
use App\Models\Holiday;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class HolidayController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate(['year' => ['nullable', 'integer', 'between:2000,2100']]);
        $year = (int) ($validated['year'] ?? now()->year);

        return Inertia::render('holidays/index', [
            'year' => $year,
            'holidays' => Holiday::query()->whereYear('date', $year)->orderBy('date')->get()->map(fn (Holiday $holiday): array => [
                'id' => $holiday->id,
                'date' => $holiday->date->toDateString(),
                'name' => $holiday->name,
                'type' => $holiday->type->value,
                'type_label' => $holiday->type->label(),
            ]),
            'types' => HolidayType::options(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        Holiday::query()->create($this->validated($request, null));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Holiday added.']);

        return back();
    }

    public function update(Request $request, Holiday $holiday): RedirectResponse
    {
        $holiday->update($this->validated($request, $holiday));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Holiday updated.']);

        return back();
    }

    public function destroy(Holiday $holiday): RedirectResponse
    {
        $holiday->delete();
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Holiday removed.']);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Holiday $holiday): array
    {
        return $request->validate([
            'date' => ['required', 'date', Rule::unique('holidays')->ignore($holiday)],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(HolidayType::class)],
        ], ['date.unique' => 'There is already a holiday on this date.']);
    }
}
