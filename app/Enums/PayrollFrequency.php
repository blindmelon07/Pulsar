<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PayrollFrequency: string
{
    use HasOptions;

    case SemiMonthly = 'semi_monthly';
    case Monthly = 'monthly';

    public function label(): string
    {
        return match ($this) {
            self::SemiMonthly => 'Semi-monthly',
            self::Monthly => 'Monthly',
        };
    }

    public function periodsPerYear(): int
    {
        return match ($this) {
            self::SemiMonthly => 24,
            self::Monthly => 12,
        };
    }

    /**
     * Share of a monthly salary paid in one period.
     */
    public function shareOfMonth(): float
    {
        return 12 / $this->periodsPerYear();
    }
}
