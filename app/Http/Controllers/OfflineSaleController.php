<?php

namespace App\Http\Controllers;

use App\Http\Requests\OfflineSaleRequest;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\User;
use App\Services\SaleService;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * What the POS needs to keep selling without a connection: a copy of the catalog, and an endpoint to send the
 * sales it rang up offline. Sending the same sale twice records it once.
 */
class OfflineSaleController extends Controller
{
    /**
     * Active products with their selling units and prices (and on-hand in ?warehouse=), for searching offline.
     */
    public function catalog(Request $request): JsonResponse
    {
        $warehouseId = $request->integer('warehouse') ?: null;

        $products = Product::query()
            ->where('is_active', true)
            ->with(['unit:id,abbreviation', 'units.unit:id,abbreviation'])
            ->withExists('recipeItems')
            ->when($warehouseId, fn (Builder $query, int $warehouseId) => $query->withSum(
                ['stocks as on_hand' => fn (Builder $query) => $query->where('warehouse_id', $warehouseId)],
                'quantity',
            ))
            ->orderBy('name')
            ->get();

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'products' => $products->map(fn (Product $product): array => [
                'id' => $product->id,
                'sku' => $product->sku,
                'barcode' => $product->barcode,
                'name' => $product->name,
                'price' => $product->price,
                'unit' => $product->unit->abbreviation,
                'on_hand' => $warehouseId && $product->track_stock && ! $product->getAttribute('recipe_items_exists') ? (float) $product->getAttribute('on_hand') : null,
                'units' => $product->units->map(fn (ProductUnit $unit): array => [
                    'id' => $unit->id,
                    'unit' => $unit->unit->abbreviation,
                    'conversion_factor' => (float) $unit->conversion_factor,
                    'price' => $unit->price,
                    'barcode' => $unit->barcode,
                ])->values(),
            ])->values(),
        ]);
    }

    public function store(OfflineSaleRequest $request, SaleService $sales): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $clientUuid = $request->string('client_uuid')->lower()->value();

        if ($existing = Sale::query()->where('client_uuid', $clientUuid)->first()) {
            return $this->recorded($existing, 'duplicate', $request);
        }

        $session = RegisterSession::query()->with('register.warehouse')->findOrFail($request->integer('register_session_id'));
        $soldAt = CarbonImmutable::parse($request->string('sold_at')->value())->setTimezone(config('app.timezone'));

        try {
            $sale = $sales->create(
                [...$request->saleData(), 'client_uuid' => $clientUuid, 'sold_at' => $soldAt->toDateTimeString()],
                $user,
                $session->register->warehouse,
                $session,
            );
        } catch (UniqueConstraintViolationException) {
            // The same sale arrived twice at once; the other request recorded it.
            return $this->recorded(Sale::query()->where('client_uuid', $clientUuid)->firstOrFail(), 'duplicate', $request);
        }

        return $this->recorded($sale, 'recorded', $request);
    }

    private function recorded(Sale $sale, string $status, Request $request): JsonResponse
    {
        $warnings = [];
        $expected = $request->input('expected_amount_due');

        if ($status === 'recorded' && is_numeric($expected) && Money::toCents($expected) !== Money::toCents($sale->amount_due)) {
            $warnings[] = "Prices changed while offline: the device charged {$expected}, the sale total is {$sale->amount_due}.";
        }

        if ($status === 'recorded' && (float) $sale->balance > 0 && $sale->customer_id === null) {
            $warnings[] = "Walk-in sale {$sale->number} has an unpaid balance of {$sale->balance}.";
        }

        return response()->json([
            'status' => $status,
            'sale' => ['id' => $sale->id, 'number' => $sale->number, 'amount_due' => $sale->amount_due, 'balance' => $sale->balance],
            'warnings' => $warnings,
        ], $status === 'recorded' ? 201 : 200);
    }
}
