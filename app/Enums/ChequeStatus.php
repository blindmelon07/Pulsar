<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum ChequeStatus: string
{
    use HasOptions;

    case Pending = 'pending';
    case Deposited = 'deposited';
    case Cleared = 'cleared';
    case Bounced = 'bounced';

    public function label(): string
    {
        return match ($this) {
            self::Pending => 'On hand',
            self::Deposited => 'Deposited',
            self::Cleared => 'Cleared',
            self::Bounced => 'Bounced',
        };
    }
}
