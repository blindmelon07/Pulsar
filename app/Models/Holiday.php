<?php

namespace App\Models;

use App\Enums\HolidayType;
use App\Models\Concerns\Auditable;
use Database\Factories\HolidayFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * A regular holiday or special non-working day, used for holiday pay.
 *
 * @property int $id
 * @property Carbon $date
 * @property string $name
 * @property HolidayType $type
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['date', 'name', 'type'])]
class Holiday extends Model
{
    use Auditable;

    /** @use HasFactory<HolidayFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
            'type' => HolidayType::class,
        ];
    }
}
