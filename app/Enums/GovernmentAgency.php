<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum GovernmentAgency: string
{
    use HasOptions;

    case Sss = 'sss';
    case Philhealth = 'philhealth';
    case Pagibig = 'pagibig';
    case Bir = 'bir';

    public function label(): string
    {
        return match ($this) {
            self::Sss => 'SSS',
            self::Philhealth => 'PhilHealth',
            self::Pagibig => 'Pag-IBIG',
            self::Bir => 'BIR withholding tax (1601-C)',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Bir => 'BIR 1601-C',
            default => $this->label(),
        };
    }
}
