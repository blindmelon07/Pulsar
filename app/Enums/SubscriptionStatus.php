<?php

namespace App\Enums;

enum SubscriptionStatus: string
{
    case Trialing = 'trialing';
    case Active = 'active';
    case Grace = 'grace';
    case ReadOnly = 'read_only';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Trialing => 'Free trial',
            self::Active => 'Active',
            self::Grace => 'Payment overdue',
            self::ReadOnly => 'Expired (read-only)',
            self::Suspended => 'Suspended',
        };
    }

    /**
     * Whether the business can still record anything.
     */
    public function allowsChanges(): bool
    {
        return in_array($this, [self::Trialing, self::Active, self::Grace], true);
    }
}
