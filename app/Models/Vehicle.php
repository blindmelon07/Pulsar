<?php

namespace App\Models;

use App\Enums\VehicleType;
use App\Models\Concerns\Auditable;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property string $plate_number
 * @property string $name
 * @property VehicleType $type
 * @property int|null $capacity_kg
 * @property int $odometer_km
 * @property Carbon|null $registration_expires_on
 * @property Carbon|null $insurance_expires_on
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['plate_number', 'name', 'type', 'capacity_kg', 'odometer_km', 'registration_expires_on', 'insurance_expires_on', 'is_active'])]
class Vehicle extends Model
{
    use Auditable;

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
            'odometer_km' => 'integer',
            'registration_expires_on' => 'date',
            'insurance_expires_on' => 'date',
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

    /**
     * @return HasMany<MaintenanceSchedule, $this>
     */
    public function maintenanceSchedules(): HasMany
    {
        return $this->hasMany(MaintenanceSchedule::class);
    }

    /**
     * @return HasMany<VehicleServiceLog, $this>
     */
    public function serviceLogs(): HasMany
    {
        return $this->hasMany(VehicleServiceLog::class);
    }

    /**
     * @return HasMany<FuelLog, $this>
     */
    public function fuelLogs(): HasMany
    {
        return $this->hasMany(FuelLog::class);
    }
}
