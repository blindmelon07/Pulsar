<?php

namespace App\Http\Controllers;

use App\Http\Requests\ReceiveGoodsRequest;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Services\PurchaseService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

class GoodsReceiptController extends Controller
{
    public function create(PurchaseOrder $purchaseOrder): Response|RedirectResponse
    {
        if (! $purchaseOrder->status->canReceive()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Nothing to receive on this purchase order.']);

            return redirect()->route('purchase-orders.show', $purchaseOrder);
        }

        $purchaseOrder->load(['supplier:id,name', 'warehouse:id,name', 'items.product:id,sku,name']);

        return Inertia::render('purchase-orders/receive', [
            'order' => [
                'id' => $purchaseOrder->id,
                'number' => $purchaseOrder->number,
                'supplier' => $purchaseOrder->supplier->name,
                'warehouse' => $purchaseOrder->warehouse->name,
                'shipping_fee' => $purchaseOrder->shipping_fee,
                'is_first_receipt' => ! $purchaseOrder->receipts()->exists(),
            ],
            'items' => $purchaseOrder->items
                ->filter(fn (PurchaseOrderItem $item): bool => $item->remainingQuantity() > 0)
                ->map(fn (PurchaseOrderItem $item): array => [
                    'id' => $item->id,
                    'sku' => $item->product->sku,
                    'name' => $item->product->name,
                    'unit_name' => $item->unit_name,
                    'ordered' => (float) $item->quantity,
                    'received' => (float) $item->received_quantity,
                    'remaining' => $item->remainingQuantity(),
                    'unit_cost' => $item->unit_cost,
                ])
                ->values(),
        ]);
    }

    public function store(ReceiveGoodsRequest $request, PurchaseOrder $purchaseOrder, PurchaseService $purchases): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $receipt = $purchases->receive($purchaseOrder, $request->receiptData(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Receipt {$receipt->number} posted. Stock and costs updated."]);

        return redirect()->route('purchase-orders.show', $purchaseOrder);
    }
}
