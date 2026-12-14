<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum HolidayType: string
{
    use HasOptions;

    case Regular = 'regular';
    case Special = 'special';

    public function label(): string
    {
        return match ($this) {
            self::Regular => 'Regular holiday',
            self::Special => 'Special non-working day',
        };
    }
}
