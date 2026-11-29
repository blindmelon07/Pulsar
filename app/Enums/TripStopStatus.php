<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum TripStopStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case Visited = 'visited';
    case Skipped = 'skipped';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Visited => 'Visited',
            self::Skipped => 'Skipped',
        };
    }
}
