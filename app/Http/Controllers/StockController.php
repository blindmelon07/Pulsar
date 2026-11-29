<?php

namespace App\Http\Controllers;

use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * On-hand stock levels per warehouse.
 */
class StockController extends Controller
{
    public function index(Request $request): Response
    {
        $filters = [
            'search' => $request->string('search')->trim()->value(),
            'warehouse' => $request->integer('warehouse') ?: null,
            'low' => $request->boolean('low'),
        ];

        $stocks = WarehouseStock::query()
            ->select('warehouse_stocks.*')
            ->join('products', 'products.id', '=', 'warehouse_stocks.product_id')
            ->whereNull('products.deleted_at')
            ->with(['product:id,sku,name,cost,reorder_level,unit_id', 'product.unit:id,abbreviation', 'warehouse:id,name,type'])
            ->when($filters['warehouse'], fn ($query, int $warehouse) => $query->where('warehouse_stocks.warehouse_id', $warehouse))
            ->when($filters['search'], fn ($query, string $search) => $query->where(
                fn ($query) => $query->where('products.name', 'like', "%{$search}%")->orWhere('products.sku', 'like', "%{$search}%"),
            ))
            ->when($filters['low'], fn ($query) => $query->whereColumn('warehouse_stocks.quantity', '<=', 'products.reorder_level'))
            ->orderBy('products.name')
            ->paginate(25)
            ->withQueryString()
            ->through(fn (WarehouseStock $stock): array => [
                'id' => $stock->id,
                'product_id' => $stock->product_id,
                'sku' => $stock->product->sku,
                'name' => $stock->product->name,
                'unit' => $stock->product->unit->abbreviation,
                'warehouse' => $stock->warehouse->name,
                'warehouse_id' => $stock->warehouse_id,
                'bin_location' => $stock->bin_location,
                'quantity' => (float) $stock->quantity,
                'reorder_level' => (float) $stock->product->reorder_level,
                'value' => round((float) $stock->quantity * (float) $stock->product->cost, 2),
            ]);

        return Inertia::render('stock/index', [
            'stocks' => $stocks,
            'warehouses' => Warehouse::query()->orderBy('name')->get(['id', 'name']),
            'filters' => $filters,
        ]);
    }
}
