<?php

namespace App\Http\Controllers;

use App\Enums\TransferStatus;
use App\Models\Product;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockTransferService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StockTransferController extends Controller
{
    public function __construct(private StockTransferService $transfers) {}

    public function index(Request $request): Response
    {
        $status = $request->validate(['status' => ['nullable', Rule::enum(TransferStatus::class)]])['status'] ?? null;

        return Inertia::render('stock-transfers/index', [
            'transfers' => StockTransfer::query()
                ->with(['fromWarehouse:id,name', 'toWarehouse:id,name', 'user:id,name'])
                ->withCount('items')
                ->when($status, fn ($query, string $status) => $query->where('status', $status))
                ->latest('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (StockTransfer $transfer): array => [
                    'id' => $transfer->id,
                    'number' => $transfer->number,
                    'from' => $transfer->fromWarehouse->name,
                    'to' => $transfer->toWarehouse->name,
                    'items_count' => (int) $transfer->getAttribute('items_count'),
                    'status' => $transfer->status->value,
                    'status_label' => $transfer->status->label(),
                    'user' => $transfer->user->name,
                    'created_at' => $transfer->created_at?->toIso8601String(),
                ]),
            'status' => $status,
            'statuses' => TransferStatus::options(),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('stock-transfers/form', [
            'transfer' => null,
            'defaults' => ['to_warehouse_id' => $request->integer('to') ?: null],
            ...$this->formOptions(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $transfer = $this->transfers->save(null, $this->validated($request), $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Transfer {$transfer->number} saved as draft."]);

        return redirect()->route('stock-transfers.show', $transfer);
    }

    public function show(StockTransfer $stockTransfer): Response
    {
        $stockTransfer->load(['fromWarehouse:id,name', 'toWarehouse:id,name', 'user:id,name', 'items.product:id,sku,name,unit_id', 'items.product.unit:id,abbreviation']);

        return Inertia::render('stock-transfers/show', [
            'transfer' => [
                'id' => $stockTransfer->id,
                'number' => $stockTransfer->number,
                'from_warehouse_id' => $stockTransfer->from_warehouse_id,
                'to_warehouse_id' => $stockTransfer->to_warehouse_id,
                'from' => $stockTransfer->fromWarehouse->name,
                'to' => $stockTransfer->toWarehouse->name,
                'status' => $stockTransfer->status->value,
                'status_label' => $stockTransfer->status->label(),
                'user' => $stockTransfer->user->name,
                'dispatched_at' => $stockTransfer->dispatched_at?->toIso8601String(),
                'received_at' => $stockTransfer->received_at?->toIso8601String(),
                'notes' => $stockTransfer->notes,
            ],
            'items' => $stockTransfer->items->map(fn (StockTransferItem $item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'sku' => $item->product->sku,
                'name' => $item->product->name,
                'unit' => $item->product->unit->abbreviation,
                'quantity' => (float) $item->quantity,
                'received_quantity' => $item->received_quantity !== null ? (float) $item->received_quantity : null,
            ]),
            ...$this->formOptions(),
        ]);
    }

    public function update(Request $request, StockTransfer $stockTransfer): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->transfers->save($stockTransfer, $this->validated($request), $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Transfer updated.']);

        return back();
    }

    public function dispatch(Request $request, StockTransfer $stockTransfer): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->transfers->dispatch($stockTransfer, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$stockTransfer->number} dispatched. Stock is in transit."]);

        return back();
    }

    public function receive(Request $request, StockTransfer $stockTransfer): RedirectResponse
    {
        $validated = $request->validate(['received' => ['array'], 'received.*' => ['nullable', 'numeric', 'min:0']]);

        $received = [];

        foreach ((array) ($validated['received'] ?? []) as $itemId => $quantity) {
            if ($quantity !== null && $quantity !== '') {
                $received[(int) $itemId] = (string) $quantity;
            }
        }

        /** @var User $user */
        $user = $request->user();
        $this->transfers->receive($stockTransfer, $received, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$stockTransfer->number} received."]);

        return back();
    }

    public function cancel(StockTransfer $stockTransfer): RedirectResponse
    {
        $this->transfers->cancel($stockTransfer);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$stockTransfer->number} cancelled."]);

        return back();
    }

    /**
     * @return array{from_warehouse_id: int, to_warehouse_id: int, notes: string|null, items: list<array{product_id: int, quantity: string}>}
     */
    private function validated(Request $request): array
    {
        $validated = $request->validate([
            'from_warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'to_warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.product_id' => ['required', 'integer', 'distinct', Rule::exists('products', 'id')->whereNull('deleted_at')],
            'items.*.quantity' => ['required', 'numeric', 'gt:0', 'max:9999999'],
        ], [], ['items.*.product_id' => 'product', 'items.*.quantity' => 'quantity']);

        return [
            'from_warehouse_id' => (int) $validated['from_warehouse_id'],
            'to_warehouse_id' => (int) $validated['to_warehouse_id'],
            'notes' => isset($validated['notes']) ? (string) $validated['notes'] : null,
            'items' => array_values(array_map(fn (array $item): array => ['product_id' => (int) $item['product_id'], 'quantity' => (string) $item['quantity']], $validated['items'])),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'type']),
            'products' => Product::query()->where('is_active', true)->with('unit:id,abbreviation')->orderBy('name')->get(['id', 'sku', 'name', 'unit_id'])
                ->map(fn (Product $product): array => ['id' => $product->id, 'sku' => $product->sku, 'name' => $product->name, 'unit' => $product->unit->abbreviation]),
        ];
    }
}
