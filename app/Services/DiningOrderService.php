<?php

namespace App\Services;

use App\Enums\DiningItemStatus;
use App\Enums\DiningOrderStatus;
use App\Enums\DiningOrderType;
use App\Enums\KitchenStation;
use App\Models\DiningOrder;
use App\Models\DiningOrderItem;
use App\Models\DiningTable;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\RegisterSession;
use App\Models\Sale;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Restaurant orders: open a table or tab, add items in rounds, send them to the kitchen or bar, move and merge,
 * and take payment for all or part of the bill. Every change locks the order first, so two devices cannot clash.
 *
 * @phpstan-import-type PricedLine from CartPricing
 * @phpstan-import-type Adjustments from CartPricing
 * @phpstan-import-type TenderedPayment from SaleService
 * @phpstan-import-type Override from SaleService
 *
 * @phpstan-type ModifierSnapshot array{option_id: int, group: string, name: string, price: string}
 * @phpstan-type BillSelection list<array{id: int, quantity: string|int|float}>
 */
class DiningOrderService
{
    public function __construct(
        private CartPricing $pricing,
        private SaleService $sales,
        private DocumentNumber $numbers,
        private RestaurantSettings $settings,
    ) {}

    /**
     * @param  array{type: DiningOrderType, dining_table_id?: int|null, name?: string|null, guests?: int|null}  $data
     */
    public function open(array $data, User $user): DiningOrder
    {
        return DB::transaction(function () use ($data, $user): DiningOrder {
            $isDineIn = $data['type'] === DiningOrderType::DineIn;
            $table = $isDineIn ? $this->claimTable($data['dining_table_id'] ?? null) : null;

            return DiningOrder::query()->create([
                'number' => $this->numbers->next('dining_order'),
                'type' => $data['type'],
                'status' => DiningOrderStatus::Open,
                'dining_table_id' => $table?->id,
                'name' => $data['name'] ?? null,
                'guests' => $data['guests'] ?? null,
                'service_charge_percent' => $isDineIn ? $this->settings->serviceChargePercent() : 0,
                'user_id' => $user->id,
                'opened_at' => now(),
            ]);
        });
    }

    /**
     * Change the table, guest name, guest count or service charge of an open order.
     *
     * @param  array{dining_table_id?: int|null, name?: string|null, guests?: int|null, service_charge_percent?: string|int|float}  $data
     */
    public function update(DiningOrder $order, array $data): DiningOrder
    {
        return DB::transaction(function () use ($order, $data): DiningOrder {
            $order = $this->lockOpen($order);

            if (isset($data['dining_table_id']) && $data['dining_table_id'] !== $order->dining_table_id) {
                $this->claimTable($data['dining_table_id']);
                $data['type'] = DiningOrderType::DineIn;
            }

            $order->update($data);

            return $order;
        });
    }

    /**
     * @param  array{product_id: int, product_unit_id?: int|null, quantity: string|int|float, modifier_option_ids?: list<int>, notes?: string|null}  $data
     */
    public function addItem(DiningOrder $order, array $data, User $user): DiningOrderItem
    {
        /** @var Product|null $product */
        $product = Product::query()
            ->where('is_active', true)
            ->where('show_on_menu', true)
            ->with(['unit', 'units.unit', 'modifierGroups.options'])
            ->find($data['product_id']);

        if ($product === null) {
            throw ValidationException::withMessages(['product_id' => 'This item is not on the menu.']);
        }

        /** @var ProductUnit|null $unit */
        $unit = empty($data['product_unit_id']) ? null : $product->units->firstWhere('id', $data['product_unit_id']);

        if (! empty($data['product_unit_id']) && $unit === null) {
            throw ValidationException::withMessages(['product_unit_id' => "That unit is not sold for {$product->name}."]);
        }

        $modifiers = $this->chosenModifiers($product, $data['modifier_option_ids'] ?? []);
        $price = Money::toCents($unit->price ?? $product->price)
            + array_sum(array_map(fn (array $modifier): int => Money::toCents($modifier['price']), $modifiers));

        return DB::transaction(function () use ($order, $data, $user, $product, $unit, $modifiers, $price): DiningOrderItem {
            $order = $this->lockOpen($order);
            $notes = $data['notes'] ?? null;

            // Tapping the same item again raises its quantity instead of adding a line.
            $same = $order->items()->where('status', DiningItemStatus::New)->where('product_id', $product->id)->get()
                ->first(fn (DiningOrderItem $item): bool => $item->product_unit_id === $unit?->id
                    && $item->notes === $notes
                    && Money::toCents($item->unit_price) === $price
                    && array_column($item->modifiers ?? [], 'option_id') === array_column($modifiers, 'option_id'));

            if ($same !== null) {
                $same->update(['quantity' => round((float) $same->quantity + (float) $data['quantity'], 3)]);

                return $same;
            }

            return $order->items()->create([
                'product_id' => $product->id,
                'product_unit_id' => $unit?->id,
                'unit_name' => $unit ? $unit->unit->abbreviation : $product->unit->abbreviation,
                'conversion_factor' => $unit->conversion_factor ?? 1,
                'quantity' => $data['quantity'],
                'unit_price' => Money::fromCents($price),
                'modifiers' => $modifiers === [] ? null : $modifiers,
                'notes' => $notes,
                'station' => $product->kitchen_station,
                'status' => DiningItemStatus::New,
                'user_id' => $user->id,
            ]);
        });
    }

    /**
     * Change the quantity or notes of an item that has not been sent yet.
     *
     * @param  array{quantity?: string|int|float, notes?: string|null}  $data
     */
    public function updateItem(DiningOrderItem $item, array $data): void
    {
        DB::transaction(function () use ($item, $data): void {
            $item = $this->lockItem($item);

            if ($item->status !== DiningItemStatus::New) {
                throw ValidationException::withMessages(['item' => 'This item was already sent. Cancel it and add it again instead.']);
            }

            $item->update($data);
        });
    }

    /**
     * Remove an item that was not sent, or cancel one that was. Once preparation has started only someone who may
     * approve voids can cancel it.
     */
    public function cancelItem(DiningOrderItem $item, User $user, ?string $reason): void
    {
        DB::transaction(function () use ($item, $user, $reason): void {
            $item = $this->lockItem($item);

            if ($item->status === DiningItemStatus::New) {
                $item->delete();
            } else {
                $this->cancelSent($item, $user, $reason);
            }

            // On a split bill the last unpaid item may be the one cancelled.
            if ($item->order->sales()->exists()) {
                $this->closeIfSettled($item->order);
            }
        });
    }

    /**
     * Send everything new to its station as one round. Items without a station count as served right away.
     *
     * @return int|null the round number, or null when nothing was waiting
     */
    public function send(DiningOrder $order): ?int
    {
        return DB::transaction(fn (): ?int => $this->sendNewItems($this->lockOpen($order)));
    }

    /**
     * Move an item one step on. $to is the step the screen asked for, so a double tap or a second screen
     * cannot skip one.
     */
    public function advance(DiningOrderItem $item, DiningItemStatus $to): void
    {
        DB::transaction(function () use ($item, $to): void {
            /** @var DiningOrderItem $item */
            $item = DiningOrderItem::query()->lockForUpdate()->findOrFail($item->id);

            if ($item->status === $to) {
                return;
            }

            if ($item->status->next() !== $to) {
                throw ValidationException::withMessages(['item' => "This item is already {$item->status->label()}."]);
            }

            $item->update(['status' => $to]);
        });
    }

    /**
     * Put the unpaid items of one order onto another and close the first.
     */
    public function merge(DiningOrder $from, DiningOrder $into): DiningOrder
    {
        if ($from->is($into)) {
            throw ValidationException::withMessages(['target_id' => 'Choose a different order to merge into.']);
        }

        return DB::transaction(function () use ($from, $into): DiningOrder {
            // Lock in a fixed order so two opposite merges cannot deadlock.
            $orders = DiningOrder::query()->lockForUpdate()->whereKey([$from->id, $into->id])->orderBy('id')->get()->keyBy('id');
            $from = $orders[$from->id];
            $into = $orders[$into->id];
            $this->ensureOpen($from);
            $this->ensureOpen($into);

            // Rounds restart after the target's, so each one still prints as its own ticket.
            $offset = (int) $into->items()->max('round');
            $items = $from->items()->payable()->get();

            foreach ($items as $item) {
                $item->update(['dining_order_id' => $into->id, 'round' => $item->round === null ? null : $item->round + $offset]);
            }

            if ($from->guests !== null) {
                $into->update(['guests' => ($into->guests ?? 0) + $from->guests]);
            }

            $from->update($from->sales()->exists()
                ? ['status' => DiningOrderStatus::Paid, 'closed_at' => now()]
                : ['status' => DiningOrderStatus::Cancelled, 'closed_at' => now(), 'cancel_reason' => "Merged into {$into->number}"]);

            return $into;
        });
    }

    /**
     * Close an order without payment. Orders with paid items cannot be cancelled; void the sale instead.
     */
    public function cancel(DiningOrder $order, User $user, ?string $reason): void
    {
        DB::transaction(function () use ($order, $user, $reason): void {
            $order = $this->lockOpen($order);

            if ($order->sales()->exists()) {
                throw ValidationException::withMessages(['order' => 'Part of this order is already paid. Cancel the remaining items instead.']);
            }

            foreach ($order->items()->payable()->with('product')->get() as $item) {
                if ($item->status === DiningItemStatus::New) {
                    $item->delete();
                } else {
                    $this->cancelSent($item, $user, $reason);
                }
            }

            $order->update(['status' => DiningOrderStatus::Cancelled, 'closed_at' => now(), 'cancel_reason' => $reason]);
        });
    }

    /**
     * Take payment for the chosen items (all of them, or part when the bill is split) as one sale.
     * Choosing part of a quantity leaves the rest on the order. The order closes once nothing is left to pay.
     *
     * @param  BillSelection  $selection
     * @param  array{customer_id?: int|null, reference_number?: string|null, notes?: string|null, payments?: list<TenderedPayment>, override?: Override|null, order_discount_type?: string|null, order_discount_value?: string|int|float|null}  $data
     */
    public function pay(DiningOrder $order, array $selection, array $data, User $cashier, RegisterSession $session): Sale
    {
        return DB::transaction(function () use ($order, $selection, $data, $cashier, $session): Sale {
            $order = $this->lockOpen($order);
            $items = $this->takeSelection($order, $selection);

            $cart = $this->pricing->total(array_map(fn (DiningOrderItem $item): array => $this->pricedLine($item), $items), [
                'order_discount_type' => $data['order_discount_type'] ?? null,
                'order_discount_value' => $data['order_discount_value'] ?? null,
                'service_charge_percent' => $order->service_charge_percent,
            ]);

            $sale = $this->sales->createForOrder($order, $cart, $data, $cashier, $session);
            DiningOrderItem::query()->whereKey(array_column($items, 'id'))->update(['sale_id' => $sale->id]);

            // Takeout is often paid before it is made: whatever was not sent yet goes to the kitchen now.
            $this->sendNewItems($order, $sale);
            $this->closeIfSettled($order);

            return $sale;
        });
    }

    /**
     * Amounts of a set of items with the order's service charge, in centavos.
     *
     * @param  iterable<DiningOrderItem>  $items
     * @return array{subtotal: int, service_charge: int, total: int}
     */
    public function totals(DiningOrder $order, iterable $items): array
    {
        $subtotal = 0;

        foreach ($items as $item) {
            $subtotal += $item->totalCents();
        }

        $serviceCharge = (int) round($subtotal * (float) $order->service_charge_percent / 100);

        return ['subtotal' => $subtotal, 'service_charge' => $serviceCharge, 'total' => $subtotal + $serviceCharge];
    }

    /**
     * @param  list<int>  $optionIds
     * @return list<ModifierSnapshot>
     */
    private function chosenModifiers(Product $product, array $optionIds): array
    {
        $chosen = [];

        foreach ($product->modifierGroups as $group) {
            $picked = $group->options->filter(fn (ModifierOption $option): bool => in_array($option->id, $optionIds, true));
            $this->ensureGroupSatisfied($group, $picked->count());

            foreach ($picked as $option) {
                $chosen[] = ['option_id' => $option->id, 'group' => $group->name, 'name' => $option->name, 'price' => $option->price];
            }
        }

        if (count($chosen) !== count(array_unique($optionIds))) {
            throw ValidationException::withMessages(['modifier_option_ids' => "One of the choices is not offered for {$product->name}."]);
        }

        return $chosen;
    }

    private function ensureGroupSatisfied(ModifierGroup $group, int $count): void
    {
        if ($count < $group->min_select) {
            throw ValidationException::withMessages(['modifier_option_ids' => "{$group->name}: choose at least {$group->min_select}."]);
        }

        if ($count > $group->max_select) {
            throw ValidationException::withMessages(['modifier_option_ids' => "{$group->name}: choose at most {$group->max_select}."]);
        }
    }

    /**
     * @param  BillSelection  $selection
     * @return list<DiningOrderItem>
     */
    private function takeSelection(DiningOrder $order, array $selection): array
    {
        $items = $order->items()->payable()->with('product.unit')->get()->keyBy('id');
        $taken = [];

        foreach ($selection as $index => $row) {
            /** @var DiningOrderItem|null $item */
            $item = $items->pull($row['id']);
            $quantity = round((float) $row['quantity'], 3);

            if ($item === null) {
                throw ValidationException::withMessages(["items.{$index}.id" => 'An item on this bill was changed or already paid. Check the bill and try again.']);
            }

            $remaining = round((float) $item->quantity - $quantity, 3);

            if ($quantity <= 0 || $remaining < 0) {
                throw ValidationException::withMessages(["items.{$index}.quantity" => "Only {$item->quantity} {$item->product->name} left to pay."]);
            }

            if ($remaining > 0) {
                $item->replicate()->fill(['quantity' => $remaining])->save();
                $item->update(['quantity' => $quantity]);
            }

            $taken[] = $item;
        }

        return $taken;
    }

    /**
     * @return PricedLine
     */
    private function pricedLine(DiningOrderItem $item): array
    {
        return [
            'product' => $item->product,
            'product_unit_id' => $item->product_unit_id,
            'unit_name' => $item->unit_name,
            'conversion_factor' => $item->conversion_factor,
            'quantity' => $item->quantity,
            'base_quantity' => number_format((float) $item->quantity * (float) $item->conversion_factor, 3, '.', ''),
            'unit_price' => Money::toCents($item->unit_price),
            'unit_cost' => (int) round(Money::toCents($item->product->cost) * (float) $item->conversion_factor),
            'discount_type' => null,
            'discount_value' => 0,
            'discount_amount' => 0,
            'line_total' => $item->totalCents(),
            'modifiers' => $item->modifiers ?? [],
            'notes' => $item->notes,
        ];
    }

    private function sendNewItems(DiningOrder $order, ?Sale $paidBy = null): ?int
    {
        $items = $order->items()
            ->where('status', DiningItemStatus::New)
            ->when($paidBy, fn ($query, Sale $sale) => $query->where('sale_id', $sale->id))
            ->get();

        if ($items->isEmpty()) {
            return null;
        }

        $round = (int) $order->items()->max('round') + 1;

        foreach ($items as $item) {
            $item->update([
                'status' => $item->station instanceof KitchenStation ? DiningItemStatus::Sent : DiningItemStatus::Served,
                'round' => $round,
                'sent_at' => now(),
            ]);
        }

        return $round;
    }

    private function cancelSent(DiningOrderItem $item, User $user, ?string $reason): void
    {
        if ($item->status !== DiningItemStatus::Sent && ! $user->can('sales.void.approve')) {
            throw ValidationException::withMessages(['item' => "{$item->product->name} is already being prepared. A manager must cancel it."]);
        }

        if (blank($reason)) {
            throw ValidationException::withMessages(['reason' => 'Enter why it is cancelled.']);
        }

        $item->update(['status' => DiningItemStatus::Cancelled, 'cancelled_by' => $user->id, 'cancel_reason' => $reason]);
    }

    private function closeIfSettled(DiningOrder $order): void
    {
        if (! $order->items()->payable()->exists()) {
            $order->update(['status' => DiningOrderStatus::Paid, 'closed_at' => now()]);
        }
    }

    /**
     * Lock a table and make sure it is free.
     */
    private function claimTable(?int $tableId): DiningTable
    {
        /** @var DiningTable|null $table */
        $table = DiningTable::query()->lockForUpdate()->find($tableId);

        if ($table === null || ! $table->is_active) {
            throw ValidationException::withMessages(['dining_table_id' => 'Choose a table.']);
        }

        if ($table->openOrder()->exists()) {
            throw ValidationException::withMessages(['dining_table_id' => "{$table->name} already has an open order."]);
        }

        return $table;
    }

    private function lockItem(DiningOrderItem $item): DiningOrderItem
    {
        $this->lockOpen($item->order);

        /** @var DiningOrderItem $item */
        $item = DiningOrderItem::query()->with(['product', 'order'])->lockForUpdate()->findOrFail($item->id);

        if (! $item->isPayable()) {
            throw ValidationException::withMessages(['item' => 'This item is already paid or cancelled.']);
        }

        return $item;
    }

    private function lockOpen(DiningOrder $order): DiningOrder
    {
        /** @var DiningOrder $locked */
        $locked = DiningOrder::query()->lockForUpdate()->findOrFail($order->id);
        $this->ensureOpen($locked);

        return $locked;
    }

    private function ensureOpen(DiningOrder $order): void
    {
        if ($order->status !== DiningOrderStatus::Open) {
            throw ValidationException::withMessages(['order' => "Order {$order->number} is already closed."]);
        }
    }
}
