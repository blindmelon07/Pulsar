<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum SaleStatus: string
{
    use HasOptions;

    case Completed = 'completed';
    case Voided = 'voided';

    public function label(): string
    {
        return match ($this) {
            self::Completed => 'Completed',
            self::Voided => 'Voided',
        };
    }
}
