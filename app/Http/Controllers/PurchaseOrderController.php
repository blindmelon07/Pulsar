<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\PurchaseOrderStatus;
use App\Http\Requests\PurchaseOrderRequest;
use App\Models\GoodsReceipt;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\PurchaseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class PurchaseOrderController extends Controller
{
    public function __construct(private PurchaseService $purchases) {}

    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(PurchaseOrderStatus::class)],
            'supplier' => ['nullable', 'integer'],
        ]);

        $filters = [
            'search' => $validated['search'] ?? '',
            'status' => $validated['status'] ?? null,
            'supplier' => isset($validated['supplier']) ? (int) $validated['supplier'] : null,
        ];

        return Inertia::render('purchase-orders/index', [
            'orders' => PurchaseOrder::query()
                ->with(['supplier:id,name', 'warehouse:id,name'])
                ->when($filters['search'], fn ($query, string $search) => $query->where(
                    fn ($query) => $query->where('number', 'like', "%{$search}%")
                        ->orWhereHas('receipts', fn ($query) => $query->where('supplier_invoice_number', 'like', "%{$search}%")),
                ))
                ->when($filters['status'], fn ($query, string $status) => $query->where('status', $status))
                ->when($filters['supplier'], fn ($query, int $supplier) => $query->where('supplier_id', $supplier))
                ->latest('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (PurchaseOrder $order): array => [
                    'id' => $order->id,
                    'number' => $order->number,
                    'supplier' => $order->supplier->name,
                    'warehouse' => $order->warehouse->name,
                    'order_date' => $order->order_date->toDateString(),
                    'total' => $order->total,
                    'received_total' => $order->received_total,
                    'balance' => $order->balance,
                    'due_date' => $order->due_date?->toDateString(),
                    'status' => $order->status->value,
                    'status_label' => $order->status->label(),
                ]),
            'filters' => $filters,
            'statuses' => PurchaseOrderStatus::options(),
            'suppliers' => Supplier::query()->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function create(Request $request): Response
    {
        return Inertia::render('purchase-orders/form', [
            'order' => null,
            'defaults' => ['supplier_id' => $request->integer('supplier') ?: null],
            ...$this->formOptions(),
        ]);
    }

    public function store(PurchaseOrderRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $order = $this->purchases->save(null, $request->purchaseData(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Purchase order {$order->number} saved as draft."]);

        return redirect()->route('purchase-orders.show', $order);
    }

    public function show(Request $request, PurchaseOrder $purchaseOrder): Response
    {
        /** @var User $user */
        $user = $request->user();
        $purchaseOrder->load(['supplier', 'warehouse:id,name', 'user:id,name', 'items.product:id,sku,name', 'receipts.user:id,name', 'payments.user:id,name']);

        return Inertia::render('purchase-orders/show', [
            'order' => [
                'id' => $purchaseOrder->id,
                'number' => $purchaseOrder->number,
                'status' => $purchaseOrder->status->value,
                'status_label' => $purchaseOrder->status->label(),
                'supplier' => $purchaseOrder->supplier->only(['id', 'code', 'name', 'contact_person', 'phone', 'payment_terms_days']),
                'warehouse' => $purchaseOrder->warehouse->name,
                'prepared_by' => $purchaseOrder->user->name,
                'order_date' => $purchaseOrder->order_date->toDateString(),
                'expected_date' => $purchaseOrder->expected_date?->toDateString(),
                'subtotal' => $purchaseOrder->subtotal,
                'shipping_fee' => $purchaseOrder->shipping_fee,
                'total' => $purchaseOrder->total,
                'received_total' => $purchaseOrder->received_total,
                'amount_paid' => $purchaseOrder->amount_paid,
                'balance' => $purchaseOrder->balance,
                'due_date' => $purchaseOrder->due_date?->toDateString(),
                'notes' => $purchaseOrder->notes,
            ],
            'items' => $purchaseOrder->items->map(fn (PurchaseOrderItem $item): array => [
                'id' => $item->id,
                'sku' => $item->product->sku,
                'name' => $item->product->name,
                'unit_name' => $item->unit_name,
                'quantity' => (float) $item->quantity,
                'received_quantity' => (float) $item->received_quantity,
                'unit_cost' => $item->unit_cost,
                'line_total' => $item->line_total,
            ]),
            'receipts' => $purchaseOrder->receipts->map(fn (GoodsReceipt $receipt): array => [
                'id' => $receipt->id,
                'number' => $receipt->number,
                'received_date' => $receipt->received_date->toDateString(),
                'supplier_invoice_number' => $receipt->supplier_invoice_number,
                'supplier_invoice_date' => $receipt->supplier_invoice_date?->toDateString(),
                'shipping_fee' => $receipt->shipping_fee,
                'total' => $receipt->total,
                'user' => $receipt->user->name,
            ]),
            'payments' => $purchaseOrder->payments->map(fn (SupplierPayment $payment): array => [
                'id' => $payment->id,
                'number' => $payment->number,
                'method' => $payment->method->label(),
                'amount' => $payment->amount,
                'reference' => $payment->reference,
                'paid_date' => $payment->paid_date->toDateString(),
                'notes' => $payment->notes,
                'user' => $payment->user->name,
            ]),
            'paymentMethods' => PaymentMethod::options(),
            'can' => [
                'edit' => $user->can('purchases.manage') && $purchaseOrder->status === PurchaseOrderStatus::Draft,
                'place' => $user->can('purchases.manage') && $purchaseOrder->status === PurchaseOrderStatus::Draft,
                'cancel' => $user->can('purchases.manage') && $purchaseOrder->status !== PurchaseOrderStatus::Cancelled
                    && (float) $purchaseOrder->received_total === 0.0 && $purchaseOrder->payments->isEmpty(),
                'receive' => $user->can('purchases.receive') && $purchaseOrder->status->canReceive(),
                'pay' => $user->can('purchases.pay') && $purchaseOrder->status->canPay(),
            ],
        ]);
    }

    public function edit(PurchaseOrder $purchaseOrder): Response|RedirectResponse
    {
        if ($purchaseOrder->status !== PurchaseOrderStatus::Draft) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Only draft purchase orders can be edited.']);

            return redirect()->route('purchase-orders.show', $purchaseOrder);
        }

        $purchaseOrder->load(['items.product:id,sku,name,cost,unit_id', 'items.product.unit:id,abbreviation', 'items.product.units.unit:id,abbreviation']);

        return Inertia::render('purchase-orders/form', [
            'order' => [
                'id' => $purchaseOrder->id,
                'number' => $purchaseOrder->number,
                'supplier_id' => $purchaseOrder->supplier_id,
                'warehouse_id' => $purchaseOrder->warehouse_id,
                'order_date' => $purchaseOrder->order_date->toDateString(),
                'expected_date' => $purchaseOrder->expected_date?->toDateString(),
                'shipping_fee' => $purchaseOrder->shipping_fee,
                'notes' => $purchaseOrder->notes,
                'items' => $purchaseOrder->items->map(fn (PurchaseOrderItem $item): array => [
                    'product_unit_id' => $item->product_unit_id,
                    'quantity' => (float) $item->quantity,
                    'unit_cost' => $item->unit_cost,
                    'product' => [
                        'id' => $item->product->id,
                        'sku' => $item->product->sku,
                        'name' => $item->product->name,
                        'cost' => $item->product->cost,
                        'unit' => $item->product->unit->abbreviation,
                        'units' => $item->product->units->map(fn ($unit): array => [
                            'id' => $unit->id,
                            'unit' => $unit->unit->abbreviation,
                            'conversion_factor' => (float) $unit->conversion_factor,
                        ])->values(),
                        'last_costs' => [],
                    ],
                ])->values(),
            ],
            'defaults' => ['supplier_id' => null],
            ...$this->formOptions(),
        ]);
    }

    public function update(PurchaseOrderRequest $request, PurchaseOrder $purchaseOrder): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->purchases->save($purchaseOrder, $request->purchaseData(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Purchase order updated.']);

        return redirect()->route('purchase-orders.show', $purchaseOrder);
    }

    public function place(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->purchases->place($purchaseOrder);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$purchaseOrder->number} placed with the supplier."]);

        return back();
    }

    public function cancel(PurchaseOrder $purchaseOrder): RedirectResponse
    {
        $this->purchases->cancel($purchaseOrder);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$purchaseOrder->number} cancelled."]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'suppliers' => Supplier::query()->where('is_active', true)->orderBy('name')->get(['id', 'name', 'payment_terms_days']),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ];
    }
}
