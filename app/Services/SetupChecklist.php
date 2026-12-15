<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\User;
use App\Models\WarehouseStock;

/**
 * The "Get started" steps shown on the dashboard of a new business, each ticked off from real data, until every
 * step is done or an admin hides the list.
 */
class SetupChecklist
{
    public const DISMISSED_KEY = 'onboarding.dismissed_at';

    /**
     * Steps for this user, or null when the list should not show (not an admin, hidden, or everything done).
     *
     * @return list<array{key: string, title: string, description: string, done: bool, actions: list<array{label: string, href: string}>}>|null
     */
    public function for(User $user): ?array
    {
        if (! $user->can('settings.manage') || $this->isDismissed()) {
            return null;
        }

        $steps = [
            [
                'key' => 'company',
                'title' => 'Add your company details',
                'description' => 'Address, TIN and logo appear on receipts, invoices and statements.',
                'done' => Setting::query()->whereIn('key', ['company.address', 'company.tin'])->whereNotNull('value')->exists(),
                'actions' => [['label' => 'Company settings', 'route' => 'settings.company.edit', 'permission' => 'settings.manage']],
            ],
            [
                'key' => 'products',
                'title' => 'Add your products',
                'description' => 'One at a time, or all at once from a spreadsheet.',
                'done' => Product::query()->exists(),
                'actions' => [
                    ['label' => 'Import CSV', 'route' => 'imports.show', 'parameters' => ['type' => 'products'], 'permission' => 'products.manage'],
                    ['label' => 'New product', 'route' => 'products.create', 'permission' => 'products.manage'],
                ],
            ],
            [
                'key' => 'stock',
                'title' => 'Record your stock on hand',
                'description' => 'Enter opening quantities so stock levels and low-stock alerts are right.',
                'done' => WarehouseStock::query()->where('quantity', '!=', 0)->exists(),
                'actions' => [['label' => 'Adjust stock', 'route' => 'stock-adjustments.create', 'permission' => 'stock.adjust']],
            ],
            [
                'key' => 'customers',
                'title' => 'Add your customers',
                'description' => 'Needed for charge sales, credit limits and statements. Walk-in sales need none.',
                'done' => Customer::query()->exists(),
                'actions' => [
                    ['label' => 'Import CSV', 'route' => 'imports.show', 'parameters' => ['type' => 'customers'], 'permission' => 'customers.manage'],
                    ['label' => 'New customer', 'route' => 'customers.create', 'permission' => 'customers.manage'],
                ],
            ],
            [
                'key' => 'team',
                'title' => 'Invite your team',
                'description' => 'Give cashiers and staff their own logins and roles.',
                'done' => User::query()->count() > 1,
                'actions' => [['label' => 'New user', 'route' => 'users.create', 'permission' => 'users.manage']],
            ],
            [
                'key' => 'first_sale',
                'title' => 'Make your first sale',
                'description' => 'Open the register on the POS screen and ring up a sale.',
                'done' => Sale::query()->exists(),
                'actions' => [['label' => 'Open POS', 'route' => 'pos.index', 'permission' => 'pos.use']],
            ],
        ];

        if (collect($steps)->every(fn (array $step): bool => $step['done'])) {
            return null;
        }

        return array_map(fn (array $step): array => [
            ...$step,
            'actions' => collect($step['actions'])
                ->filter(fn (array $action): bool => $user->can($action['permission']))
                ->map(fn (array $action): array => ['label' => $action['label'], 'href' => route($action['route'], $action['parameters'] ?? [], false)])
                ->values()
                ->all(),
        ], $steps);
    }

    public function dismiss(): void
    {
        Setting::query()->updateOrCreate(['key' => self::DISMISSED_KEY], ['value' => now()->toDateTimeString()]);
    }

    private function isDismissed(): bool
    {
        return Setting::query()->where('key', self::DISMISSED_KEY)->whereNotNull('value')->exists();
    }
}
