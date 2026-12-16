<?php

namespace App\Enums;

/**
 * new (not sent yet) → sent → preparing → ready → served. Anything not yet paid can also be cancelled.
 */
enum DiningItemStatus: string
{
    case New = 'new';
    case Sent = 'sent';
    case Preparing = 'preparing';
    case Ready = 'ready';
    case Served = 'served';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::New => 'Not sent',
            self::Sent => 'Sent',
            self::Preparing => 'Preparing',
            self::Ready => 'Ready',
            self::Served => 'Served',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * The next step once an item has been sent to its station.
     */
    public function next(): ?self
    {
        return match ($this) {
            self::Sent => self::Preparing,
            self::Preparing => self::Ready,
            self::Ready => self::Served,
            default => null,
        };
    }

    /**
     * Statuses shown on the kitchen and bar screens.
     *
     * @return list<self>
     */
    public static function inKitchen(): array
    {
        return [self::Sent, self::Preparing, self::Ready];
    }
}
