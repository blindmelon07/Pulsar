<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * How the value of returned items goes back to the customer.
 * Credit lowers the unpaid balance of the sale instead of paying money out.
 */
enum RefundMode: string
{
    use HasOptions;

    case Cash = 'cash';
    case GCash = 'gcash';
    case BankTransfer = 'bank_transfer';
    case Credit = 'credit';
    /** The value paid for replacement items (see SaleService::exchange). Not offered on plain returns. */
    case Exchange = 'exchange';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash refund',
            self::GCash => 'GCash refund',
            self::BankTransfer => 'Bank transfer refund',
            self::Credit => 'Credit to balance',
            self::Exchange => 'Exchange',
        };
    }

    public function paymentMethod(): ?PaymentMethod
    {
        return match ($this) {
            self::Cash => PaymentMethod::Cash,
            self::GCash => PaymentMethod::GCash,
            self::BankTransfer => PaymentMethod::BankTransfer,
            self::Credit => null,
            self::Exchange => PaymentMethod::Exchange,
        };
    }

    /**
     * Modes people can pick for a plain return.
     *
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_values(array_filter(
            array_map(fn (self $case): array => ['value' => $case->value, 'label' => $case->label()], self::cases()),
            fn (array $option): bool => $option['value'] !== self::Exchange->value,
        ));
    }
}
