<?php

namespace App\Services;

use App\Enums\BusinessType;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Whether the business runs as a restaurant or bar, and its restaurant options. Cached until the next save.
 */
class RestaurantSettings
{
    private const CACHE_KEY = 'settings.restaurant';

    private const TYPE = 'business.type';

    private const SERVICE_CHARGE = 'restaurant.service_charge_percent';

    public function businessType(): BusinessType
    {
        return BusinessType::tryFrom($this->saved()[self::TYPE] ?? '') ?? BusinessType::Retail;
    }

    public function isRestaurant(): bool
    {
        return $this->businessType() === BusinessType::Restaurant;
    }

    /**
     * Added to new dine-in orders, as a percent of the items after discounts.
     */
    public function serviceChargePercent(): float
    {
        return (float) ($this->saved()[self::SERVICE_CHARGE] ?? 0);
    }

    public function update(BusinessType $type, string|int|float $serviceChargePercent): void
    {
        DB::transaction(function () use ($type, $serviceChargePercent): void {
            Setting::query()->updateOrCreate(['key' => self::TYPE], ['value' => $type->value]);
            Setting::query()->updateOrCreate(['key' => self::SERVICE_CHARGE], ['value' => number_format((float) $serviceChargePercent, 2, '.', '')]);
        });

        Cache::forget(self::CACHE_KEY);
    }

    /**
     * @return array<string, string|null>
     */
    private function saved(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, fn (): array => Setting::query()
            ->whereIn('key', [self::TYPE, self::SERVICE_CHARGE])
            ->pluck('value', 'key')
            ->all());
    }
}
