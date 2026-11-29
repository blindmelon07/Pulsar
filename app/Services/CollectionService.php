<?php

namespace App\Services;

use App\Enums\ChequeStatus;
use App\Enums\PaymentMethod;
use App\Models\Agent;
use App\Models\Cheque;
use App\Models\Customer;
use App\Models\Payment;
use App\Models\Sale;
use App\Support\Money;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Field collections: money an agent receives from a customer, applied to their open invoices.
 * Each invoice gets a sale payment right away (so balances and statements are current) and stays with the agent
 * until it is remitted to a cashier. One cheque can cover several invoices.
 *
 * @phpstan-type Allocation array{sale_id: int, amount: string}
 * @phpstan-type ChequeData array{bank: string, cheque_number: string, cheque_date: string}
 * @phpstan-type CollectionData array{method: string, reference: string|null, or_number: string, allocations: list<Allocation>, cheque: ChequeData|null, latitude: string|null, longitude: string|null}
 */
class CollectionService
{
    public function __construct(private SaleService $sales) {}

    /**
     * Open invoices of a customer, oldest due first.
     *
     * @return Collection<int, Sale>
     */
    public function openInvoices(Customer $customer): Collection
    {
        return Sale::query()->outstanding()
            ->where('customer_id', $customer->id)
            ->orderByRaw('COALESCE(due_date, sold_at)')
            ->get(['id', 'number', 'sold_at', 'due_date', 'amount_due', 'balance']);
    }

    /**
     * @param  CollectionData  $data
     * @return list<Payment>
     */
    public function collect(Agent $agent, Customer $customer, array $data): array
    {
        $method = PaymentMethod::from($data['method']);
        $allocations = array_values(array_filter($data['allocations'], fn (array $allocation): bool => Money::toCents($allocation['amount']) > 0));

        if ($allocations === []) {
            throw ValidationException::withMessages(['allocations' => 'Enter an amount for at least one invoice.']);
        }

        if ($method === PaymentMethod::Cheque && $data['cheque'] === null) {
            throw ValidationException::withMessages(['cheque.bank' => 'Enter the cheque details.']);
        }

        if ($method !== PaymentMethod::Cash && $method !== PaymentMethod::Cheque && empty($data['reference'])) {
            throw ValidationException::withMessages(['reference' => "Enter the {$method->label()} reference."]);
        }

        return DB::transaction(function () use ($agent, $customer, $data, $method, $allocations): array {
            $sales = Sale::query()->whereIn('id', array_column($allocations, 'sale_id'))->lockForUpdate()->get()->keyBy('id');
            $total = array_sum(array_map(fn (array $allocation): int => Money::toCents($allocation['amount']), $allocations));

            $cheque = $method === PaymentMethod::Cheque && $data['cheque'] !== null ? Cheque::query()->create([
                'customer_id' => $customer->id,
                'received_by' => $agent->user_id,
                'bank' => $data['cheque']['bank'],
                'cheque_number' => $data['cheque']['cheque_number'],
                'cheque_date' => $data['cheque']['cheque_date'],
                'amount' => Money::fromCents($total),
                'status' => ChequeStatus::Pending,
            ]) : null;

            $payments = [];

            foreach ($allocations as $index => $allocation) {
                /** @var Sale|null $sale */
                $sale = $sales->get($allocation['sale_id']);

                if ($sale === null || $sale->customer_id !== $customer->id) {
                    throw ValidationException::withMessages(["allocations.{$index}.sale_id" => 'That invoice does not belong to this customer.']);
                }

                $payment = $this->sales->recordPayment($sale, $method, $allocation['amount'], $data['reference'] ?? $cheque?->cheque_number, $agent->user, null);
                $payment->update([
                    'or_number' => $data['or_number'],
                    'cheque_id' => $cheque?->id,
                    'latitude' => $data['latitude'],
                    'longitude' => $data['longitude'],
                ]);
                $payments[] = $payment;
            }

            return $payments;
        });
    }

    /**
     * A bounced cheque reverses every invoice payment made with it, so the customer owes the money again.
     */
    public function bounceCheque(Cheque $cheque, string $notes): Cheque
    {
        if ($cheque->status === ChequeStatus::Bounced || $cheque->status === ChequeStatus::Cleared) {
            throw ValidationException::withMessages(['cheque' => 'Only cheques on hand or deposited can bounce.']);
        }

        return DB::transaction(function () use ($cheque, $notes): Cheque {
            foreach ($cheque->payments()->where('amount', '>', 0)->with('payable')->get() as $payment) {
                /** @var Sale $sale */
                $sale = $payment->payable;
                $sale->payments()->create([
                    'method' => PaymentMethod::Cheque,
                    'amount' => Money::fromCents(-Money::toCents($payment->amount)),
                    'reference' => $cheque->cheque_number,
                    'cheque_id' => $cheque->id,
                    'notes' => "Bounced cheque {$cheque->bank} #{$cheque->cheque_number}",
                    'user_id' => $payment->user_id,
                    'remittance_id' => $payment->remittance_id,
                    'paid_at' => now(),
                ]);

                if (! $sale->isVoided()) {
                    $this->sales->refreshTotals($sale);
                }
            }

            $cheque->update(['status' => ChequeStatus::Bounced, 'bounced_at' => now(), 'notes' => $notes]);

            return $cheque;
        });
    }

    public function depositCheque(Cheque $cheque): Cheque
    {
        if ($cheque->status !== ChequeStatus::Pending) {
            throw ValidationException::withMessages(['cheque' => 'Only cheques on hand can be deposited.']);
        }

        if ($cheque->isPostDated()) {
            throw ValidationException::withMessages(['cheque' => "This cheque is dated {$cheque->cheque_date->toDateString()} and cannot be deposited yet."]);
        }

        $cheque->update(['status' => ChequeStatus::Deposited, 'deposited_at' => now()]);

        return $cheque;
    }

    public function clearCheque(Cheque $cheque): Cheque
    {
        if ($cheque->status !== ChequeStatus::Deposited) {
            throw ValidationException::withMessages(['cheque' => 'Only deposited cheques can clear.']);
        }

        $cheque->update(['status' => ChequeStatus::Cleared, 'cleared_at' => now()]);

        return $cheque;
    }
}
