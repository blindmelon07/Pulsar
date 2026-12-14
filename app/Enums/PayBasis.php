<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * How an employee's rate is expressed: per day worked, or a fixed monthly salary.
 */
enum PayBasis: string
{
    use HasOptions;

    case Daily = 'daily';
    case Monthly = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::Daily => 'Daily rate',
            self::Monthly => 'Monthly salary',
        };
    }
}
