<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * A regular run pays one period from attendance; a 13th month run pays one twelfth of the basic pay earned
 * in the calendar year, less any 13th month pay already given that year. A final pay run settles one separated
 * employee: last salary, prorated 13th month, unused leave converted to cash, loan balances and year-end tax.
 */
enum PayrollKind: string
{
    use HasOptions;

    case Regular = 'regular';
    case ThirteenthMonth = 'thirteenth_month';
    case FinalPay = 'final_pay';

    public function label(): string
    {
        return match ($this) {
            self::Regular => 'Regular payroll',
            self::ThirteenthMonth => '13th month pay',
            self::FinalPay => 'Final pay',
        };
    }
}
