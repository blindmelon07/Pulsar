<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PaymentMethod: string
{
    use HasOptions;

    case Cash = 'cash';
    case GCash = 'gcash';
    case Card = 'card';
    case BankTransfer = 'bank_transfer';
    case Cheque = 'cheque';
    /** Value of returned items carried from the original sale to the replacement sale of an exchange. Internal only. */
    case Exchange = 'exchange';

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash',
            self::GCash => 'GCash',
            self::Card => 'Card',
            self::BankTransfer => 'Bank transfer',
            self::Cheque => 'Cheque',
            self::Exchange => 'Exchange credit',
        };
    }

    /**
     * Whether a reference (GCash ref, cheque number...) must be recorded.
     */
    public function requiresReference(): bool
    {
        return $this !== self::Cash && $this !== self::Exchange;
    }

    /**
     * Methods people can pick; exchange credit is only ever posted by an exchange.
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
