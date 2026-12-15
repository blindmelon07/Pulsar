<?php

namespace App\Enums;

use App\Support\Money;

/**
 * Subscription tiers. Prices (pesos per month) come from config('pulsar.billing.prices').
 */
enum Plan: string
{
    case Basic = 'basic';
    case Business = 'business';
    case Enterprise = 'enterprise';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function description(): string
    {
        return match ($this) {
            self::Basic => 'POS, sales, customers, products and stock in one warehouse, expenses and the main reports.',
            self::Business => 'Everything in Basic, plus purchasing, suppliers, multiple warehouses, transfers, counts and the report builder.',
            self::Enterprise => 'Everything in Business, plus distribution (routes, trips, field app, collections, fleet) and HR and payroll.',
        };
    }

    /**
     * @return list<Module>
     */
    public function modules(): array
    {
        return match ($this) {
            self::Basic => [],
            self::Business => [Module::Purchasing, Module::Warehousing, Module::AdvancedReports],
            self::Enterprise => Module::cases(),
        };
    }

    public function includes(Module $module): bool
    {
        return in_array($module, $this->modules(), true);
    }

    /**
     * Most active warehouses allowed, or null for no limit.
     */
    public function warehouseLimit(): ?int
    {
        return $this->includes(Module::Warehousing) ? null : 1;
    }

    /**
     * Most active user accounts allowed, or null for no limit.
     */
    public function userLimit(): ?int
    {
        $limit = config("pulsar.billing.user_limits.{$this->value}");

        return $limit === null ? null : (int) $limit;
    }

    /**
     * The plan new businesses try for free.
     */
    public static function trial(): self
    {
        return self::Enterprise;
    }

    public function monthlyPriceInCents(): int
    {
        return Money::toCents(config("pulsar.billing.prices.{$this->value}"));
    }

    /**
     * Price for a billing period: a 12-month period is charged at config('pulsar.billing.yearly_months_charged') months.
     */
    public function priceInCents(int $months): int
    {
        $chargedMonths = $months === 12 ? (int) config('pulsar.billing.yearly_months_charged') : $months;

        return $this->monthlyPriceInCents() * $chargedMonths;
    }

    /**
     * @return list<array{value: string, label: string, description: string, monthly_price: string, yearly_price: string, modules: list<string>, warehouse_limit: int|null, user_limit: int|null}>
     */
    public static function options(): array
    {
        return array_map(fn (self $plan): array => [
            'value' => $plan->value,
            'label' => $plan->label(),
            'description' => $plan->description(),
            'monthly_price' => Money::fromCents($plan->priceInCents(1)),
            'yearly_price' => Money::fromCents($plan->priceInCents(12)),
            'modules' => array_map(fn (Module $module): string => $module->value, $plan->modules()),
            'warehouse_limit' => $plan->warehouseLimit(),
            'user_limit' => $plan->userLimit(),
        ], self::cases());
    }
}
