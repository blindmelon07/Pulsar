<?php

namespace App\Models;

use App\Enums\VehicleType;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $plate_number
 * @property string $name
 * @property VehicleType $type
 * @property int|null $capacity_kg
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['plate_number', 'name', 'type', 'capacity_kg', 'is_active'])]
class Vehicle extends Model
{
    /** @use HasFactory<VehicleFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => VehicleType::class,
            'capacity_kg' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * The van warehouse that holds this vehicle's stock, if any.
     *
     * @return HasOne<Warehouse, $this>
     */
    public function warehouse(): HasOne
    {
        return $this->hasOne(Warehouse::class);
    }
}
