<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\SaleStatus;
use App\Enums\TripStatus;
use App\Models\Agent;
use App\Models\AgentTarget;
use App\Models\Delivery;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\Trip;
use App\Support\Money;
use Carbon\CarbonImmutable;

/**
 * Monthly numbers for agents and drivers.
 *
 * Sales: completed sales credited to the agent, net of returns.
 * Collections: field payments the agent recorded (not at a register), net of refunds and bounced cheques.
 * Commission: commission rate × collections.
 *
 * @phpstan-type AgentMonth array{sales: string, sales_target: string, collections: string, collection_target: string, commission: string}
 * @phpstan-type DriverMonth array{trips: int, deliveries: int, delivered: int, partial: int, failed: int, success_rate: float|null}
 */
class AgentPerformance
{
    /**
     * @return AgentMonth
     */
    public function forMonth(Agent $agent, CarbonImmutable $month): array
    {
        [$start, $end] = [$month->startOfMonth(), $month->endOfMonth()];

        $sales = Sale::query()
            ->where('agent_id', $agent->id)
            ->where('status', SaleStatus::Completed)
            ->whereBetween('sold_at', [$start, $end])
            ->get(['amount_due', 'returned_total'])
            ->sum(fn (Sale $sale): int => Money::toCents($sale->amount_due) - Money::toCents($sale->returned_total));

        $collections = $this->collectionsBetween($agent, $start, $end);

        $target = AgentTarget::query()->where('agent_id', $agent->id)->whereDate('month', $start->toDateString())->first();

        return [
            'sales' => Money::fromCents($sales),
            'sales_target' => $target->sales_target ?? '0.00',
            'collections' => Money::fromCents($collections),
            'collection_target' => $target->collection_target ?? '0.00',
            'commission' => Money::fromCents($this->commissionOn($agent, $collections)),
        ];
    }

    /**
     * Field collections the agent recorded between the two moments, in centavos.
     */
    public function collectionsBetween(Agent $agent, CarbonImmutable $start, CarbonImmutable $end): int
    {
        return Payment::query()
            ->where('user_id', $agent->user_id)
            ->whereNull('register_session_id')
            ->whereBetween('paid_at', [$start, $end])
            ->get(['amount'])
            ->sum(fn (Payment $payment): int => Money::toCents($payment->amount));
    }

    /**
     * Commission in centavos on an amount of collections, at the agent's rate.
     */
    public function commissionOn(Agent $agent, int $collectionsCents): int
    {
        return (int) round($collectionsCents * (float) $agent->commission_rate / 100);
    }

    /**
     * Delivery outcomes on completed trips the agent drove that month.
     *
     * @return DriverMonth
     */
    public function driverMonth(Agent $agent, CarbonImmutable $month): array
    {
        $tripIds = Trip::query()
            ->where('driver_id', $agent->id)
            ->where('status', TripStatus::Completed)
            ->whereBetween('trip_date', [$month->startOfMonth()->toDateString(), $month->endOfMonth()->toDateString()])
            ->pluck('id');

        $statuses = Delivery::query()->whereIn('trip_id', $tripIds)->get(['status'])->pluck('status');
        $delivered = $statuses->filter(fn (DeliveryStatus $status): bool => $status === DeliveryStatus::Delivered)->count();
        $partial = $statuses->filter(fn (DeliveryStatus $status): bool => $status === DeliveryStatus::PartiallyDelivered)->count();
        $failed = $statuses->filter(fn (DeliveryStatus $status): bool => in_array($status, [DeliveryStatus::Failed, DeliveryStatus::Returned], true))->count();
        $total = $statuses->count();

        return [
            'trips' => $tripIds->count(),
            'deliveries' => $total,
            'delivered' => $delivered,
            'partial' => $partial,
            'failed' => $failed,
            'success_rate' => $total > 0 ? round($delivered / $total * 100, 1) : null,
        ];
    }
}
