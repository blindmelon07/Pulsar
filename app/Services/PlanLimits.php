<?php

namespace App\Services;

use App\Enums\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;

/**
 * Counted plan limits (active users and active warehouses) for the current business.
 */
class PlanLimits
{
    public const USERS = 'users';

    public const WAREHOUSES = 'warehouses';

    /**
     * Active records counted against each limit.
     *
     * @return array{users: int, warehouses: int}
     */
    public function usage(): array
    {
        return [
            self::USERS => User::query()->where('is_active', true)->count(),
            self::WAREHOUSES => Warehouse::query()->where('is_active', true)->count(),
        ];
    }

    /**
     * @return array{users: int|null, warehouses: int|null}
     */
    public function limits(Plan $plan): array
    {
        return [
            self::USERS => $plan->userLimit(),
            self::WAREHOUSES => $plan->warehouseLimit(),
        ];
    }

    /**
     * Whether one more active record of this kind would go over the current plan's limit.
     */
    public function reached(string $resource): bool
    {
        $limit = $this->limits($this->tenant()->currentPlan())[$resource];

        return $limit !== null && $this->usage()[$resource] >= $limit;
    }

    /**
     * Message shown when an action is refused because the limit is reached.
     */
    public function reachedMessage(string $resource): string
    {
        $plan = $this->tenant()->currentPlan();
        $limit = (int) $this->limits($plan)[$resource];
        $noun = $this->noun($resource, $limit);

        return "Your {$plan->label()} plan includes {$limit} active {$noun}. Deactivate one or upgrade your plan on the Billing page.";
    }

    /**
     * Why the business cannot move to this plan yet: one message per limit its current usage goes over.
     *
     * @return list<string>
     */
    public function problemsFor(Plan $plan): array
    {
        $usage = $this->usage();
        $problems = [];

        foreach ($this->limits($plan) as $resource => $limit) {
            if ($limit !== null && $usage[$resource] > $limit) {
                $excess = $usage[$resource] - $limit;
                $problems[] = "You have {$usage[$resource]} active {$this->noun($resource, $usage[$resource])}; the {$plan->label()} plan allows {$limit}. Deactivate {$excess} first.";
            }
        }

        return $problems;
    }

    /**
     * Usage, current limits and, per plan, what would stop a switch to it.
     *
     * @return array{usage: array{users: int, warehouses: int}, limits: array{users: int|null, warehouses: int|null}, problems: array<string, list<string>>}
     */
    public function summary(): array
    {
        return [
            'usage' => $this->usage(),
            'limits' => $this->limits($this->tenant()->currentPlan()),
            'problems' => collect(Plan::cases())->mapWithKeys(fn (Plan $plan): array => [$plan->value => $this->problemsFor($plan)])->all(),
        ];
    }

    private function noun(string $resource, int $count): string
    {
        $singular = $resource === self::USERS ? 'user' : 'warehouse';

        return $count === 1 ? $singular : "{$singular}s";
    }

    private function tenant(): Tenant
    {
        /** @var Tenant */
        return tenant();
    }
}
