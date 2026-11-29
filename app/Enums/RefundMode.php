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

    public function label(): string
    {
        return match ($this) {
            self::Cash => 'Cash refund',
            self::GCash => 'GCash refund',
            self::BankTransfer => 'Bank transfer refund',
            self::Credit => 'Credit to balance',
        };
    }

    public function paymentMethod(): ?PaymentMethod
    {
        return match ($this) {
            self::Cash => PaymentMethod::Cash,
            self::GCash => PaymentMethod::GCash,
            self::BankTransfer => PaymentMethod::BankTransfer,
            self::Credit => null,
        };
    }
}
