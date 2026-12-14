<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Paid leave types draw from the employee's yearly credits; unpaid leave does not.
 */
enum LeaveType: string
{
    use HasOptions;

    case Vacation = 'vacation';
    case Sick = 'sick';
    case Unpaid = 'unpaid';

    public function label(): string
    {
        return match ($this) {
            self::Vacation => 'Vacation leave',
            self::Sick => 'Sick leave',
            self::Unpaid => 'Leave without pay',
        };
    }
}
