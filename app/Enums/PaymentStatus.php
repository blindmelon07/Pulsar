<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PaymentStatus: string
{
    use HasOptions;

    case Unpaid = 'unpaid';
    case Partial = 'partial';
    case Paid = 'paid';

    public function label(): string
    {
        return match ($this) {
            self::Unpaid => 'Unpaid',
            self::Partial => 'Partially paid',
            self::Paid => 'Paid',
        };
    }

    public static function fromAmounts(int $dueCents, int $paidCents): self
    {
        return match (true) {
            $paidCents >= $dueCents => self::Paid,
            $paidCents > 0 => self::Partial,
            default => self::Unpaid,
        };
    }
}
