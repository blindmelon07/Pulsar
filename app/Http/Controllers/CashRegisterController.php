<?php

namespace App\Http\Controllers;

use App\Http\Requests\CashRegisterRequest;
use App\Models\CashRegister;
use App\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class CashRegisterController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('registers/index', [
            'registers' => CashRegister::query()
                ->with(['warehouse:id,name', 'openSession.opener:id,name'])
                ->orderBy('name')
                ->get()
                ->map(fn (CashRegister $register): array => [
                    'id' => $register->id,
                    'code' => $register->code,
                    'name' => $register->name,
                    'warehouse_id' => $register->warehouse_id,
                    'warehouse' => $register->warehouse->name,
                    'is_active' => $register->is_active,
                    'open_session' => $register->openSession ? [
                        'id' => $register->openSession->id,
                        'cashier' => $register->openSession->opener->name,
                        'opened_at' => $register->openSession->opened_at->toIso8601String(),
                    ] : null,
                ]),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(CashRegisterRequest $request): RedirectResponse
    {
        CashRegister::query()->create($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Register created.']);

        return back();
    }

    public function update(CashRegisterRequest $request, CashRegister $register): RedirectResponse
    {
        $register->update($request->validated());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Register updated.']);

        return back();
    }
}
