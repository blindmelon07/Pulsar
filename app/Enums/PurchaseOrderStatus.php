<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PurchaseOrderStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Ordered = 'ordered';
    case PartiallyReceived = 'partially_received';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Ordered => 'Ordered',
            self::PartiallyReceived => 'Partially received',
            self::Received => 'Received',
            self::Cancelled => 'Cancelled',
        };
    }

    public function canReceive(): bool
    {
        return in_array($this, [self::Ordered, self::PartiallyReceived], true);
    }

    public function canPay(): bool
    {
        return in_array($this, [self::Ordered, self::PartiallyReceived, self::Received], true);
    }
}
