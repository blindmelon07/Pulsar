<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum DiningOrderType: string
{
    use HasOptions;

    case DineIn = 'dine_in';
    case Tab = 'tab';
    case Takeout = 'takeout';

    public function label(): string
    {
        return match ($this) {
            self::DineIn => 'Dine-in',
            self::Tab => 'Bar tab',
            self::Takeout => 'Takeout',
        };
    }
}
