<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * pending → picked → loaded → in_transit (follows the trip) → delivered / partially_delivered / failed.
 * When the trip completes, undelivered goods go back to stock and a failed delivery becomes returned.
 */
enum DeliveryStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case Picked = 'picked';
    case Loaded = 'loaded';
    case InTransit = 'in_transit';
    case Delivered = 'delivered';
    case PartiallyDelivered = 'partially_delivered';
    case Failed = 'failed';
    case Returned = 'returned';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'Pending',
            self::Picked => 'Picked',
            self::Loaded => 'Loaded',
            self::InTransit => 'In transit',
            self::Delivered => 'Delivered',
            self::PartiallyDelivered => 'Partially delivered',
            self::Failed => 'Failed',
            self::Returned => 'Returned to stock',
        };
    }

    public function isOpen(): bool
    {
        return in_array($this, [self::Pending, self::Picked, self::Loaded, self::InTransit], true);
    }

    public static function forTrip(TripStatus $status): ?self
    {
        return match ($status) {
            TripStatus::Picked => self::Picked,
            TripStatus::Loaded => self::Loaded,
            TripStatus::InProgress => self::InTransit,
            default => null,
        };
    }
}
