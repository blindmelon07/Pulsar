<?php

namespace App\Http\Controllers;

use App\Enums\StockMovementType;
use App\Models\StockMovement;
use App\Models\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Read-only view of the stock ledger.
 */
class StockMovementController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'warehouse' => ['nullable', 'integer'],
            'type' => ['nullable', Rule::enum(StockMovementType::class)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $filters = [
            'search' => $validated['search'] ?? '',
            'warehouse' => isset($validated['warehouse']) ? (int) $validated['warehouse'] : null,
            'type' => $validated['type'] ?? null,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
        ];

        $movements = StockMovement::query()
            ->with(['product:id,sku,name', 'warehouse:id,name', 'user:id,name'])
            ->when($filters['warehouse'], fn ($query, int $warehouse) => $query->where('warehouse_id', $warehouse))
            ->when($filters['type'], fn ($query, string $type) => $query->where('type', $type))
            ->when($filters['from'], fn ($query, string $from) => $query->whereDate('created_at', '>=', $from))
            ->when($filters['to'], fn ($query, string $to) => $query->whereDate('created_at', '<=', $to))
            ->when($filters['search'], fn ($query, string $search) => $query->whereHas(
                'product',
                fn ($query) => $query->withTrashed()->where(
                    fn ($query) => $query->where('name', 'like', "%{$search}%")->orWhere('sku', 'like', "%{$search}%"),
                ),
            ))
            ->latest('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (StockMovement $movement): array => [
                'id' => $movement->id,
                'created_at' => $movement->created_at?->toIso8601String(),
                'type' => $movement->type->value,
                'type_label' => $movement->type->label(),
                'sku' => $movement->product->sku,
                'product' => $movement->product->name,
                'warehouse' => $movement->warehouse->name,
                'quantity' => (float) $movement->quantity,
                'balance_after' => (float) $movement->balance_after,
                'notes' => $movement->notes,
                'user' => $movement->user?->name,
            ]);

        return Inertia::render('stock/movements', [
            'movements' => $movements,
            'warehouses' => Warehouse::query()->orderBy('name')->get(['id', 'name']),
            'types' => array_map(
                fn (StockMovementType $type): array => ['value' => $type->value, 'label' => $type->label()],
                StockMovementType::cases(),
            ),
            'filters' => $filters,
        ]);
    }
}
