<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum StockCountStatus: string
{
    use HasOptions;

    case Counting = 'counting';
    case Submitted = 'submitted';
    case Approved = 'approved';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::Counting => 'Counting',
            self::Submitted => 'Awaiting approval',
            self::Approved => 'Approved',
            self::Rejected => 'Rejected',
        };
    }
}
