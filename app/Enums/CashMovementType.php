<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Cash added to or taken from a register drawer outside of sales (change fund top-up, pull-out, petty cash).
 */
enum CashMovementType: string
{
    use HasOptions;

    case CashIn = 'cash_in';
    case CashOut = 'cash_out';

    public function label(): string
    {
        return match ($this) {
            self::CashIn => 'Cash in',
            self::CashOut => 'Cash out',
        };
    }
}
