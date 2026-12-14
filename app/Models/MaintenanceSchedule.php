<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use Carbon\CarbonImmutable;
use Database\Factories\MaintenanceScheduleFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A recurring maintenance item for a vehicle (change oil every 5,000 km or 90 days, and so on).
 * Recording a service against it moves its "last done" marks forward.
 *
 * @property int $id
 * @property int $vehicle_id
 * @property string $name
 * @property int|null $interval_km
 * @property int|null $interval_days
 * @property Carbon|null $last_done_on
 * @property int|null $last_done_km
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['vehicle_id', 'name', 'interval_km', 'interval_days', 'last_done_on', 'last_done_km', 'is_active'])]
class MaintenanceSchedule extends Model
{
    use Auditable;

    /** @use HasFactory<MaintenanceScheduleFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'interval_km' => 'integer',
            'interval_days' => 'integer',
            'last_done_on' => 'date',
            'last_done_km' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Vehicle, $this>
     */
    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class);
    }

    public function dueKm(): ?int
    {
        return $this->interval_km !== null && $this->last_done_km !== null ? $this->last_done_km + $this->interval_km : null;
    }

    public function dueOn(): ?CarbonImmutable
    {
        return $this->interval_days !== null && $this->last_done_on !== null
            ? CarbonImmutable::parse($this->last_done_on)->addDays($this->interval_days)
            : null;
    }

    /**
     * ok, due_soon, overdue, or never (no service recorded yet, so there is no baseline).
     */
    public function dueStatus(int $odometerKm, ?CarbonImmutable $today = null): string
    {
        $today ??= CarbonImmutable::today();

        if ($this->last_done_km === null && $this->last_done_on === null) {
            return 'never';
        }

        $dueKm = $this->dueKm();
        $dueOn = $this->dueOn();

        if (($dueKm !== null && $odometerKm >= $dueKm) || ($dueOn !== null && $today->gte($dueOn))) {
            return 'overdue';
        }

        $soonKm = (int) config('pulsar.fleet.due_soon_km');
        $soonDays = (int) config('pulsar.fleet.due_soon_days');

        if (($dueKm !== null && $odometerKm >= $dueKm - $soonKm) || ($dueOn !== null && $today->addDays($soonDays)->gte($dueOn))) {
            return 'due_soon';
        }

        return 'ok';
    }
}
