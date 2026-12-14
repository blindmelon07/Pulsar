<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Payroll runs move draft → finalized → paid. A finalized run can be reopened until it is paid.
 */
enum PayrollStatus: string
{
    use HasOptions;

    case Draft = 'draft';
    case Finalized = 'finalized';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Finalized => 'Finalized',
            self::Paid => 'Paid',
        };
    }
}
