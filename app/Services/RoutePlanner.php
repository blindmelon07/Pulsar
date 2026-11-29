<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\DeliveryRoute;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Keeps route stops in order: manual reordering and a nearest-neighbour suggestion by GPS distance.
 */
class RoutePlanner
{
    private const EARTH_RADIUS_KM = 6371.0;

    /**
     * Replace the stop list with these customers, in this order.
     *
     * @param  list<int>  $customerIds
     */
    public function setStops(DeliveryRoute $route, array $customerIds): void
    {
        if (count($customerIds) !== count(array_unique($customerIds))) {
            throw ValidationException::withMessages(['customer_ids' => 'A customer can only appear once on a route.']);
        }

        DB::transaction(function () use ($route, $customerIds): void {
            $route->stops()->delete();

            foreach ($customerIds as $position => $customerId) {
                $route->stops()->create(['customer_id' => $customerId, 'sequence' => $position + 1]);
            }
        });
    }

    /**
     * Reorder by always driving to the closest unvisited stop, starting from the current first stop.
     * Stops without coordinates keep their relative order at the end.
     *
     * @return float total straight-line distance in km of the suggested order
     */
    public function optimize(DeliveryRoute $route): float
    {
        /** @var list<Customer> $located */
        $located = [];
        /** @var list<int> $unlocatedIds */
        $unlocatedIds = [];

        foreach ($route->stops()->with('customer:id,latitude,longitude')->get() as $stop) {
            if ($stop->customer->latitude !== null && $stop->customer->longitude !== null) {
                $located[] = $stop->customer;
            } else {
                $unlocatedIds[] = $stop->customer_id;
            }
        }

        if (count($located) < 3) {
            return $this->distance($located);
        }

        $current = $located[0];
        $ordered = [$current];
        $orderedIds = [$current->id];

        /** @var array<int, Customer> $remaining keyed by customer id */
        $remaining = [];

        foreach (array_slice($located, 1) as $customer) {
            $remaining[$customer->id] = $customer;
        }

        while ($remaining !== []) {
            $nearest = null;
            $nearestDistance = INF;

            foreach ($remaining as $candidate) {
                $distance = $this->kilometres($current, $candidate);

                if ($distance < $nearestDistance) {
                    $nearestDistance = $distance;
                    $nearest = $candidate;
                }
            }

            if ($nearest === null) {
                break;
            }

            $current = $nearest;
            $ordered[] = $current;
            $orderedIds[] = $current->id;
            unset($remaining[$current->id]);
        }

        $this->setStops($route, [...$orderedIds, ...$unlocatedIds]);

        return $this->distance($ordered);
    }

    /**
     * Straight-line length of a path through these customers, in km.
     *
     * @param  list<Customer>  $customers
     */
    public function distance(array $customers): float
    {
        $total = 0.0;

        for ($i = 1; $i < count($customers); $i++) {
            $total += $this->kilometres($customers[$i - 1], $customers[$i]);
        }

        return round($total, 2);
    }

    /**
     * Great-circle (haversine) distance between two customers.
     */
    public function kilometres(Customer $from, Customer $to): float
    {
        $lat1 = deg2rad((float) $from->latitude);
        $lat2 = deg2rad((float) $to->latitude);
        $deltaLat = $lat2 - $lat1;
        $deltaLng = deg2rad((float) $to->longitude - (float) $from->longitude);

        $a = sin($deltaLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($deltaLng / 2) ** 2;

        return self::EARTH_RADIUS_KM * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }
}
