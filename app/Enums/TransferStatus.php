<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum TransferStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case InTransit = 'in_transit';
    case Received = 'received';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::InTransit => 'In transit',
            self::Received => 'Received',
            self::Cancelled => 'Cancelled',
        };
    }
}
