<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\TripStatus;
use App\Enums\TripStopStatus;
use App\Models\Delivery;
use App\Models\DeliveryRoute;
use App\Models\Trip;
use App\Models\TripStop;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Trips: plan (stops from a route, deliveries attached), then picked → loaded → on the road → completed.
 * Delivery statuses follow the trip; completing it returns everything not delivered to stock.
 *
 * @phpstan-type TripData array{route_id: int|null, trip_date: string, vehicle_id: int|null, warehouse_id: int, driver_id: int|null, helper_id: int|null, sales_agent_id: int|null, notes: string|null}
 */
class TripService
{
    public function __construct(
        private DocumentNumber $numbers,
        private DeliveryService $deliveries,
    ) {}

    /**
     * @param  TripData  $data
     */
    public function create(array $data, User $user): Trip
    {
        return DB::transaction(function () use ($data, $user): Trip {
            $trip = Trip::query()->create([
                ...$data,
                'number' => $this->numbers->next('trip'),
                'status' => TripStatus::Planned,
                'user_id' => $user->id,
            ]);

            if ($data['route_id'] !== null) {
                $route = DeliveryRoute::query()->findOrFail($data['route_id']);

                foreach ($route->stops()->get() as $stop) {
                    $trip->stops()->create(['customer_id' => $stop->customer_id, 'sequence' => $stop->sequence, 'status' => TripStopStatus::Pending]);
                }
            }

            return $trip;
        });
    }

    /**
     * @param  TripData  $data
     */
    public function update(Trip $trip, array $data): Trip
    {
        $this->ensureEditable($trip);
        $trip->update(collect($data)->except('route_id')->all());

        return $trip;
    }

    /**
     * Put pending deliveries on the trip. Customers without a stop yet are added at the end.
     *
     * @param  list<int>  $deliveryIds
     */
    public function addDeliveries(Trip $trip, array $deliveryIds): void
    {
        $this->ensureEditable($trip);

        DB::transaction(function () use ($trip, $deliveryIds): void {
            $deliveries = Delivery::query()->whereIn('id', $deliveryIds)->get();

            foreach ($deliveries as $delivery) {
                if ($delivery->status !== DeliveryStatus::Pending || ($delivery->trip_id !== null && $delivery->trip_id !== $trip->id)) {
                    throw ValidationException::withMessages(['delivery_ids' => "{$delivery->number} is already on another trip or no longer pending."]);
                }

                $delivery->update(['trip_id' => $trip->id, 'status' => DeliveryStatus::forTrip($trip->status) ?? DeliveryStatus::Pending]);
                $this->ensureStop($trip, $delivery->customer_id);
            }
        });
    }

    public function removeDelivery(Trip $trip, Delivery $delivery): void
    {
        $this->ensureEditable($trip);

        if ($delivery->trip_id !== $trip->id) {
            throw ValidationException::withMessages(['delivery' => 'That delivery is not on this trip.']);
        }

        $delivery->update(['trip_id' => null, 'status' => DeliveryStatus::Pending]);
    }

    /**
     * @param  list<int>  $stopIds  every stop of the trip in the new order
     */
    public function reorderStops(Trip $trip, array $stopIds): void
    {
        $existing = $trip->stops()->pluck('id')->sort()->values()->all();

        if (collect($stopIds)->sort()->values()->all() !== $existing) {
            throw ValidationException::withMessages(['stop_ids' => 'Send every stop of the trip exactly once.']);
        }

        DB::transaction(function () use ($stopIds): void {
            foreach ($stopIds as $position => $stopId) {
                TripStop::query()->whereKey($stopId)->update(['sequence' => $position + 1]);
            }
        });
    }

    /**
     * Move the trip to its next stage. Completing it returns undelivered goods.
     */
    public function advance(Trip $trip, User $user): Trip
    {
        $next = $trip->status->next();

        if ($next === null) {
            throw ValidationException::withMessages(['trip' => 'This trip is already finished.']);
        }

        if ($next === TripStatus::Picked && ! $trip->deliveries()->exists() && ! $trip->stops()->exists()) {
            throw ValidationException::withMessages(['trip' => 'Add stops or deliveries before picking.']);
        }

        if ($next === TripStatus::InProgress && $trip->driver_id === null) {
            throw ValidationException::withMessages(['trip' => 'Assign a driver before the trip leaves.']);
        }

        return DB::transaction(function () use ($trip, $next, $user): Trip {
            if ($next === TripStatus::Completed) {
                $this->complete($trip, $user);

                return $trip;
            }

            $timestamp = match ($next) {
                TripStatus::Picked => 'picked_at',
                TripStatus::Loaded => 'loaded_at',
                default => 'started_at',
            };

            $trip->update(['status' => $next, $timestamp => now()]);

            $trip->deliveries()->get()
                ->filter(fn (Delivery $delivery): bool => $delivery->status->isOpen())
                ->each(fn (Delivery $delivery) => $delivery->update(['status' => DeliveryStatus::forTrip($next)]));

            return $trip;
        });
    }

    public function cancel(Trip $trip): Trip
    {
        if (! $trip->status->isEditable()) {
            throw ValidationException::withMessages(['trip' => 'Trips that have left cannot be cancelled. Complete them instead.']);
        }

        DB::transaction(function () use ($trip): void {
            $trip->deliveries()->update(['trip_id' => null, 'status' => DeliveryStatus::Pending]);
            $trip->update(['status' => TripStatus::Cancelled]);
        });

        return $trip;
    }

    public function checkIn(TripStop $stop, ?string $latitude, ?string $longitude): TripStop
    {
        if ($stop->trip->status !== TripStatus::InProgress) {
            throw ValidationException::withMessages(['stop' => 'Check-in is only possible while the trip is on the road.']);
        }

        $stop->update(['status' => TripStopStatus::Visited, 'checked_in_at' => now(), 'latitude' => $latitude, 'longitude' => $longitude]);

        return $stop;
    }

    public function skip(TripStop $stop, string $reason): TripStop
    {
        $stop->update(['status' => TripStopStatus::Skipped, 'notes' => $reason]);

        return $stop;
    }

    /**
     * Anything still out at the end of the trip was not attempted: it fails, and every leftover goes back to stock.
     */
    private function complete(Trip $trip, User $user): void
    {
        foreach ($trip->deliveries()->get() as $delivery) {
            if ($delivery->status->isOpen()) {
                $delivery->items()->update(['delivered_quantity' => 0]);
                $delivery->update(['status' => DeliveryStatus::Failed, 'failure_reason' => 'Not attempted on the trip', 'delivered_at' => now()]);
            }

            if (in_array($delivery->status, [DeliveryStatus::Failed, DeliveryStatus::PartiallyDelivered], true) && $delivery->returned_at === null) {
                $this->deliveries->returnUndelivered($delivery, $user);
            }
        }

        $trip->stops()->where('status', TripStopStatus::Pending)->update(['status' => TripStopStatus::Skipped]);
        $trip->update(['status' => TripStatus::Completed, 'completed_at' => now()]);
    }

    private function ensureStop(Trip $trip, int $customerId): void
    {
        if ($trip->stops()->where('customer_id', $customerId)->exists()) {
            return;
        }

        $trip->stops()->create([
            'customer_id' => $customerId,
            'sequence' => ((int) $trip->stops()->max('sequence')) + 1,
            'status' => TripStopStatus::Pending,
        ]);
    }

    private function ensureEditable(Trip $trip): void
    {
        if (! $trip->status->isEditable()) {
            throw ValidationException::withMessages(['trip' => 'This trip can no longer be changed.']);
        }
    }
}
