<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * What the business runs. Restaurant/bar adds tables, orders, kitchen tickets, the menu and modifiers to the app.
 */
enum BusinessType: string
{
    use HasOptions;

    case Retail = 'retail';
    case Restaurant = 'restaurant';

    public function label(): string
    {
        return match ($this) {
            self::Retail => 'Retail or distribution',
            self::Restaurant => 'Restaurant or bar',
        };
    }
}
