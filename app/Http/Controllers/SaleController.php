<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RefundMode;
use App\Enums\SaleStatus;
use App\Enums\VoidRequestStatus;
use App\Models\DateChangeRequest;
use App\Models\Delivery;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\User;
use App\Models\VoidRequest;
use App\Services\CompanySettings;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class SaleController extends Controller
{
    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(SaleStatus::class)],
            'payment_status' => ['nullable', Rule::enum(PaymentStatus::class)],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        $filters = [
            'search' => $validated['search'] ?? '',
            'status' => $validated['status'] ?? null,
            'payment_status' => $validated['payment_status'] ?? null,
            'from' => $validated['from'] ?? null,
            'to' => $validated['to'] ?? null,
        ];

        $query = Sale::query()
            ->when($filters['search'], fn ($query, string $search) => $query->where(
                fn ($query) => $query
                    ->where('number', 'like', "%{$search}%")
                    ->orWhere('reference_number', 'like', "%{$search}%")
                    ->orWhereHas('customer', fn ($query) => $query->where('name', 'like', "%{$search}%")),
            ))
            ->when($filters['status'], fn ($query, string $status) => $query->where('status', $status))
            ->when($filters['payment_status'], fn ($query, string $status) => $query->where('payment_status', $status))
            ->when($filters['from'], fn ($query, string $from) => $query->whereDate('sold_at', '>=', $from))
            ->when($filters['to'], fn ($query, string $to) => $query->whereDate('sold_at', '<=', $to));

        $totals = (clone $query)->where('status', SaleStatus::Completed)
            ->selectRaw('COUNT(*) as count, COALESCE(SUM(amount_due - returned_total), 0) as sales, COALESCE(SUM(balance), 0) as balance')
            ->toBase()
            ->first();

        return Inertia::render('sales/index', [
            'sales' => $query
                ->with(['customer:id,name', 'cashier:id,name'])
                ->latest('sold_at')
                ->latest('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (Sale $sale): array => [
                    'id' => $sale->id,
                    'number' => $sale->number,
                    'sold_at' => $sale->sold_at->toIso8601String(),
                    'customer' => $sale->customer?->name,
                    'cashier' => $sale->cashier->name,
                    'amount_due' => $sale->amount_due,
                    'balance' => $sale->balance,
                    'status' => $sale->status->value,
                    'payment_status' => $sale->payment_status->value,
                    'payment_status_label' => $sale->payment_status->label(),
                ]),
            'totals' => [
                'count' => (int) ($totals->count ?? 0),
                'sales' => (float) ($totals->sales ?? 0),
                'balance' => (float) ($totals->balance ?? 0),
            ],
            'filters' => $filters,
            'paymentStatuses' => PaymentStatus::options(),
        ]);
    }

    public function show(Request $request, Sale $sale): Response
    {
        /** @var User $user */
        $user = $request->user();
        $sale->load([
            'customer',
            'warehouse:id,name',
            'cashier:id,name',
            'discountApprover:id,name',
            'items.product:id,sku,name',
            'payments.user:id,name',
            'returns.user:id,name',
            'returns.items.saleItem:id,product_id,unit_name',
            'returns.items.saleItem.product:id,name',
            'voidRequests.requester:id,name',
            'voidRequests.reviewer:id,name',
            'dateChangeRequests.requester:id,name',
            'dateChangeRequests.reviewer:id,name',
            'returns.exchangeSale:id,number',
            'exchangeReturn.sale:id,number',
            'deliveries.trip:id,number',
            'diningOrder.diningTable:id,name',
        ]);

        return Inertia::render('sales/show', [
            'sale' => $this->presentSale($sale),
            'items' => $sale->items->map(fn (SaleItem $item): array => [
                'id' => $item->id,
                'sku' => $item->product->sku,
                'name' => $item->product->name,
                'unit_name' => $item->unit_name,
                'quantity' => (float) $item->quantity,
                'returned_quantity' => (float) $item->returned_quantity,
                'returnable_quantity' => $item->returnableQuantity(),
                'unit_price' => $item->unit_price,
                'discount_amount' => $item->discount_amount,
                'line_total' => $item->line_total,
                'modifiers' => array_column($item->modifiers ?? [], 'name'),
                'notes' => $item->notes,
            ]),
            'payments' => $sale->payments->sortBy('paid_at')->values()->map(fn (Payment $payment): array => [
                'id' => $payment->id,
                'method' => $payment->method->label(),
                'amount' => $payment->amount,
                'reference' => $payment->reference,
                'notes' => $payment->notes,
                'user' => $payment->user->name,
                'paid_at' => $payment->paid_at->toIso8601String(),
            ]),
            'returns' => $sale->returns->map(fn (SaleReturn $return): array => [
                'id' => $return->id,
                'number' => $return->number,
                'refund_mode' => $return->refund_mode->label(),
                'total' => $return->total,
                'reason' => $return->reason,
                'user' => $return->user->name,
                'created_at' => $return->created_at?->toIso8601String(),
                'exchange_sale' => $return->exchangeSale?->only(['id', 'number']),
                'items' => $return->items->map(fn ($item): array => [
                    'name' => $item->saleItem->product->name,
                    'quantity' => (float) $item->quantity,
                    'unit_name' => $item->saleItem->unit_name,
                    'amount' => $item->amount,
                ]),
            ]),
            'voidRequests' => $sale->voidRequests->map(fn (VoidRequest $request): array => [
                'id' => $request->id,
                'reason' => $request->reason,
                'status' => $request->status->value,
                'status_label' => $request->status->label(),
                'requested_by' => $request->requester->name,
                'reviewed_by' => $request->reviewer?->name,
                'review_notes' => $request->review_notes,
                'created_at' => $request->created_at?->toIso8601String(),
            ]),
            'exchangeOf' => $sale->exchangeReturn === null ? null : [
                'return_number' => $sale->exchangeReturn->number,
                'sale_id' => $sale->exchangeReturn->sale->id,
                'sale_number' => $sale->exchangeReturn->sale->number,
            ],
            'dateChangeRequests' => $sale->dateChangeRequests->sortByDesc('id')->values()->map(fn (DateChangeRequest $request): array => [
                'id' => $request->id,
                'requested_date' => $request->requested_date->toDateString(),
                'current_sold_at' => $request->current_sold_at->toIso8601String(),
                'reason' => $request->reason,
                'status' => $request->status->value,
                'status_label' => $request->status->label(),
                'requested_by' => $request->requester->name,
                'reviewed_by' => $request->reviewer?->name,
                'review_notes' => $request->review_notes,
            ]),
            'can' => [
                'pay' => $user->can('sales.payments') && ! $sale->isVoided() && (float) $sale->balance > 0,
                'return' => $user->can('sales.return') && ! $sale->isVoided(),
                'requestVoid' => $user->can('pos.use') && ! $sale->isVoided()
                    && ! $sale->voidRequests->contains(fn (VoidRequest $request): bool => $request->status === VoidRequestStatus::Pending),
                'approveVoid' => $user->can('sales.void.approve'),
                'exchange' => $user->can('sales.return') && ! $sale->isVoided()
                    && $sale->items->contains(fn (SaleItem $item): bool => $item->returnableQuantity() > 0),
                'requestDateChange' => ! $sale->isVoided()
                    && ! $sale->dateChangeRequests->contains(fn (DateChangeRequest $request): bool => $request->status === VoidRequestStatus::Pending),
                'approveDateChange' => $user->can('sales.date.approve'),
                'deliver' => $user->can('deliveries.manage') && ! $sale->isVoided() && $sale->customer_id !== null
                    && ! $sale->deliveries->contains(fn (Delivery $delivery): bool => $delivery->status->isOpen())
                    && $sale->items->contains(fn (SaleItem $item): bool => $item->returnableQuantity() > 0),
            ],
            'deliveries' => $sale->deliveries->map(fn (Delivery $delivery): array => [
                'id' => $delivery->id,
                'number' => $delivery->number,
                'status_label' => $delivery->status->label(),
                'trip' => $delivery->trip?->number,
            ]),
            'paymentMethods' => PaymentMethod::options(),
            'refundModes' => RefundMode::options(),
        ]);
    }

    public function receipt(Sale $sale): Response
    {
        $sale->load(['customer', 'cashier:id,name', 'items.product:id,name', 'payments', 'diningOrder.diningTable:id,name']);

        return Inertia::render('print/receipt', [
            'sale' => $this->presentSale($sale),
            'items' => $sale->items->map(fn (SaleItem $item): array => [
                'name' => $item->product->name,
                'unit_name' => $item->unit_name,
                'quantity' => (float) $item->quantity,
                'unit_price' => $item->unit_price,
                'discount_amount' => $item->discount_amount,
                'line_total' => $item->line_total,
                'modifiers' => array_column($item->modifiers ?? [], 'name'),
                'notes' => $item->notes,
            ]),
            'payments' => $sale->payments->map(fn (Payment $payment): array => [
                'method' => $payment->method->label(),
                'amount' => $payment->amount,
                'reference' => $payment->reference,
            ]),
            'company' => app(CompanySettings::class)->all(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentSale(Sale $sale): array
    {
        return [
            'id' => $sale->id,
            'number' => $sale->number,
            'sold_at' => $sale->sold_at->toIso8601String(),
            'status' => $sale->status->value,
            'status_label' => $sale->status->label(),
            'payment_status' => $sale->payment_status->value,
            'payment_status_label' => $sale->payment_status->label(),
            'customer' => $sale->customer?->only(['id', 'name', 'code', 'phone', 'address', 'tin']),
            'warehouse' => $sale->relationLoaded('warehouse') ? $sale->warehouse->name : null,
            'cashier' => $sale->cashier->name,
            'discount_approved_by' => $sale->relationLoaded('discountApprover') ? $sale->discountApprover?->name : null,
            'reference_number' => $sale->reference_number,
            'subtotal' => $sale->subtotal,
            'discount_total' => $sale->discount_total,
            'delivery_fee' => $sale->delivery_fee,
            'surcharge' => $sale->surcharge,
            'service_charge' => $sale->service_charge,
            'dining_order' => $sale->diningOrder?->title(),
            'total' => $sale->total,
            'withholding_tax' => $sale->withholding_tax,
            'amount_due' => $sale->amount_due,
            'returned_total' => $sale->returned_total,
            'amount_paid' => $sale->amount_paid,
            'balance' => $sale->balance,
            'cash_tendered' => $sale->cash_tendered,
            'change_given' => $sale->change_given,
            'due_date' => $sale->due_date?->toDateString(),
            'notes' => $sale->notes,
            'voided_at' => $sale->voided_at?->toIso8601String(),
            'void_reason' => $sale->void_reason,
        ];
    }
}
