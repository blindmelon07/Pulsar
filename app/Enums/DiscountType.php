<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum DiscountType: string
{
    use HasOptions;

    case Flat = 'flat';
    case Percent = 'percent';

    public function label(): string
    {
        return match ($this) {
            self::Flat => 'Amount (₱)',
            self::Percent => 'Percent (%)',
        };
    }
}
