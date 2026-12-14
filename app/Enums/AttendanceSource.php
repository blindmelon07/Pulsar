<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum AttendanceSource: string
{
    use HasOptions;

    case Clock = 'clock';
    case Manual = 'manual';

    public function label(): string
    {
        return match ($this) {
            self::Clock => 'Time clock',
            self::Manual => 'Manual entry',
        };
    }
}
