<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum VehicleType: string
{
    use HasOptions;

    case Van = 'van';
    case Truck = 'truck';
    case Motorcycle = 'motorcycle';

    public function label(): string
    {
        return match ($this) {
            self::Van => 'Van',
            self::Truck => 'Truck',
            self::Motorcycle => 'Motorcycle',
        };
    }
}
