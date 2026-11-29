<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PurchaseOrderStatus;
use App\Enums\StockMovementType;
use App\Models\GoodsReceipt;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierProductPrice;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Purchase order lifecycle: draft → ordered → (partially) received, plus supplier payments.
 *
 * What is owed to the supplier grows as goods are received (received_total), not when the order is placed.
 *
 * @phpstan-type PurchaseLine array{product_id: int, product_unit_id: int|null, quantity: string, unit_cost: string}
 * @phpstan-type PurchaseData array{supplier_id: int, warehouse_id: int, order_date: string, expected_date: string|null, shipping_fee: string|null, notes: string|null, items: list<PurchaseLine>}
 * @phpstan-type ReceiptLine array{purchase_order_item_id: int, quantity: string, unit_cost: string}
 * @phpstan-type ReceiptData array{received_date: string, supplier_invoice_number: string|null, supplier_invoice_date: string|null, notes: string|null, items: list<ReceiptLine>}
 */
class PurchaseService
{
    public function __construct(
        private DocumentNumber $numbers,
        private StockLedger $ledger,
    ) {}

    /**
     * Create or update a draft purchase order.
     *
     * @param  PurchaseData  $data
     */
    public function save(?PurchaseOrder $order, array $data, User $user): PurchaseOrder
    {
        if ($order !== null && $order->status !== PurchaseOrderStatus::Draft) {
            throw ValidationException::withMessages(['order' => 'Only draft purchase orders can be edited.']);
        }

        $lines = $this->priceLines($data['items']);
        $subtotal = array_sum(array_column($lines, 'line_total'));
        $shipping = Money::toCents($data['shipping_fee']);

        return DB::transaction(function () use ($order, $data, $user, $lines, $subtotal, $shipping): PurchaseOrder {
            $attributes = [
                'supplier_id' => $data['supplier_id'],
                'warehouse_id' => $data['warehouse_id'],
                'order_date' => $data['order_date'],
                'expected_date' => $data['expected_date'],
                'subtotal' => Money::fromCents($subtotal),
                'shipping_fee' => Money::fromCents($shipping),
                'total' => Money::fromCents($subtotal + $shipping),
                'notes' => $data['notes'],
            ];

            if ($order === null) {
                $order = PurchaseOrder::query()->create([
                    ...$attributes,
                    'number' => $this->numbers->next('purchase_order'),
                    'user_id' => $user->id,
                    'status' => PurchaseOrderStatus::Draft,
                ]);
            } else {
                $order->update($attributes);
                $order->items()->delete();
            }

            foreach ($lines as $line) {
                $order->items()->create([
                    ...$line,
                    'unit_cost' => Money::fromCents($line['unit_cost']),
                    'line_total' => Money::fromCents($line['line_total']),
                ]);
            }

            return $order;
        });
    }

    public function place(PurchaseOrder $order): PurchaseOrder
    {
        if ($order->status !== PurchaseOrderStatus::Draft) {
            throw ValidationException::withMessages(['order' => 'This purchase order has already been placed.']);
        }

        $order->update(['status' => PurchaseOrderStatus::Ordered, 'ordered_at' => now()]);

        return $order;
    }

    public function cancel(PurchaseOrder $order): PurchaseOrder
    {
        if (Money::toCents($order->received_total) > 0 || $order->payments()->exists()) {
            throw ValidationException::withMessages(['order' => 'A purchase order with receipts or payments cannot be cancelled.']);
        }

        if ($order->status === PurchaseOrderStatus::Cancelled) {
            throw ValidationException::withMessages(['order' => 'This purchase order is already cancelled.']);
        }

        $order->update(['status' => PurchaseOrderStatus::Cancelled, 'cancelled_at' => now()]);

        return $order;
    }

    /**
     * Receive goods: stock goes in at the received cost, product cost and supplier price are updated,
     * and the amount owed grows by the value received (plus shipping on the first receipt).
     *
     * @param  ReceiptData  $data
     */
    public function receive(PurchaseOrder $order, array $data, User $user): GoodsReceipt
    {
        if (! $order->status->canReceive()) {
            throw ValidationException::withMessages(['order' => 'Goods can only be received on placed orders that are not fully received.']);
        }

        return DB::transaction(function () use ($order, $data, $user): GoodsReceipt {
            /** @var Collection<int, PurchaseOrderItem> $orderItems */
            $orderItems = $order->items()->with('product')->lockForUpdate()->get()->keyBy('id');
            $isFirstReceipt = ! $order->receipts()->exists();
            $shipping = $isFirstReceipt ? Money::toCents($order->shipping_fee) : 0;
            $lines = [];

            foreach ($data['items'] as $index => $line) {
                /** @var PurchaseOrderItem|null $item */
                $item = $orderItems->get($line['purchase_order_item_id']);
                $quantity = round((float) $line['quantity'], 3);

                if ($item === null) {
                    throw ValidationException::withMessages(["items.{$index}.purchase_order_item_id" => 'This item is not on the purchase order.']);
                }

                if ($quantity > $item->remainingQuantity()) {
                    throw ValidationException::withMessages(["items.{$index}.quantity" => "Only {$item->remainingQuantity()} {$item->unit_name} of {$item->product->name} is still expected."]);
                }

                if ($quantity > 0) {
                    $unitCost = Money::toCents($line['unit_cost']);
                    $lines[] = ['item' => $item, 'quantity' => $quantity, 'unit_cost' => $unitCost, 'amount' => (int) round($unitCost * $quantity)];
                }
            }

            if ($lines === []) {
                throw ValidationException::withMessages(['items' => 'Enter the quantity received for at least one item.']);
            }

            $goodsTotal = array_sum(array_column($lines, 'amount'));

            $receipt = GoodsReceipt::query()->create([
                'number' => $this->numbers->next('goods_receipt'),
                'purchase_order_id' => $order->id,
                'warehouse_id' => $order->warehouse_id,
                'user_id' => $user->id,
                'received_date' => $data['received_date'],
                'supplier_invoice_number' => $data['supplier_invoice_number'],
                'supplier_invoice_date' => $data['supplier_invoice_date'],
                'shipping_fee' => Money::fromCents($shipping),
                'total' => Money::fromCents($goodsTotal + $shipping),
                'notes' => $data['notes'],
            ]);

            foreach ($lines as $line) {
                /** @var PurchaseOrderItem $item */
                $item = $line['item'];
                $conversion = (float) $item->conversion_factor;
                $baseUnitCost = (int) round($line['unit_cost'] / $conversion);

                $receipt->items()->create([
                    'purchase_order_item_id' => $item->id,
                    'quantity' => number_format($line['quantity'], 3, '.', ''),
                    'unit_cost' => Money::fromCents($line['unit_cost']),
                    'amount' => Money::fromCents($line['amount']),
                ]);

                $item->update(['received_quantity' => number_format((float) $item->received_quantity + $line['quantity'], 3, '.', '')]);

                $this->ledger->record(
                    $order->warehouse,
                    $item->product,
                    StockMovementType::PurchaseReceipt,
                    $line['quantity'] * $conversion,
                    "Receipt {$receipt->number} for {$order->number}",
                    $user,
                    $receipt,
                    Money::fromCents($baseUnitCost),
                );

                $item->product->update(['cost' => Money::fromCents($baseUnitCost)]);

                SupplierProductPrice::query()->updateOrCreate(
                    ['supplier_id' => $order->supplier_id, 'product_id' => $item->product_id, 'product_unit_id' => $item->product_unit_id],
                    ['unit_cost' => Money::fromCents($line['unit_cost']), 'last_purchased_on' => $data['received_date']],
                );
            }

            $fullyReceived = $order->items()->get()->every(fn (PurchaseOrderItem $item): bool => $item->remainingQuantity() <= 0);

            $order->update([
                'received_total' => Money::fromCents(Money::toCents($order->received_total) + $goodsTotal + $shipping),
                'status' => $fullyReceived ? PurchaseOrderStatus::Received : PurchaseOrderStatus::PartiallyReceived,
                'due_date' => $order->due_date ?? Carbon::parse($data['received_date'])->addDays($order->supplier->payment_terms_days)->toDateString(),
            ]);

            $this->refreshTotals($order);

            return $receipt;
        });
    }

    /**
     * Pay a supplier against a purchase order. Advance payments are allowed up to the order total.
     */
    public function recordPayment(PurchaseOrder $order, PaymentMethod $method, string|int|float $amount, ?string $reference, string $paidDate, ?string $notes, User $user): SupplierPayment
    {
        if (! $order->status->canPay()) {
            throw ValidationException::withMessages(['order' => 'Payments can only be recorded on placed purchase orders.']);
        }

        $cents = Money::toCents($amount);
        $payable = max(Money::toCents($order->total), Money::toCents($order->received_total)) - Money::toCents($order->amount_paid);

        if ($cents <= 0 || $cents > $payable) {
            throw ValidationException::withMessages(['amount' => 'The payment must be more than zero and at most '.Money::fromCents(max(0, $payable)).'.']);
        }

        return DB::transaction(function () use ($order, $method, $cents, $reference, $paidDate, $notes, $user): SupplierPayment {
            $payment = $order->payments()->create([
                'number' => $this->numbers->next('supplier_payment'),
                'supplier_id' => $order->supplier_id,
                'method' => $method,
                'amount' => Money::fromCents($cents),
                'reference' => $reference,
                'paid_date' => $paidDate,
                'notes' => $notes,
                'user_id' => $user->id,
            ]);

            $this->refreshTotals($order);

            return $payment;
        });
    }

    public function refreshTotals(PurchaseOrder $order): void
    {
        $paid = $order->payments()->get(['amount'])->sum(fn (SupplierPayment $payment): int => Money::toCents($payment->amount));

        $order->update([
            'amount_paid' => Money::fromCents($paid),
            'balance' => Money::fromCents(Money::toCents($order->received_total) - $paid),
        ]);
    }

    /**
     * Suggested cost for a product from a supplier: their last price for that unit, else the product cost × conversion.
     */
    public function suggestedCost(Supplier $supplier, Product $product, ?ProductUnit $unit): string
    {
        $lastPrice = SupplierProductPrice::query()
            ->where('supplier_id', $supplier->id)
            ->where('product_id', $product->id)
            ->where('product_unit_id', $unit?->id)
            ->value('unit_cost');

        return $lastPrice !== null
            ? Money::fromCents(Money::toCents($lastPrice))
            : Money::fromCents((int) round(Money::toCents($product->cost) * ($unit ? (float) $unit->conversion_factor : 1)));
    }

    /**
     * @param  list<PurchaseLine>  $items
     * @return list<array{product_id: int, product_unit_id: int|null, unit_name: string, conversion_factor: string, quantity: string, unit_cost: int, line_total: int}>
     */
    private function priceLines(array $items): array
    {
        $products = Product::query()
            ->with(['unit:id,abbreviation', 'units.unit:id,abbreviation'])
            ->findMany(array_column($items, 'product_id'))
            ->keyBy('id');
        $lines = [];

        foreach ($items as $index => $item) {
            /** @var Product $product */
            $product = $products->get($item['product_id']);
            $unit = null;

            if ($item['product_unit_id'] !== null) {
                /** @var ProductUnit|null $unit */
                $unit = $product->units->firstWhere('id', $item['product_unit_id']);

                if ($unit === null) {
                    throw ValidationException::withMessages(["items.{$index}.product_unit_id" => "That unit is not set up for {$product->name}."]);
                }
            }

            $quantity = round((float) $item['quantity'], 3);
            $unitCost = Money::toCents($item['unit_cost']);

            $lines[] = [
                'product_id' => $product->id,
                'product_unit_id' => $unit?->id,
                'unit_name' => $unit ? $unit->unit->abbreviation : $product->unit->abbreviation,
                'conversion_factor' => number_format($unit ? (float) $unit->conversion_factor : 1, 3, '.', ''),
                'quantity' => number_format($quantity, 3, '.', ''),
                'unit_cost' => $unitCost,
                'line_total' => (int) round($unitCost * $quantity),
            ];
        }

        return $lines;
    }
}
