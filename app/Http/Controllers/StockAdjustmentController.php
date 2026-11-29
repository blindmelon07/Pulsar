<?php

namespace App\Http\Controllers;

use App\Enums\StockMovementType;
use App\Exceptions\InsufficientStockException;
use App\Http\Requests\StockAdjustmentRequest;
use App\Models\Product;
use App\Models\Warehouse;
use App\Services\StockLedger;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Manual stock corrections: opening balances, adjustments in and out. All lines post together or not at all.
 */
class StockAdjustmentController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('stock/adjust', [
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'products' => Product::query()
                ->where('is_active', true)
                ->with('unit:id,abbreviation')
                ->orderBy('name')
                ->get(['id', 'sku', 'name', 'cost', 'unit_id'])
                ->map(fn (Product $product): array => [
                    'id' => $product->id,
                    'sku' => $product->sku,
                    'name' => $product->name,
                    'unit' => $product->unit->abbreviation,
                ]),
            'onHand' => $this->onHandMap(),
            'types' => StockMovementType::manualOptions(),
            'defaults' => [
                'warehouse_id' => $request->integer('warehouse') ?: null,
                'product_id' => $request->integer('product') ?: null,
            ],
        ]);
    }

    public function store(StockAdjustmentRequest $request, StockLedger $ledger): RedirectResponse
    {
        $warehouse = Warehouse::query()->findOrFail($request->integer('warehouse_id'));
        $type = StockMovementType::from($request->string('type')->value());
        /** @var list<array{product_id: int, quantity: string}> $items */
        $items = $request->validated('items');
        $products = Product::query()->findMany(array_column($items, 'product_id'))->keyBy('id');

        try {
            DB::transaction(function () use ($items, $products, $ledger, $warehouse, $type, $request): void {
                foreach ($items as $item) {
                    /** @var Product $product */
                    $product = $products[$item['product_id']];

                    $ledger->record(
                        $warehouse,
                        $product,
                        $type,
                        $item['quantity'],
                        $request->string('notes')->value(),
                        $request->user(),
                        unitCost: $product->cost,
                    );
                }
            });
        } catch (InsufficientStockException $exception) {
            throw ValidationException::withMessages(['items' => $exception->getMessage()]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => count($items).' stock line(s) posted to '.$warehouse->name.'.']);

        return redirect()->route('stock-movements.index', ['warehouse' => $warehouse->id]);
    }

    /**
     * On-hand quantities keyed "warehouseId:productId" so the form can show the current balance.
     *
     * @return array<string, float>
     */
    private function onHandMap(): array
    {
        return DB::table('warehouse_stocks')
            ->where('quantity', '!=', 0)
            ->get(['warehouse_id', 'product_id', 'quantity'])
            ->mapWithKeys(fn (object $row): array => ["{$row->warehouse_id}:{$row->product_id}" => (float) $row->quantity])
            ->all();
    }
}
