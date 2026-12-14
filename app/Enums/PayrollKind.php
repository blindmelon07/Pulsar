<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * A regular run pays one period from attendance; a 13th month run pays one twelfth of the basic pay earned
 * in the calendar year, less any 13th month pay already given that year.
 */
enum PayrollKind: string
{
    use HasOptions;

    case Regular = 'regular';
    case ThirteenthMonth = 'thirteenth_month';

    public function label(): string
    {
        return match ($this) {
            self::Regular => 'Regular payroll',
            self::ThirteenthMonth => '13th month pay',
        };
    }
}
