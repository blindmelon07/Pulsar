<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\PaymentStatus;
use App\Enums\RefundMode;
use App\Enums\SaleStatus;
use App\Enums\StockMovementType;
use App\Enums\VoidRequestStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\Customer;
use App\Models\DiningOrder;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\User;
use App\Models\VoidRequest;
use App\Models\Warehouse;
use App\Support\Money;
use Closure;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Creates sales and handles everything that changes their money afterwards: payments, returns and voids.
 *
 * @phpstan-import-type CartItem from CartPricing
 * @phpstan-import-type Adjustments from CartPricing
 * @phpstan-import-type PricedCart from CartPricing
 *
 * @phpstan-type TenderedPayment array{method: string, amount: string|int|float, reference?: string|null}
 * @phpstan-type Override array{email?: string|null, password?: string|null}
 */
class SaleService
{
    public function __construct(
        private CartPricing $pricing,
        private StockLedger $ledger,
        private DocumentNumber $numbers,
        private RegisterSessionService $sessions,
        private RecipeService $recipes,
    ) {}

    /**
     * Ring up a sale: price the cart, take stock out, record payments and work out change and balance.
     *
     * Cash may exceed what is owed (the excess is change); other methods may not.
     * Anything left unpaid is charged to the customer's account, which walk-in sales cannot do.
     *
     * A sale rung up offline ($data['client_uuid'] and $data['sold_at'] set) already happened: it keeps its device
     * time, may take stock below zero, and is recorded even if a price change since then leaves a balance.
     *
     * @param  array{client_uuid?: string|null, sold_at?: string|null, customer_id?: int|null, agent_id?: int|null, reference_number?: string|null, notes?: string|null, items: list<CartItem>, payments?: list<TenderedPayment>, override?: Override|null}&Adjustments  $data
     *
     * @throws ValidationException
     */
    public function create(array $data, User $cashier, Warehouse $warehouse, ?RegisterSession $session = null, ?Quotation $quotation = null): Sale
    {
        $cart = $this->pricing->price($data['items'], $data, trustItemPrices: $quotation !== null);
        $approver = $quotation === null ? $this->discountApprover($cart, $cashier, $data['override'] ?? null) : null;

        return $this->post($cart, $data, $cashier, $warehouse, $session, $approver, $quotation);
    }

    /**
     * Ring up items of a restaurant order at the prices they were ordered at.
     *
     * The food and drinks are already out, so stock may go below zero rather than block the payment.
     *
     * @param  PricedCart  $cart
     * @param  array{customer_id?: int|null, reference_number?: string|null, notes?: string|null, payments?: list<TenderedPayment>, override?: Override|null}  $data
     *
     * @throws ValidationException
     */
    public function createForOrder(DiningOrder $order, array $cart, array $data, User $cashier, RegisterSession $session): Sale
    {
        $approver = $this->discountApprover($cart, $cashier, $data['override'] ?? null);

        return $this->post($cart, $data, $cashier, $session->register->warehouse, $session, $approver, order: $order);
    }

    /**
     * @param  PricedCart  $cart
     * @param  array{client_uuid?: string|null, sold_at?: string|null, customer_id?: int|null, agent_id?: int|null, reference_number?: string|null, notes?: string|null, payments?: list<TenderedPayment>}  $data
     */
    private function post(array $cart, array $data, User $cashier, Warehouse $warehouse, ?RegisterSession $session, ?User $approver, ?Quotation $quotation = null, ?DiningOrder $order = null): Sale
    {
        $customer = isset($data['customer_id']) ? Customer::query()->find($data['customer_id']) : null;
        $isOffline = ! empty($data['client_uuid']);

        if ($cart['lines'] === []) {
            throw ValidationException::withMessages(['items' => 'Add at least one item.']);
        }

        return DB::transaction(function () use ($data, $cart, $cashier, $warehouse, $session, $quotation, $order, $customer, $approver, $isOffline): Sale {
            $priorPayments = $quotation ? $this->sumCents($quotation->payments()->pluck('amount')->all()) : 0;
            $tender = $this->splitTender($data['payments'] ?? [], $cart['amount_due'] - $priorPayments);
            $paid = $priorPayments + $tender['applied'];
            $balance = $cart['amount_due'] - $paid;

            if ($balance > 0 && ! $isOffline) {
                $this->ensureCanCharge($customer, $balance);
            }

            $sale = Sale::query()->create([
                'number' => $this->numbers->next('sale'),
                'client_uuid' => $isOffline ? $data['client_uuid'] : null,
                'customer_id' => $customer?->id,
                'warehouse_id' => $warehouse->id,
                'register_session_id' => $session?->id,
                'quotation_id' => $quotation?->id,
                'dining_order_id' => $order?->id,
                'user_id' => $cashier->id,
                'agent_id' => $data['agent_id'] ?? null,
                'sold_at' => $isOffline && ! empty($data['sold_at']) ? $data['sold_at'] : now(),
                'status' => SaleStatus::Completed,
                'reference_number' => $data['reference_number'] ?? null,
                'subtotal' => Money::fromCents($cart['subtotal']),
                'discount_total' => Money::fromCents($cart['discount_total']),
                'order_discount_type' => $cart['order_discount_type'],
                'order_discount_value' => Money::fromCents($cart['order_discount_value']),
                'discount_approved_by' => $approver?->id,
                'delivery_fee' => Money::fromCents($cart['delivery_fee']),
                'surcharge' => Money::fromCents($cart['surcharge']),
                'service_charge' => Money::fromCents($cart['service_charge']),
                'total' => Money::fromCents($cart['total']),
                'withholding_tax' => Money::fromCents($cart['withholding_tax']),
                'amount_due' => Money::fromCents($cart['amount_due']),
                'amount_paid' => Money::fromCents($paid),
                'balance' => Money::fromCents($balance),
                'payment_status' => PaymentStatus::fromAmounts($cart['amount_due'], $paid),
                'cash_tendered' => $tender['cash_tendered'] > 0 ? Money::fromCents($tender['cash_tendered']) : null,
                'change_given' => Money::fromCents($tender['change']),
                'due_date' => $balance > 0 ? now()->addDays($customer->payment_terms_days ?? 0)->toDateString() : null,
                'notes' => $data['notes'] ?? null,
            ]);

            $ingredients = $this->recipes->ingredientsFor($cart['lines']);

            foreach ($cart['lines'] as $index => $line) {
                $hasRecipe = $line['product']->recipeItems->isNotEmpty();
                $deductsStock = ! $hasRecipe && $line['product']->track_stock;
                $ingredientCost = (int) round($this->recipes->costCents($ingredients[$index]) / (float) $line['quantity']);

                $saleItem = $sale->items()->create([
                    'product_id' => $line['product']->id,
                    'product_unit_id' => $line['product_unit_id'],
                    'unit_name' => $line['unit_name'],
                    'conversion_factor' => $line['conversion_factor'],
                    'quantity' => $line['quantity'],
                    'base_quantity' => $line['base_quantity'],
                    'unit_price' => Money::fromCents($line['unit_price']),
                    'unit_cost' => Money::fromCents(($hasRecipe ? 0 : $line['unit_cost']) + $ingredientCost),
                    'discount_type' => $line['discount_type'],
                    'discount_value' => Money::fromCents($line['discount_value']),
                    'discount_amount' => Money::fromCents($line['discount_amount']),
                    'line_total' => Money::fromCents($line['line_total']),
                    'modifiers' => ($line['modifiers'] ?? []) === [] ? null : $line['modifiers'],
                    'notes' => $line['notes'] ?? null,
                    'deducts_stock' => $deductsStock,
                ]);

                $allowNegative = $isOffline || $order !== null;

                try {
                    if ($deductsStock) {
                        $this->ledger->record($warehouse, $line['product'], StockMovementType::Sale, $line['base_quantity'], "Sale {$sale->number}", $cashier, $sale, Money::fromCents((int) round($line['unit_cost'] / (float) $line['conversion_factor'])), allowNegative: $allowNegative);
                    }

                    foreach ($ingredients[$index] as $ingredient) {
                        $saleItem->ingredients()->create(['product_id' => $ingredient['product']->id, 'quantity' => $ingredient['quantity'], 'unit_cost' => $ingredient['product']->cost]);
                        $this->ledger->record($warehouse, $ingredient['product'], StockMovementType::Sale, $ingredient['quantity'], "Sale {$sale->number}: {$line['product']->name}", $cashier, $sale, $ingredient['product']->cost, allowNegative: $allowNegative);
                    }
                } catch (InsufficientStockException $exception) {
                    throw ValidationException::withMessages(["items.{$index}.quantity" => $exception->getMessage()]);
                }
            }

            foreach ($tender['rows'] as $row) {
                $sale->payments()->create([...$row, 'register_session_id' => $session?->id, 'user_id' => $cashier->id, 'paid_at' => $sale->sold_at]);
            }

            $quotation?->payments()->update(['payable_type' => $sale->getMorphClass(), 'payable_id' => $sale->id]);

            return $sale;
        });
    }

    /**
     * Record money received later against a sale's balance (e.g. a customer settling a charge).
     */
    public function recordPayment(Sale $sale, PaymentMethod $method, string|int|float $amount, ?string $reference, User $user, ?RegisterSession $session): Payment
    {
        $this->ensureCompleted($sale);
        $cents = Money::toCents($amount);

        if ($cents <= 0) {
            throw ValidationException::withMessages(['amount' => 'The amount must be greater than zero.']);
        }

        if ($cents > Money::toCents($sale->balance)) {
            throw ValidationException::withMessages(['amount' => 'The amount is more than the balance of '.Money::fromCents(Money::toCents($sale->balance)).'.']);
        }

        return DB::transaction(function () use ($sale, $method, $cents, $reference, $user, $session): Payment {
            $payment = $sale->payments()->create([
                'method' => $method,
                'amount' => Money::fromCents($cents),
                'reference' => $reference,
                'register_session_id' => $session?->id,
                'user_id' => $user->id,
                'paid_at' => now(),
            ]);

            $this->refreshTotals($sale);

            return $payment;
        });
    }

    /**
     * Take items back: stock returns to the sale's warehouse and the value is refunded or credited.
     * Items made from a recipe are refunded only; their ingredients were already used.
     *
     * Each line is refunded at what the customer actually paid for it, so line and order discounts are honoured.
     *
     * @param  list<array{sale_item_id: int, quantity: string|int|float}>  $items
     */
    public function processReturn(Sale $sale, array $items, RefundMode $mode, string $reason, User $user, ?RegisterSession $session): SaleReturn
    {
        $this->ensureCompleted($sale);

        return DB::transaction(fn (): SaleReturn => $this->postReturn($sale, $items, $mode, $reason, $user, $session, function (int $total) use ($sale, $mode): array {
            $this->ensureRefundable($sale, $mode, $total);
            $method = $mode->paymentMethod();

            return $method !== null && $total > 0 ? [['method' => $method, 'amount' => $total]] : [];
        }));
    }

    /**
     * Swap items in one step: take them back from the sale and ring up the replacements as a new sale.
     *
     * The returned value first lowers what is still owed on the original sale, then pays for the new sale as
     * exchange credit. Value left over is refunded with $refundMode; a shortfall is paid with $data['payments']
     * or, for a customer with an account, charged like any sale.
     *
     * @param  list<array{sale_item_id: int, quantity: string|int|float}>  $returnItems
     * @param  array{agent_id?: int|null, reference_number?: string|null, notes?: string|null, items: list<CartItem>, payments?: list<TenderedPayment>, override?: Override|null}&Adjustments  $data
     */
    public function exchange(Sale $sale, array $returnItems, array $data, RefundMode $refundMode, string $reason, User $user, ?RegisterSession $session): SaleReturn
    {
        $this->ensureCompleted($sale);

        if ($refundMode->paymentMethod() === null || $refundMode === RefundMode::Exchange) {
            throw ValidationException::withMessages(['refund_mode' => 'Choose how to refund any amount left over.']);
        }

        $newSaleDue = $this->pricing->price($data['items'], $data)['amount_due'];

        return DB::transaction(function () use ($sale, $returnItems, $data, $refundMode, $reason, $user, $session, $newSaleDue): SaleReturn {
            $credit = 0;
            $return = $this->postReturn($sale, $returnItems, RefundMode::Exchange, $reason, $user, $session, function (int $total) use ($sale, $refundMode, $newSaleDue, &$credit): array {
                $transferable = $total - min($total, Money::toCents($sale->balance));
                $credit = min($transferable, $newSaleDue);
                $leftover = $transferable - $credit;

                return array_values(array_filter([
                    ['method' => PaymentMethod::Exchange, 'amount' => $credit],
                    ['method' => $refundMode->paymentMethod(), 'amount' => $leftover],
                ], fn (array $row): bool => $row['amount'] > 0));
            });

            $payments = $data['payments'] ?? [];
            if ($credit > 0) {
                array_unshift($payments, ['method' => PaymentMethod::Exchange->value, 'amount' => Money::fromCents($credit), 'reference' => $return->number]);
            }

            $newSale = $this->create([
                ...$data,
                'customer_id' => $sale->customer_id,
                'payments' => $payments,
                'notes' => trim("Exchange for return {$return->number} of {$sale->number}. ".($data['notes'] ?? '')),
            ], $user, $sale->warehouse, $session);

            $return->update(['exchange_sale_id' => $newSale->id]);

            return $return;
        });
    }

    public function requestVoid(Sale $sale, User $user, string $reason): VoidRequest
    {
        $this->ensureCompleted($sale);

        if ($sale->voidRequests()->where('status', VoidRequestStatus::Pending)->exists()) {
            throw ValidationException::withMessages(['reason' => 'A void request for this sale is already waiting for approval.']);
        }

        return $sale->voidRequests()->create([
            'requested_by' => $user->id,
            'reason' => $reason,
            'status' => VoidRequestStatus::Pending,
        ]);
    }

    /**
     * Void the sale: put back every item not yet returned and refund what was paid, method by method.
     */
    public function approveVoid(VoidRequest $request, User $approver, ?string $notes = null): Sale
    {
        $this->ensurePending($request);
        $sale = $request->sale;
        $this->ensureCompleted($sale);
        $session = $this->sessions->currentFor($approver);

        return DB::transaction(function () use ($request, $approver, $notes, $sale, $session): Sale {
            foreach ($sale->items()->with(['product', 'ingredients.product'])->get() as $item) {
                $remaining = $item->returnableQuantity() * (float) $item->conversion_factor;

                if ($remaining > 0 && $item->deducts_stock) {
                    $this->ledger->record($sale->warehouse, $item->product, StockMovementType::SaleReturn, $remaining, "Void of {$sale->number}", $approver, $sale);
                }

                foreach ($item->ingredients as $ingredient) {
                    $quantity = round((float) $ingredient->quantity * $item->returnableQuantity() / (float) $item->quantity, 3);

                    if ($quantity > 0) {
                        $this->ledger->record($sale->warehouse, $ingredient->product, StockMovementType::SaleReturn, $quantity, "Void of {$sale->number}: {$item->product->name}", $approver, $sale);
                    }
                }
            }

            $netByMethod = $sale->payments()->get(['method', 'amount'])
                ->groupBy(fn (Payment $payment): string => $payment->method->value)
                ->map(fn ($payments): int => $this->sumCents($payments->pluck('amount')->all()));

            foreach ($netByMethod as $method => $net) {
                if ($net > 0) {
                    $sale->payments()->create([
                        // Exchange credit came from items already back in stock, so it is paid back as cash.
                        'method' => $method === PaymentMethod::Exchange->value ? PaymentMethod::Cash : $method,
                        'amount' => Money::fromCents(-$net),
                        'notes' => "Refund for void of {$sale->number}",
                        'register_session_id' => $session?->id,
                        'user_id' => $approver->id,
                        'paid_at' => now(),
                    ]);
                }
            }

            $request->update([
                'status' => VoidRequestStatus::Approved,
                'reviewed_by' => $approver->id,
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ]);

            $sale->update([
                'status' => SaleStatus::Voided,
                'voided_at' => now(),
                'void_reason' => $request->reason,
                'amount_paid' => '0.00',
                'balance' => '0.00',
            ]);

            return $sale;
        });
    }

    public function rejectVoid(VoidRequest $request, User $reviewer, ?string $notes = null): VoidRequest
    {
        $this->ensurePending($request);

        $request->update([
            'status' => VoidRequestStatus::Rejected,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_notes' => $notes,
        ]);

        return $request;
    }

    /**
     * Recompute paid amount, balance and payment status from the payment rows.
     */
    public function refreshTotals(Sale $sale): void
    {
        $paid = $this->sumCents($sale->payments()->pluck('amount')->all());
        $owed = Money::toCents($sale->amount_due) - Money::toCents($sale->returned_total);

        $sale->update([
            'amount_paid' => Money::fromCents($paid),
            'balance' => Money::fromCents(max(0, $owed - $paid)),
            'payment_status' => PaymentStatus::fromAmounts($owed, $paid),
        ]);
    }

    /**
     * Post a return inside the caller's transaction. $payouts receives the return's value and gives back the money
     * paid out for it (method and positive cents), each recorded as a negative payment on the sale.
     *
     * @param  list<array{sale_item_id: int, quantity: string|int|float}>  $items
     * @param  Closure(int): list<array{method: PaymentMethod, amount: int}>  $payouts
     */
    private function postReturn(Sale $sale, array $items, RefundMode $mode, string $reason, User $user, ?RegisterSession $session, Closure $payouts): SaleReturn
    {
        /** @var Collection<int, SaleItem> $saleItems */
        $saleItems = $sale->items()->with('product')->lockForUpdate()->get()->keyBy('id');
        ['lines' => $lines, 'total' => $totalCents] = $this->priceReturn($sale, $saleItems, $items);
        $rows = $payouts($totalCents);

        $return = SaleReturn::query()->create([
            'number' => $this->numbers->next('sale_return'),
            'sale_id' => $sale->id,
            'user_id' => $user->id,
            'refund_mode' => $mode,
            'total' => Money::fromCents($totalCents),
            'reason' => $reason,
        ]);

        foreach ($lines as $line) {
            $saleItem = $line['item'];
            $return->items()->create([
                'sale_item_id' => $saleItem->id,
                'quantity' => number_format($line['quantity'], 3, '.', ''),
                'amount' => Money::fromCents($line['amount']),
            ]);
            $saleItem->update(['returned_quantity' => number_format((float) $saleItem->returned_quantity + $line['quantity'], 3, '.', '')]);

            if ($saleItem->deducts_stock) {
                $this->ledger->record($sale->warehouse, $saleItem->product, StockMovementType::SaleReturn, $line['quantity'] * (float) $saleItem->conversion_factor, "Return {$return->number} for {$sale->number}", $user, $return);
            }
        }

        foreach ($rows as $row) {
            $sale->payments()->create([
                'method' => $row['method'],
                'amount' => Money::fromCents(-$row['amount']),
                'reference' => $row['method'] === PaymentMethod::Exchange ? $return->number : null,
                'notes' => $row['method'] === PaymentMethod::Exchange ? "Exchange credit from return {$return->number}" : "Refund for return {$return->number}",
                'register_session_id' => $session?->id,
                'user_id' => $user->id,
                'paid_at' => now(),
            ]);
        }

        $sale->update(['returned_total' => Money::fromCents(Money::toCents($sale->returned_total) + $totalCents)]);
        $this->refreshTotals($sale);

        return $return;
    }

    /**
     * Returns null when no override is needed; otherwise the manager who approved the discount.
     *
     * @param  PricedCart  $cart
     * @param  Override|null  $override
     */
    private function discountApprover(array $cart, User $cashier, ?array $override): ?User
    {
        $limit = (float) config('pulsar.pos.max_discount_percent');

        if ($this->pricing->discountPercent($cart) <= $limit || $cashier->can('sales.discount.override')) {
            return null;
        }

        $approver = User::query()->where('email', $override['email'] ?? '')->where('is_active', true)->first();

        if ($approver === null || ! Hash::check((string) ($override['password'] ?? ''), $approver->password) || ! $approver->can('sales.discount.override')) {
            throw ValidationException::withMessages([
                'override' => "Discounts above {$limit}% need approval from a manager. Enter their email and password.",
            ]);
        }

        return $approver;
    }

    /**
     * @param  list<TenderedPayment>  $payments
     * @return array{rows: list<array{method: PaymentMethod, amount: string, reference: string|null}>, applied: int, cash_tendered: int, change: int}
     */
    private function splitTender(array $payments, int $owed): array
    {
        $cash = 0;
        $nonCash = 0;
        $rows = [];

        foreach ($payments as $index => $payment) {
            $method = PaymentMethod::from($payment['method']);
            $cents = Money::toCents($payment['amount']);

            if ($cents <= 0) {
                continue;
            }

            if ($method->requiresReference() && empty($payment['reference'])) {
                throw ValidationException::withMessages(["payments.{$index}.reference" => "Enter the {$method->label()} reference."]);
            }

            if ($method === PaymentMethod::Cash) {
                $cash += $cents;
            } else {
                $nonCash += $cents;
                $rows[] = ['method' => $method, 'amount' => Money::fromCents($cents), 'reference' => $payment['reference'] ?? null];
            }
        }

        if ($nonCash > $owed) {
            throw ValidationException::withMessages(['payments' => 'Non-cash payments are more than the amount due. Only cash can be given change.']);
        }

        $appliedCash = min($cash, $owed - $nonCash);

        if ($appliedCash > 0) {
            $rows[] = ['method' => PaymentMethod::Cash, 'amount' => Money::fromCents($appliedCash), 'reference' => null];
        }

        return [
            'rows' => $rows,
            'applied' => $nonCash + $appliedCash,
            'cash_tendered' => $cash,
            'change' => $cash - $appliedCash,
        ];
    }

    private function ensureCanCharge(?Customer $customer, int $balance): void
    {
        if ($customer === null) {
            throw ValidationException::withMessages(['payments' => 'Walk-in sales must be paid in full. Choose a customer to charge the balance to their account.']);
        }

        $limit = Money::toCents($customer->credit_limit);

        if ($limit === 0) {
            return;
        }

        $outstanding = $this->sumCents(Sale::query()->outstanding()->where('customer_id', $customer->id)->pluck('balance')->all());

        if ($outstanding + $balance > $limit) {
            throw ValidationException::withMessages([
                'customer_id' => sprintf(
                    '%s would go over their credit limit of %s (current balance %s).',
                    $customer->name,
                    Money::fromCents($limit),
                    Money::fromCents($outstanding),
                ),
            ]);
        }
    }

    /**
     * What a return of these items would be worth, without posting it.
     *
     * @param  list<array{sale_item_id: int, quantity: string|int|float}>  $items
     */
    public function returnValueCents(Sale $sale, array $items): int
    {
        /** @var Collection<int, SaleItem> $saleItems */
        $saleItems = $sale->items()->get()->keyBy('id');

        return $this->priceReturn($sale, $saleItems, $items)['total'];
    }

    /**
     * Credit the unpaid balance when it covers the return; otherwise the money has to be paid back.
     */
    public function refundModeFor(Sale $sale, int $returnCents): RefundMode
    {
        return $returnCents <= Money::toCents($sale->balance) ? RefundMode::Credit : RefundMode::Cash;
    }

    /**
     * @param  Collection<int, SaleItem>  $saleItems
     * @param  list<array{sale_item_id: int, quantity: string|int|float}>  $items
     * @return array{lines: list<array{item: SaleItem, quantity: float, amount: int}>, total: int}
     */
    private function priceReturn(Sale $sale, Collection $saleItems, array $items): array
    {
        $orderFactor = $this->orderDiscountFactor($sale);
        $lines = [];
        $total = 0;

        foreach ($items as $index => $item) {
            /** @var SaleItem|null $saleItem */
            $saleItem = $saleItems->get($item['sale_item_id']);
            $quantity = round((float) $item['quantity'], 3);

            if ($saleItem === null) {
                throw ValidationException::withMessages(["items.{$index}.sale_item_id" => 'This item is not on the sale.']);
            }

            if ($quantity <= 0 || $quantity > $saleItem->returnableQuantity()) {
                throw ValidationException::withMessages(["items.{$index}.quantity" => "You can return at most {$saleItem->returnableQuantity()} {$saleItem->unit_name}."]);
            }

            $lineShare = Money::toCents($saleItem->line_total) * $quantity / (float) $saleItem->quantity;
            $amount = (int) round($lineShare * $orderFactor);
            $total += $amount;
            $lines[] = ['item' => $saleItem, 'quantity' => $quantity, 'amount' => $amount];
        }

        return ['lines' => $lines, 'total' => $total];
    }

    /**
     * Share of each line total the customer kept paying after the order-level discount.
     * E.g. lines worth 1,000 with a 100 order discount → every line is refunded at 90%.
     */
    private function orderDiscountFactor(Sale $sale): float
    {
        $lineDiscounts = $this->sumCents($sale->items()->pluck('discount_amount')->all());
        $lineTotals = Money::toCents($sale->subtotal) - $lineDiscounts;
        $orderDiscount = Money::toCents($sale->discount_total) - $lineDiscounts;

        return $lineTotals > 0 ? ($lineTotals - $orderDiscount) / $lineTotals : 1.0;
    }

    private function ensureRefundable(Sale $sale, RefundMode $mode, int $amount): void
    {
        if ($mode === RefundMode::Credit && $amount > Money::toCents($sale->balance)) {
            throw ValidationException::withMessages(['refund_mode' => 'Credit can only be used up to the unpaid balance. Refund the rest in cash or another method.']);
        }

        if ($mode !== RefundMode::Credit && $amount > Money::toCents($sale->amount_paid)) {
            throw ValidationException::withMessages(['refund_mode' => 'The refund is more than what was paid. Use credit to reduce the balance instead.']);
        }
    }

    private function ensureCompleted(Sale $sale): void
    {
        if ($sale->isVoided()) {
            throw ValidationException::withMessages(['sale' => "Sale {$sale->number} has been voided."]);
        }
    }

    private function ensurePending(VoidRequest $request): void
    {
        if ($request->status !== VoidRequestStatus::Pending) {
            throw ValidationException::withMessages(['request' => 'This void request has already been reviewed.']);
        }
    }

    /**
     * @param  array<int, mixed>  $amounts
     */
    private function sumCents(array $amounts): int
    {
        return array_sum(array_map(fn (mixed $amount): int => Money::toCents(is_numeric($amount) ? $amount : 0), $amounts));
    }
}
