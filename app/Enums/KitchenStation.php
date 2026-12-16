<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Where an ordered item is prepared. Products without a station are handed over directly, with no ticket.
 */
enum KitchenStation: string
{
    use HasOptions;

    case Kitchen = 'kitchen';
    case Bar = 'bar';

    public function label(): string
    {
        return match ($this) {
            self::Kitchen => 'Kitchen',
            self::Bar => 'Bar',
        };
    }
}
