<?php

namespace App\Http\Controllers;

use App\Http\Requests\SupplierRequest;
use App\Models\Supplier;
use App\Services\CodeGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class SupplierController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = [
            'search' => $request->string('search')->trim()->value(),
            'status' => $request->string('status')->value() ?: 'active',
        ];

        return Inertia::render('suppliers/index', [
            'suppliers' => Supplier::query()
                ->search($filters['search'])
                ->when($filters['status'] !== 'all', fn ($query) => $query->where('is_active', $filters['status'] === 'active'))
                ->orderBy('name')
                ->paginate(20, ['id', 'code', 'name', 'contact_person', 'phone', 'email', 'payment_terms_days', 'is_active'])
                ->withQueryString(),
            'filters' => $filters,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('suppliers/form', ['supplier' => null]);
    }

    public function store(SupplierRequest $request, CodeGenerator $codes): RedirectResponse
    {
        $supplier = Supplier::query()->create([
            ...$request->validated(),
            'code' => $request->validated('code') ?: $codes->next(Supplier::class, 'S-'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Supplier {$supplier->name} created."]);

        return redirect()->route('suppliers.index');
    }

    public function edit(Supplier $supplier): Response
    {
        return Inertia::render('suppliers/form', ['supplier' => $supplier]);
    }

    public function update(SupplierRequest $request, Supplier $supplier): RedirectResponse
    {
        $supplier->update([
            ...$request->validated(),
            'code' => $request->validated('code') ?: $supplier->code,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Supplier updated.']);

        return redirect()->route('suppliers.index');
    }

    public function destroy(Supplier $supplier): RedirectResponse
    {
        $supplier->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Supplier deleted.']);

        return redirect()->route('suppliers.index');
    }
}
