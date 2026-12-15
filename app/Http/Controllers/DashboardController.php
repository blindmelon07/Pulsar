<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\Supplier;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use App\Services\DashboardAlerts;
use App\Services\SetupChecklist;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardAlerts $alerts, SetupChecklist $checklist): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('dashboard', [
            'stats' => [
                'products' => Product::query()->where('is_active', true)->count(),
                'customers' => Customer::query()->where('is_active', true)->count(),
                'suppliers' => Supplier::query()->where('is_active', true)->count(),
                'warehouses' => Warehouse::query()->where('is_active', true)->count(),
                'stockValue' => (float) WarehouseStock::query()
                    ->join('products', 'products.id', '=', 'warehouse_stocks.product_id')
                    ->sum(DB::raw('warehouse_stocks.quantity * products.cost')),
            ],
            'setup' => $checklist->for($user),
            'alerts' => Inertia::defer(fn () => $alerts->for($user)),
            'lowStock' => Inertia::defer(fn () => $this->lowStockProducts()),
            'recentMovements' => Inertia::defer(fn () => StockMovement::query()
                ->with(['product:id,name,sku', 'warehouse:id,name', 'user:id,name'])
                ->latest('id')
                ->limit(8)
                ->get()
                ->map(fn (StockMovement $movement): array => [
                    'id' => $movement->id,
                    'type' => $movement->type->label(),
                    'quantity' => $movement->quantity,
                    'product' => $movement->product->name,
                    'warehouse' => $movement->warehouse->name,
                    'user' => $movement->user?->name,
                    'created_at' => $movement->created_at?->toIso8601String(),
                ])),
        ]);
    }

    /**
     * Active products whose total on-hand across all warehouses is at or below the reorder level.
     *
     * @return list<array{id: int, sku: string, name: string, on_hand: float, reorder_level: float}>
     */
    private function lowStockProducts(): array
    {
        return array_values(Product::query()
            ->where('is_active', true)
            ->where('reorder_level', '>', 0)
            ->withSum('stocks as on_hand', 'quantity')
            ->get(['id', 'sku', 'name', 'reorder_level'])
            ->filter(fn (Product $product): bool => (float) $product->getAttribute('on_hand') <= (float) $product->reorder_level)
            ->sortBy(fn (Product $product): float => (float) $product->getAttribute('on_hand'))
            ->take(10)
            ->map(fn (Product $product): array => [
                'id' => $product->id,
                'sku' => $product->sku,
                'name' => $product->name,
                'on_hand' => (float) $product->getAttribute('on_hand'),
                'reorder_level' => (float) $product->reorder_level,
            ])
            ->all());
    }
}
