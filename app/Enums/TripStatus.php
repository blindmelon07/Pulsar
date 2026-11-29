<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * planned → picked → loaded → in_progress → completed (or cancelled before it starts).
 */
enum TripStatus: string
{
    use HasOptions;

    case Planned = 'planned';
    case Picked = 'picked';
    case Loaded = 'loaded';
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Planned => 'Planned',
            self::Picked => 'Picked',
            self::Loaded => 'Loaded',
            self::InProgress => 'On the road',
            self::Completed => 'Completed',
            self::Cancelled => 'Cancelled',
        };
    }

    /**
     * Deliveries and stops can still be added or removed.
     */
    public function isEditable(): bool
    {
        return in_array($this, [self::Planned, self::Picked, self::Loaded], true);
    }

    public function next(): ?self
    {
        return match ($this) {
            self::Planned => self::Picked,
            self::Picked => self::Loaded,
            self::Loaded => self::InProgress,
            self::InProgress => self::Completed,
            default => null,
        };
    }
}
