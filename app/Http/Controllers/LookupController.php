<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Small JSON search endpoints used by the POS and quotation screens while typing.
 */
class LookupController extends Controller
{
    /**
     * Active products matching a name, SKU or exact barcode (of the product or one of its selling units).
     * With ?warehouse=, each result carries its on-hand quantity there.
     */
    public function products(Request $request): JsonResponse
    {
        $search = $request->string('search')->trim()->value();
        $warehouseId = $request->integer('warehouse') ?: null;

        if ($search === '') {
            return response()->json([]);
        }

        $unitBarcodeProductId = ProductUnit::query()->where('barcode', $search)->value('product_id');

        $products = Product::query()
            ->where('is_active', true)
            ->with(['unit:id,abbreviation', 'units.unit:id,abbreviation'])
            ->withExists('recipeItems')
            ->when($warehouseId, fn (Builder $query, int $warehouseId) => $query->withSum(
                ['stocks as on_hand' => fn (Builder $query) => $query->where('warehouse_id', $warehouseId)],
                'quantity',
            ))
            ->where(fn (Builder $query) => $query
                ->search($search)
                ->when($unitBarcodeProductId, fn (Builder $query, int $id) => $query->orWhere('id', $id)))
            ->orderByRaw('CASE WHEN barcode = ? OR sku = ? THEN 0 ELSE 1 END', [$search, $search])
            ->orderBy('name')
            ->limit(20)
            ->get();

        return response()->json($products->map(fn (Product $product): array => [
            'id' => $product->id,
            'sku' => $product->sku,
            'barcode' => $product->barcode,
            'name' => $product->name,
            'price' => $product->price,
            'unit' => $product->unit->abbreviation,
            'on_hand' => $warehouseId && $product->track_stock && ! $product->getAttribute('recipe_items_exists') ? (float) $product->getAttribute('on_hand') : null,
            'exact_match' => $product->barcode === $search || $product->sku === $search || $product->id === $unitBarcodeProductId,
            'matched_unit_id' => $product->units->firstWhere('barcode', $search)?->id,
            'units' => $product->units->map(fn (ProductUnit $unit): array => [
                'id' => $unit->id,
                'unit' => $unit->unit->abbreviation,
                'conversion_factor' => (float) $unit->conversion_factor,
                'price' => $unit->price,
            ])->values(),
        ])->values());
    }

    /**
     * Products for purchase orders: includes cost, and with ?supplier= the last cost that supplier charged per unit.
     * Kept separate from products() because cost is not shown to cashiers.
     */
    public function purchaseProducts(Request $request): JsonResponse
    {
        $search = $request->string('search')->trim()->value();
        $supplierId = $request->integer('supplier') ?: null;

        if ($search === '') {
            return response()->json([]);
        }

        $products = Product::query()
            ->where('is_active', true)
            ->with(['unit:id,abbreviation', 'units.unit:id,abbreviation'])
            ->when($supplierId, fn (Builder $query, int $supplierId) => $query->with([
                'supplierPrices' => fn ($query) => $query->where('supplier_id', $supplierId),
            ]))
            ->search($search)
            ->orderBy('name')
            ->limit(20)
            ->get();

        return response()->json($products->map(fn (Product $product): array => [
            'id' => $product->id,
            'sku' => $product->sku,
            'name' => $product->name,
            'cost' => $product->cost,
            'unit' => $product->unit->abbreviation,
            'units' => $product->units->map(fn (ProductUnit $unit): array => [
                'id' => $unit->id,
                'unit' => $unit->unit->abbreviation,
                'conversion_factor' => (float) $unit->conversion_factor,
            ])->values(),
            'last_costs' => $supplierId ? $product->supplierPrices->map(fn ($price): array => [
                'product_unit_id' => $price->product_unit_id,
                'unit_cost' => $price->unit_cost,
                'last_purchased_on' => $price->last_purchased_on->toDateString(),
            ])->values() : [],
        ])->values());
    }

    /**
     * Active customers matching name, code or phone, with their payment terms and open balance.
     */
    public function customers(Request $request): JsonResponse
    {
        $search = $request->string('search')->trim()->value();

        if ($search === '') {
            return response()->json([]);
        }

        $customers = Customer::query()
            ->where('is_active', true)
            ->search($search)
            ->orderBy('name')
            ->limit(15)
            ->get(['id', 'code', 'name', 'phone', 'payment_terms_days', 'credit_limit']);

        $balances = Sale::query()->outstanding()
            ->whereIn('customer_id', $customers->pluck('id'))
            ->selectRaw('customer_id, SUM(balance) as balance')
            ->groupBy('customer_id')
            ->toBase()
            ->pluck('balance', 'customer_id');

        return response()->json($customers->map(fn (Customer $customer): array => [
            'id' => $customer->id,
            'code' => $customer->code,
            'name' => $customer->name,
            'phone' => $customer->phone,
            'payment_terms_days' => $customer->payment_terms_days,
            'credit_limit' => $customer->credit_limit,
            'balance' => Money::fromCents(Money::toCents($balances[$customer->id] ?? 0)),
        ])->values());
    }
}
