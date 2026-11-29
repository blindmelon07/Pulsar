<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProductRequest;
use App\Models\Category;
use App\Models\Product;
use App\Models\SupplierProductPrice;
use App\Models\Unit;
use App\Models\Warehouse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ProductController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = [
            'search' => $request->string('search')->trim()->value(),
            'category' => $request->integer('category') ?: null,
            'status' => $request->string('status')->value() ?: 'active',
        ];

        $products = Product::query()
            ->with(['category:id,name', 'unit:id,abbreviation'])
            ->withSum('stocks as on_hand', 'quantity')
            ->search($filters['search'])
            ->when($filters['category'], fn ($query, int $category) => $query->where('category_id', $category))
            ->when($filters['status'] !== 'all', fn ($query) => $query->where('is_active', $filters['status'] === 'active'))
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString()
            ->through(fn (Product $product): array => [
                'id' => $product->id,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'name' => $product->name,
                'category' => $product->category?->name,
                'unit' => $product->unit->abbreviation,
                'cost' => $product->cost,
                'price' => $product->price,
                'on_hand' => (float) $product->getAttribute('on_hand'),
                'reorder_level' => (float) $product->reorder_level,
                'is_active' => $product->is_active,
            ]);

        return Inertia::render('products/index', [
            'products' => $products,
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('products/form', [
            'product' => null,
            ...$this->formOptions(),
        ]);
    }

    public function store(ProductRequest $request): RedirectResponse
    {
        $product = DB::transaction(function () use ($request): Product {
            $product = Product::query()->create(Arr::except($request->validated(), 'units'));
            $product->units()->createMany($request->validated('units', []));

            return $product;
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => "Product {$product->name} created."]);

        return redirect()->route('products.edit', $product);
    }

    public function edit(Product $product): Response
    {
        $product->load(['units:id,product_id,unit_id,conversion_factor,price,barcode']);

        $quantities = $product->stocks()->pluck('quantity', 'warehouse_id');

        $stocks = Warehouse::query()
            ->orderBy('name')
            ->get(['id', 'name', 'type'])
            ->map(fn (Warehouse $warehouse): array => [
                'warehouse' => $warehouse->name,
                'type' => $warehouse->type->label(),
                'quantity' => (float) ($quantities[$warehouse->id] ?? 0),
            ]);

        $baseUnit = (string) $product->unit()->value('abbreviation');
        $supplierPrices = $product->supplierPrices()
            ->with(['supplier:id,name', 'productUnit.unit:id,abbreviation'])
            ->orderBy('unit_cost')
            ->get()
            ->map(fn (SupplierProductPrice $price): array => [
                'id' => $price->id,
                'supplier' => $price->supplier->name,
                'unit' => $price->productUnit?->unit->abbreviation ?? $baseUnit,
                'unit_cost' => $price->unit_cost,
                'last_purchased_on' => $price->last_purchased_on->toDateString(),
            ]);

        return Inertia::render('products/form', [
            'product' => $product,
            'stocks' => $stocks,
            'supplierPrices' => $supplierPrices,
            ...$this->formOptions(),
        ]);
    }

    public function update(ProductRequest $request, Product $product): RedirectResponse
    {
        DB::transaction(function () use ($request, $product): void {
            $product->update(Arr::except($request->validated(), 'units'));
            $product->units()->delete();
            $product->units()->createMany($request->validated('units', []));
        });

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Product updated.']);

        return back();
    }

    public function destroy(Product $product): RedirectResponse
    {
        if ($product->stocks()->where('quantity', '>', 0)->exists()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'This product still has stock. Adjust it to zero or mark it inactive instead.']);

            return back();
        }

        $product->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Product deleted.']);

        return redirect()->route('products.index');
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'categories' => Category::query()->orderBy('name')->get(['id', 'name']),
            'units' => Unit::query()->orderBy('name')->get(['id', 'name', 'abbreviation']),
        ];
    }
}
