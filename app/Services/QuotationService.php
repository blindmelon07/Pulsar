<?php

namespace App\Services;

use App\Enums\PaymentMethod;
use App\Enums\QuotationStatus;
use App\Models\Agent;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Quotation lifecycle: draft → approved (or rejected) → converted to a sale at the quoted prices.
 *
 * @phpstan-import-type CartItem from CartPricing
 * @phpstan-import-type Adjustments from CartPricing
 */
class QuotationService
{
    public function __construct(
        private CartPricing $pricing,
        private DocumentNumber $numbers,
        private SaleService $sales,
    ) {}

    /**
     * Create or update a quotation. Saving always sends it back for approval.
     *
     * @param  array{customer_id: int, valid_until?: string|null, notes?: string|null, items: list<CartItem>}&Adjustments  $data
     */
    public function save(?Quotation $quotation, array $data, User $user): Quotation
    {
        if ($quotation !== null && ! $quotation->status->isEditable()) {
            throw ValidationException::withMessages(['quotation' => 'Only quotations awaiting approval or rejected ones can be edited.']);
        }

        $cart = $this->pricing->price($data['items'], [...$data, 'surcharge' => 0, 'withholding_tax' => 0]);

        return DB::transaction(function () use ($quotation, $data, $user, $cart): Quotation {
            $attributes = [
                'customer_id' => $data['customer_id'],
                'status' => QuotationStatus::Draft,
                'valid_until' => $data['valid_until'] ?? null,
                'subtotal' => Money::fromCents($cart['subtotal']),
                'discount_total' => Money::fromCents($cart['discount_total']),
                'order_discount_type' => $cart['order_discount_type'],
                'order_discount_value' => Money::fromCents($cart['order_discount_value']),
                'delivery_fee' => Money::fromCents($cart['delivery_fee']),
                'total' => Money::fromCents($cart['total']),
                'notes' => $data['notes'] ?? null,
                'approved_by' => null,
                'approved_at' => null,
            ];

            if ($quotation === null) {
                $quotation = Quotation::query()->create([...$attributes, 'number' => $this->numbers->next('quotation'), 'user_id' => $user->id]);
            } else {
                $quotation->update($attributes);
                $quotation->items()->delete();
            }

            foreach ($cart['lines'] as $line) {
                $quotation->items()->create([
                    'product_id' => $line['product']->id,
                    'product_unit_id' => $line['product_unit_id'],
                    'unit_name' => $line['unit_name'],
                    'conversion_factor' => $line['conversion_factor'],
                    'quantity' => $line['quantity'],
                    'unit_price' => Money::fromCents($line['unit_price']),
                    'discount_type' => $line['discount_type'],
                    'discount_value' => Money::fromCents($line['discount_value']),
                    'discount_amount' => Money::fromCents($line['discount_amount']),
                    'line_total' => Money::fromCents($line['line_total']),
                ]);
            }

            return $quotation;
        });
    }

    public function approve(Quotation $quotation, User $approver): Quotation
    {
        $this->ensureStatus($quotation, QuotationStatus::Draft, 'Only quotations awaiting approval can be approved.');

        $quotation->update(['status' => QuotationStatus::Approved, 'approved_by' => $approver->id, 'approved_at' => now()]);

        return $quotation;
    }

    public function reject(Quotation $quotation, User $approver): Quotation
    {
        $this->ensureStatus($quotation, QuotationStatus::Draft, 'Only quotations awaiting approval can be rejected.');

        $quotation->update(['status' => QuotationStatus::Rejected, 'approved_by' => $approver->id, 'approved_at' => now()]);

        return $quotation;
    }

    public function recordDownPayment(Quotation $quotation, PaymentMethod $method, string|int|float $amount, ?string $reference, User $user, ?RegisterSession $session): Payment
    {
        $this->ensureStatus($quotation, QuotationStatus::Approved, 'Down payments can only be taken on approved quotations.');
        $cents = Money::toCents($amount);
        $alreadyPaid = $quotation->payments()->get(['amount'])->sum(fn (Payment $payment): int => Money::toCents($payment->amount));

        if ($cents <= 0 || $alreadyPaid + $cents > Money::toCents($quotation->total)) {
            throw ValidationException::withMessages(['amount' => 'The down payment must be more than zero and cannot exceed the quotation total.']);
        }

        if ($method->requiresReference() && empty($reference)) {
            throw ValidationException::withMessages(['reference' => "Enter the {$method->label()} reference."]);
        }

        return $quotation->payments()->create([
            'method' => $method,
            'amount' => Money::fromCents($cents),
            'reference' => $reference,
            'notes' => "Down payment for {$quotation->number}",
            'register_session_id' => $session?->id,
            'user_id' => $user->id,
            'paid_at' => now(),
        ]);
    }

    /**
     * Turn an approved quotation into a sale at the quoted prices. Down payments carry over; the rest is charged.
     */
    public function convert(Quotation $quotation, User $user, Warehouse $warehouse): Sale
    {
        $this->ensureStatus($quotation, QuotationStatus::Approved, 'Only approved quotations can be converted to a sale.');

        return DB::transaction(function () use ($quotation, $user, $warehouse): Sale {
            $items = array_values($quotation->items()->get()->map(fn ($item): array => [
                'product_id' => $item->product_id,
                'product_unit_id' => $item->product_unit_id,
                'quantity' => $item->quantity,
                'unit_price' => $item->unit_price,
                'discount_type' => $item->discount_type?->value,
                'discount_value' => $item->discount_value,
            ])->all());

            $sale = $this->sales->create([
                'customer_id' => $quotation->customer_id,
                'agent_id' => Agent::query()->where('user_id', $quotation->user_id)->value('id'),
                'reference_number' => $quotation->number,
                'items' => $items,
                'order_discount_type' => $quotation->order_discount_type?->value,
                'order_discount_value' => $quotation->order_discount_value,
                'delivery_fee' => $quotation->delivery_fee,
            ], $user, $warehouse, quotation: $quotation);

            $quotation->update(['status' => QuotationStatus::Converted, 'sale_id' => $sale->id]);

            return $sale;
        });
    }

    private function ensureStatus(Quotation $quotation, QuotationStatus $expected, string $message): void
    {
        if ($quotation->status !== $expected) {
            throw ValidationException::withMessages(['quotation' => $message]);
        }
    }
}
