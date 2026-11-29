<?php

namespace App\Http\Controllers;

use App\Http\Requests\CustomerRequest;
use App\Models\Area;
use App\Models\Customer;
use App\Services\CodeGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class CustomerController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = [
            'search' => $request->string('search')->trim()->value(),
            'status' => $request->string('status')->value() ?: 'active',
        ];

        return Inertia::render('customers/index', [
            'customers' => Customer::query()
                ->search($filters['search'])
                ->when($filters['status'] !== 'all', fn ($query) => $query->where('is_active', $filters['status'] === 'active'))
                ->orderBy('name')
                ->paginate(20, ['id', 'code', 'name', 'contact_person', 'phone', 'payment_terms_days', 'credit_limit', 'latitude', 'longitude', 'is_active'])
                ->withQueryString(),
            'filters' => $filters,
        ]);
    }

    /**
     * @return list<array{id: int, name: string}>
     */
    private function areaOptions(): array
    {
        return array_values(Area::query()->with('territory:id,name')->get()
            ->map(fn (Area $area): array => ['id' => $area->id, 'name' => "{$area->territory->name} — {$area->name}"])
            ->sortBy('name')
            ->all());
    }

    public function create(): Response
    {
        return Inertia::render('customers/form', ['customer' => null, 'areas' => $this->areaOptions()]);
    }

    public function store(CustomerRequest $request, CodeGenerator $codes): RedirectResponse
    {
        $customer = Customer::query()->create([
            ...$request->validated(),
            'code' => $request->validated('code') ?: $codes->next(Customer::class, 'C-'),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Customer {$customer->name} created."]);

        return redirect()->route('customers.index');
    }

    public function edit(Customer $customer): Response
    {
        return Inertia::render('customers/form', ['customer' => $customer, 'areas' => $this->areaOptions()]);
    }

    public function update(CustomerRequest $request, Customer $customer): RedirectResponse
    {
        $customer->update([
            ...$request->validated(),
            'code' => $request->validated('code') ?: $customer->code,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Customer updated.']);

        return redirect()->route('customers.index');
    }

    public function destroy(Customer $customer): RedirectResponse
    {
        $customer->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Customer deleted.']);

        return redirect()->route('customers.index');
    }
}
