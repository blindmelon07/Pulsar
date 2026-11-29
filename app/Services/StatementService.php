<?php

namespace App\Services;

use App\Enums\SaleStatus;
use App\Models\Customer;
use App\Models\GoodsReceipt;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Statements of account. Voided sales and everything attached to them are left out entirely.
 *
 * Customer: sales are charges; payments, returns and credits reduce the balance; refunds paid out add back.
 * Supplier: goods receipts are charges; supplier payments reduce the balance.
 *
 * @phpstan-type Entry array{date: string, type: string, reference: string, description: string, link_type: string, link_id: int, charge: int, credit: int}
 * @phpstan-type Line array{date: string, type: string, reference: string, description: string, link_type: string, link_id: int, charge: string, credit: string, balance: string}
 * @phpstan-type Statement array{from: string, to: string, opening_balance: string, lines: list<Line>, total_charges: string, total_credits: string, closing_balance: string}
 * @phpstan-type Aging array{current: string, days_1_30: string, days_31_60: string, days_61_90: string, over_90: string, total: string}
 */
class StatementService
{
    /**
     * @return Statement
     */
    public function forCustomer(Customer $customer, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $sales = Sale::query()
            ->where('customer_id', $customer->id)
            ->where('status', SaleStatus::Completed)
            ->get(['id', 'number', 'sold_at', 'amount_due', 'reference_number']);
        $saleIds = $sales->pluck('id');
        $saleNumbers = $sales->pluck('number', 'id');

        $entries = collect();

        foreach ($sales as $sale) {
            $entries->push($this->entry($sale->sold_at, 'Sale', $sale->number, $sale->reference_number ? "Ref {$sale->reference_number}" : 'Sales invoice', 'sale', $sale->id, Money::toCents($sale->amount_due), 0));
        }

        Payment::query()
            ->where('payable_type', (new Sale)->getMorphClass())
            ->whereIn('payable_id', $saleIds)
            ->get(['payable_id', 'method', 'amount', 'reference', 'paid_at'])
            ->each(function (Payment $payment) use ($entries, $saleNumbers): void {
                $cents = Money::toCents($payment->amount);
                $isRefund = $cents < 0;
                $entries->push($this->entry(
                    $payment->paid_at,
                    $isRefund ? 'Refund' : 'Payment',
                    (string) $saleNumbers[$payment->payable_id],
                    trim($payment->method->label().' '.($payment->reference ?? '')),
                    'sale',
                    $payment->payable_id,
                    $isRefund ? -$cents : 0,
                    $isRefund ? 0 : $cents,
                ));
            });

        SaleReturn::query()
            ->whereIn('sale_id', $saleIds)
            ->get(['id', 'number', 'sale_id', 'total', 'reason', 'created_at'])
            ->each(function (SaleReturn $return) use ($entries, $saleNumbers): void {
                $entries->push($this->entry($return->created_at ?? now(), 'Return', $return->number, "For {$saleNumbers[$return->sale_id]}: {$return->reason}", 'sale', $return->sale_id, 0, Money::toCents($return->total)));
            });

        return $this->build($entries, $from, $to);
    }

    /**
     * @return Statement
     */
    public function forSupplier(Supplier $supplier, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $entries = collect();

        GoodsReceipt::query()
            ->whereHas('purchaseOrder', fn ($query) => $query->where('supplier_id', $supplier->id))
            ->with('purchaseOrder:id,number')
            ->get()
            ->each(function (GoodsReceipt $receipt) use ($entries): void {
                $description = 'Goods received on '.$receipt->purchaseOrder->number.($receipt->supplier_invoice_number ? ", SI {$receipt->supplier_invoice_number}" : '');
                $entries->push($this->entry($receipt->received_date, 'Receipt', $receipt->number, $description, 'purchase_order', $receipt->purchase_order_id, Money::toCents($receipt->total), 0));
            });

        SupplierPayment::query()
            ->where('supplier_id', $supplier->id)
            ->with('purchaseOrder:id,number')
            ->get()
            ->each(function (SupplierPayment $payment) use ($entries): void {
                $description = trim($payment->method->label().' '.($payment->reference ?? '')).' for '.$payment->purchaseOrder->number;
                $entries->push($this->entry($payment->paid_date, 'Payment', $payment->number, $description, 'purchase_order', $payment->purchase_order_id, 0, Money::toCents($payment->amount)));
            });

        return $this->build($entries, $from, $to);
    }

    /**
     * Unpaid sale balances bucketed by how many days past the due date they are on the given day.
     *
     * @return Aging
     */
    public function customerAging(Customer $customer, CarbonImmutable $asOf): array
    {
        $buckets = ['current' => 0, 'days_1_30' => 0, 'days_31_60' => 0, 'days_61_90' => 0, 'over_90' => 0];

        Sale::query()->outstanding()
            ->where('customer_id', $customer->id)
            ->whereDate('sold_at', '<=', $asOf->toDateString())
            ->get(['sold_at', 'due_date', 'balance'])
            ->each(function (Sale $sale) use (&$buckets, $asOf): void {
                $due = CarbonImmutable::parse(($sale->due_date ?? $sale->sold_at)->toDateString());
                $daysLate = (int) $due->diffInDays($asOf->startOfDay(), false);
                $bucket = match (true) {
                    $daysLate <= 0 => 'current',
                    $daysLate <= 30 => 'days_1_30',
                    $daysLate <= 60 => 'days_31_60',
                    $daysLate <= 90 => 'days_61_90',
                    default => 'over_90',
                };
                $buckets[$bucket] += Money::toCents($sale->balance);
            });

        return [
            'current' => Money::fromCents($buckets['current']),
            'days_1_30' => Money::fromCents($buckets['days_1_30']),
            'days_31_60' => Money::fromCents($buckets['days_31_60']),
            'days_61_90' => Money::fromCents($buckets['days_61_90']),
            'over_90' => Money::fromCents($buckets['over_90']),
            'total' => Money::fromCents(array_sum($buckets)),
        ];
    }

    /**
     * @return Entry
     */
    private function entry(\DateTimeInterface $date, string $type, string $reference, string $description, string $linkType, int $linkId, int $charge, int $credit): array
    {
        return [
            'date' => CarbonImmutable::instance($date)->toDateTimeString(),
            'type' => $type,
            'reference' => $reference,
            'description' => $description,
            'link_type' => $linkType,
            'link_id' => $linkId,
            'charge' => $charge,
            'credit' => $credit,
        ];
    }

    /**
     * @param  Collection<int, Entry>  $entries
     * @return Statement
     */
    private function build(Collection $entries, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $start = $from->startOfDay()->toDateTimeString();
        $end = $to->endOfDay()->toDateTimeString();
        $sorted = $entries->sortBy([['date', 'asc'], ['charge', 'desc']])->values();

        $opening = $sorted->filter(fn (array $entry): bool => $entry['date'] < $start)
            ->sum(fn (array $entry): int => $entry['charge'] - $entry['credit']);

        $balance = $opening;
        $charges = 0;
        $credits = 0;
        $lines = [];

        foreach ($sorted as $entry) {
            if ($entry['date'] < $start || $entry['date'] > $end) {
                continue;
            }

            $balance += $entry['charge'] - $entry['credit'];
            $charges += $entry['charge'];
            $credits += $entry['credit'];
            $lines[] = [
                ...$entry,
                'charge' => Money::fromCents($entry['charge']),
                'credit' => Money::fromCents($entry['credit']),
                'balance' => Money::fromCents($balance),
            ];
        }

        return [
            'from' => $from->toDateString(),
            'to' => $to->toDateString(),
            'opening_balance' => Money::fromCents($opening),
            'lines' => $lines,
            'total_charges' => Money::fromCents($charges),
            'total_credits' => Money::fromCents($credits),
            'closing_balance' => Money::fromCents($balance),
        ];
    }
}
