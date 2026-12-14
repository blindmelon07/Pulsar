<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Whether a loan is fully paid is worked out from its balance; only cancelling is stored.
 */
enum LoanStatus: string
{
    use HasOptions;

    case Active = 'active';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Active',
            self::Cancelled => 'Cancelled',
        };
    }
}
