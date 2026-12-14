<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\FuelLog;
use App\Models\MaintenanceSchedule;
use App\Models\User;
use App\Models\Vehicle;
use App\Models\VehicleServiceLog;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Service and fuel logs for vehicles. Each log can post its cost as an expense (so it reaches the P&L), moves the
 * vehicle's odometer forward, and a service against a schedule moves that schedule's "last done" marks.
 *
 * @phpstan-type ExpensePosting array{expense_category_id: int, method: string, reference: string|null}|null
 * @phpstan-type ServiceData array{maintenance_schedule_id: int|null, service_date: string, odometer_km: int|null, description: string, vendor: string|null, cost: string, notes: string|null, expense: ExpensePosting}
 * @phpstan-type FuelData array{agent_id: int|null, fuel_date: string, odometer_km: int, liters: string, amount: string, station: string|null, expense: ExpensePosting}
 * @phpstan-type Alert array{kind: string, label: string, status: string, detail: string}
 */
class FleetMaintenanceService
{
    public function __construct(private ExpenseService $expenses) {}

    /**
     * @param  ServiceData  $data
     */
    public function recordService(Vehicle $vehicle, array $data, User $user): VehicleServiceLog
    {
        $schedule = $data['maintenance_schedule_id'] !== null
            ? $vehicle->maintenanceSchedules()->findOrFail($data['maintenance_schedule_id'])
            : null;

        return DB::transaction(function () use ($vehicle, $data, $user, $schedule): VehicleServiceLog {
            $expense = $data['expense'] !== null && (float) $data['cost'] > 0
                ? $this->postExpense($data['expense'], $data['service_date'], $data['vendor'], "{$vehicle->plate_number} service: {$data['description']}", $data['cost'], $user)
                : null;

            $log = $vehicle->serviceLogs()->create([
                'maintenance_schedule_id' => $schedule?->id,
                'service_date' => $data['service_date'],
                'odometer_km' => $data['odometer_km'],
                'description' => $data['description'],
                'vendor' => $data['vendor'],
                'cost' => $data['cost'],
                'notes' => $data['notes'],
                'expense_id' => $expense?->id,
                'user_id' => $user->id,
            ]);

            if ($schedule !== null) {
                $this->refreshSchedule($schedule);
            }

            $this->advanceOdometer($vehicle, $data['odometer_km']);

            return $log;
        });
    }

    public function deleteService(VehicleServiceLog $log): void
    {
        DB::transaction(function () use ($log): void {
            $expense = $log->expense;
            $schedule = $log->schedule;
            $log->delete();

            if ($expense !== null) {
                $this->expenses->delete($expense);
            }

            if ($schedule !== null) {
                $this->refreshSchedule($schedule);
            }
        });
    }

    /**
     * @param  FuelData  $data
     */
    public function recordFuel(Vehicle $vehicle, array $data, User $user): FuelLog
    {
        $previous = (int) $vehicle->fuelLogs()->max('odometer_km');

        if ($previous > 0 && $data['odometer_km'] <= $previous) {
            throw ValidationException::withMessages(['odometer_km' => 'The odometer must be above the last fill-up\'s reading ('.number_format($previous).' km).']);
        }

        return DB::transaction(function () use ($vehicle, $data, $user): FuelLog {
            $expense = $data['expense'] !== null
                ? $this->postExpense($data['expense'], $data['fuel_date'], $data['station'], "{$vehicle->plate_number} fuel: {$data['liters']} L at {$data['odometer_km']} km", $data['amount'], $user)
                : null;

            $log = $vehicle->fuelLogs()->create([
                'agent_id' => $data['agent_id'],
                'fuel_date' => $data['fuel_date'],
                'odometer_km' => $data['odometer_km'],
                'liters' => $data['liters'],
                'amount' => $data['amount'],
                'station' => $data['station'],
                'expense_id' => $expense?->id,
                'user_id' => $user->id,
            ]);

            $this->advanceOdometer($vehicle, $data['odometer_km']);

            return $log;
        });
    }

    public function deleteFuel(FuelLog $log): void
    {
        DB::transaction(function () use ($log): void {
            $expense = $log->expense;
            $log->delete();

            if ($expense !== null) {
                $this->expenses->delete($expense);
            }
        });
    }

    /**
     * Overdue or soon-due maintenance items and vehicle documents.
     *
     * @return list<Alert>
     */
    public function alerts(Vehicle $vehicle, ?CarbonImmutable $today = null): array
    {
        $today ??= CarbonImmutable::today();
        $alerts = [];

        foreach ($vehicle->maintenanceSchedules as $schedule) {
            if (! $schedule->is_active) {
                continue;
            }

            $status = $schedule->dueStatus($vehicle->odometer_km, $today);

            if (in_array($status, ['overdue', 'due_soon', 'never'], true)) {
                $alerts[] = ['kind' => 'maintenance', 'label' => $schedule->name, 'status' => $status, 'detail' => $this->dueDetail($schedule)];
            }
        }

        foreach (['registration_expires_on' => 'Registration', 'insurance_expires_on' => 'Insurance'] as $column => $label) {
            $expires = $vehicle->{$column} !== null ? CarbonImmutable::parse($vehicle->{$column}) : null;

            if ($expires === null) {
                continue;
            }

            $status = $today->gte($expires) ? 'overdue' : ($today->addDays((int) config('pulsar.fleet.due_soon_days'))->gte($expires) ? 'due_soon' : null);

            if ($status !== null) {
                $alerts[] = ['kind' => 'document', 'label' => $label, 'status' => $status, 'detail' => ($status === 'overdue' ? 'Expired ' : 'Expires ').$expires->format('M j, Y')];
            }
        }

        return $alerts;
    }

    public function dueDetail(MaintenanceSchedule $schedule): string
    {
        if ($schedule->last_done_km === null && $schedule->last_done_on === null) {
            return 'No service recorded yet';
        }

        $parts = array_filter([
            $schedule->dueKm() !== null ? 'at '.number_format($schedule->dueKm()).' km' : null,
            $schedule->dueOn()?->format('M j, Y'),
        ]);

        return 'Due '.implode(' or ', $parts);
    }

    /**
     * Point the schedule's "last done" marks at its latest remaining service.
     */
    private function refreshSchedule(MaintenanceSchedule $schedule): void
    {
        $latest = VehicleServiceLog::query()
            ->where('maintenance_schedule_id', $schedule->id)
            ->latest('service_date')
            ->latest('id')
            ->first();

        $schedule->update([
            'last_done_on' => $latest?->service_date,
            'last_done_km' => $latest?->odometer_km,
        ]);
    }

    private function advanceOdometer(Vehicle $vehicle, ?int $odometerKm): void
    {
        if ($odometerKm !== null && $odometerKm > $vehicle->odometer_km) {
            $vehicle->update(['odometer_km' => $odometerKm]);
        }
    }

    /**
     * @param  array{expense_category_id: int, method: string, reference: string|null}  $posting
     */
    private function postExpense(array $posting, string $date, ?string $payee, string $description, string $amount, User $user): Expense
    {
        return $this->expenses->create([
            'expense_category_id' => $posting['expense_category_id'],
            'expense_date' => $date,
            'payee' => $payee,
            'description' => mb_substr($description, 0, 255),
            'amount' => $amount,
            'method' => $posting['method'],
            'reference' => $posting['reference'],
            'from_register' => false,
        ], $user);
    }
}
