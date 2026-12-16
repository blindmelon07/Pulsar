<?php

use App\Enums\BusinessType;
use App\Enums\DiningItemStatus;
use App\Enums\DiningOrderStatus;
use App\Enums\DiningOrderType;
use App\Enums\KitchenStation;
use App\Enums\Role;
use App\Models\DiningOrder;
use App\Models\DiningTable;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\Sale;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\DiningOrderService;
use App\Services\RestaurantSettings;
use App\Services\SaleService;
use App\Services\StockLedger;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    $this->warehouse = Warehouse::factory()->create();
    $this->cashier = userWithRole(Role::Cashier);
    $this->manager = userWithRole(Role::Manager);
    $this->table = DiningTable::factory()->create(['name' => 'Table 1']);
    app(RestaurantSettings::class)->update(BusinessType::Restaurant, 10);
});

function openOrder(User $user, ?DiningTable $table = null): DiningOrder
{
    return app(DiningOrderService::class)->open([
        'type' => $table ? DiningOrderType::DineIn : DiningOrderType::Takeout,
        'dining_table_id' => $table?->id,
    ], $user);
}

/**
 * @param  array<string, mixed>  $attributes
 */
function menuItem(string $price = '100.00', array $attributes = []): Product
{
    return Product::factory()->create(['price' => $price, 'cost' => '40.00', 'kitchen_station' => KitchenStation::Kitchen, ...$attributes]);
}

/**
 * Every unpaid item of the order, as the payment endpoint expects it.
 *
 * @return list<array{id: int, quantity: string}>
 */
function wholeBill(DiningOrder $order): array
{
    return $order->items()->payable()->get()->map(fn ($item) => ['id' => $item->id, 'quantity' => $item->quantity])->all();
}

function onHand(Warehouse $warehouse, Product $product): string
{
    return app(StockLedger::class)->onHand($warehouse, $product);
}

describe('business type', function () {
    it('hides the restaurant pages from retail businesses', function () {
        app(RestaurantSettings::class)->update(BusinessType::Retail, 0);

        $this->actingAs($this->manager)->get(route('orders.index'))->assertRedirect(route('dashboard'));
        $this->actingAs($this->manager)->getJson(route('kitchen.index'))->assertForbidden();
    });

    it('lets an admin switch the business to a restaurant with a service charge', function () {
        app(RestaurantSettings::class)->update(BusinessType::Retail, 0);

        $this->actingAs(userWithRole(Role::Admin))
            ->put(route('settings.business-type.update'), ['business_type' => 'restaurant', 'service_charge_percent' => '12.5'])
            ->assertSessionHasNoErrors();

        expect(app(RestaurantSettings::class)->isRestaurant())->toBeTrue()
            ->and(app(RestaurantSettings::class)->serviceChargePercent())->toBe(12.5);
    });

    it('cannot go back to retail while orders are open', function () {
        openOrder($this->cashier, $this->table);

        $this->actingAs(userWithRole(Role::Admin))
            ->put(route('settings.business-type.update'), ['business_type' => 'retail', 'service_charge_percent' => '0'])
            ->assertSessionHasErrors('business_type');

        expect(app(RestaurantSettings::class)->isRestaurant())->toBeTrue();
    });

    it('is off limits without the settings permission', function () {
        $this->actingAs($this->manager)
            ->put(route('settings.business-type.update'), ['business_type' => 'retail', 'service_charge_percent' => '0'])
            ->assertForbidden();
    });
});

describe('orders', function () {
    it('opens a table once and refuses a second open order on it', function () {
        $this->actingAs($this->cashier)
            ->post(route('orders.store'), ['type' => 'dine_in', 'dining_table_id' => $this->table->id, 'guests' => 3])
            ->assertRedirect(route('orders.show', DiningOrder::query()->sole()));

        $this->actingAs($this->cashier)
            ->post(route('orders.store'), ['type' => 'dine_in', 'dining_table_id' => $this->table->id])
            ->assertSessionHasErrors(['dining_table_id' => 'Table 1 already has an open order.']);

        expect(DiningOrder::query()->sole()->service_charge_percent)->toBe('10.00');
    });

    it('needs the orders permission', function () {
        $this->actingAs(userWithRole(Role::Warehouse))->get(route('orders.index'))->assertForbidden();
    });

    it('shows the floor and the order screen', function () {
        $order = openOrder($this->cashier, $this->table);
        app(DiningOrderService::class)->addItem($order, ['product_id' => menuItem()->id, 'quantity' => 2], $this->cashier);

        $this->actingAs($this->cashier)->get(route('orders.index'))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('orders/index')->where('tables.0.order.total', '220.00')->where('tables.0.order.unsent', 1));
        $this->actingAs($this->cashier)->get(route('orders.show', $order))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('orders/show')->where('order.service_charge', '20.00')->has('menu', 1));
        $this->actingAs($this->cashier)->get(route('orders.bill', $order))->assertOk();
    });

    it('raises the quantity when the same item is added again', function () {
        $order = openOrder($this->cashier, $this->table);
        $product = menuItem();

        foreach ([1, 2] as $quantity) {
            $this->actingAs($this->cashier)->post(route('orders.items.store', $order), ['product_id' => $product->id, 'quantity' => $quantity])->assertSessionHasNoErrors();
        }

        expect($order->items()->sole()->quantity)->toBe('3.000');
    });

    it('refuses products that are not on the menu', function () {
        $order = openOrder($this->cashier, $this->table);

        $this->actingAs($this->cashier)
            ->post(route('orders.items.store', $order), ['product_id' => menuItem(attributes: ['show_on_menu' => false])->id, 'quantity' => 1])
            ->assertSessionHasErrors('product_id');
    });

    it('moves an order to another table', function () {
        $order = openOrder($this->cashier, $this->table);
        $other = DiningTable::factory()->create();

        $this->actingAs($this->cashier)->put(route('orders.update', $order), ['dining_table_id' => $other->id])->assertSessionHasNoErrors();

        expect($order->refresh()->dining_table_id)->toBe($other->id)
            ->and($this->table->openOrder()->exists())->toBeFalse();
    });

    it('merges one order into another', function () {
        $from = openOrder($this->cashier, $this->table);
        $into = openOrder($this->cashier, DiningTable::factory()->create());
        $product = menuItem();

        foreach ([$from, $into] as $order) {
            app(DiningOrderService::class)->addItem($order, ['product_id' => $product->id, 'quantity' => 1], $this->cashier);
            app(DiningOrderService::class)->send($order);
        }

        $this->actingAs($this->cashier)->post(route('orders.merge', $from), ['target_id' => $into->id])->assertRedirect(route('orders.show', $into));

        expect($from->refresh()->status)->toBe(DiningOrderStatus::Cancelled)
            ->and($into->items()->orderBy('round')->pluck('round')->all())->toBe([1, 2]);
    });
});

describe('modifiers', function () {
    beforeEach(function () {
        $this->size = ModifierGroup::factory()->create(['name' => 'Size', 'min_select' => 1, 'max_select' => 1]);
        $this->regular = $this->size->options()->create(['name' => 'Regular', 'price' => 0]);
        $this->large = $this->size->options()->create(['name' => 'Large', 'price' => 25]);
        $this->product = menuItem('100.00');
        $this->product->modifierGroups()->attach($this->size);
        $this->order = openOrder($this->cashier, $this->table);
    });

    it('adds the extra price and keeps it when the menu changes later', function () {
        $this->actingAs($this->cashier)
            ->post(route('orders.items.store', $this->order), ['product_id' => $this->product->id, 'quantity' => 2, 'modifier_option_ids' => [$this->large->id]])
            ->assertSessionHasNoErrors();
        $this->large->update(['price' => 99]);

        $item = $this->order->items()->sole();
        expect($item->unit_price)->toBe('125.00')->and($item->modifierNames())->toBe(['Large']);
    });

    it('enforces how many choices a group needs', function (array $picked, string $message) {
        $ids = array_map(fn (string $name): int => $this->{$name}->id, $picked);

        $this->actingAs($this->cashier)
            ->post(route('orders.items.store', $this->order), ['product_id' => $this->product->id, 'quantity' => 1, 'modifier_option_ids' => $ids])
            ->assertSessionHasErrors(['modifier_option_ids' => $message]);
    })->with([
        'too few' => [[], 'Size: choose at least 1.'],
        'too many' => [['regular', 'large'], 'Size: choose at most 1.'],
    ]);

    it('refuses a choice the product does not offer', function () {
        $foreign = ModifierGroup::factory()->create()->options()->create(['name' => 'Extra shot', 'price' => 50]);

        $this->actingAs($this->cashier)
            ->post(route('orders.items.store', $this->order), ['product_id' => $this->product->id, 'quantity' => 1, 'modifier_option_ids' => [$this->large->id, $foreign->id]])
            ->assertSessionHasErrors('modifier_option_ids');
    });

    it('keeps the ids of existing choices when a group is edited', function () {
        $this->actingAs($this->manager)->put(route('modifier-groups.update', $this->size), [
            'name' => 'Cup size', 'min_select' => 1, 'max_select' => 1,
            'options' => [['id' => $this->large->id, 'name' => 'Grande', 'price' => 30], ['name' => 'Venti', 'price' => 45]],
        ])->assertSessionHasNoErrors();

        expect($this->size->options()->pluck('name')->all())->toBe(['Grande', 'Venti'])
            ->and($this->large->refresh()->name)->toBe('Grande');
    });
});

describe('kitchen', function () {
    beforeEach(function () {
        $this->order = openOrder($this->cashier, $this->table);
        $this->orders = app(DiningOrderService::class);
        $this->dish = $this->orders->addItem($this->order, ['product_id' => menuItem()->id, 'quantity' => 1], $this->cashier);
        $this->drink = $this->orders->addItem($this->order, ['product_id' => menuItem(attributes: ['kitchen_station' => KitchenStation::Bar])->id, 'quantity' => 1], $this->cashier);
        $this->water = $this->orders->addItem($this->order, ['product_id' => menuItem(attributes: ['kitchen_station' => null])->id, 'quantity' => 1], $this->cashier);
    });

    it('sends each item to its station and treats items without one as served', function () {
        $this->actingAs($this->cashier)->post(route('orders.send', $this->order))->assertSessionHasNoErrors();

        expect($this->dish->refresh()->status)->toBe(DiningItemStatus::Sent)
            ->and($this->water->refresh()->status)->toBe(DiningItemStatus::Served);

        $this->actingAs($this->cashier)->get(route('kitchen.index', ['station' => 'bar']))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('kitchen/index')->has('tickets', 1)->has('tickets.0.items', 1)->where('tickets.0.items.0.id', $this->drink->id));
        $this->actingAs($this->cashier)->get(route('orders.ticket', $this->order))->assertInertia(fn (AssertableInertia $page) => $page
            ->component('print/kitchen-ticket')->has('stations', 2));
    });

    it('moves an item one step at a time', function () {
        $this->orders->send($this->order);

        $this->actingAs($this->cashier)->post(route('kitchen.items.advance', $this->dish), ['status' => 'ready'])->assertSessionHasErrors('item');
        $this->actingAs($this->cashier)->post(route('kitchen.items.advance', $this->dish), ['status' => 'preparing'])->assertSessionHasNoErrors();

        expect($this->dish->refresh()->status)->toBe(DiningItemStatus::Preparing);
    });

    it('lets only a manager cancel an item being prepared, with a reason', function () {
        $this->orders->send($this->order);
        $this->orders->advance($this->dish, DiningItemStatus::Preparing);

        $this->actingAs($this->cashier)->post(route('order-items.cancel', $this->dish), ['reason' => 'Changed mind'])->assertSessionHasErrors('item');
        $this->actingAs($this->manager)->post(route('order-items.cancel', $this->dish))->assertSessionHasErrors('reason');
        $this->actingAs($this->manager)->post(route('order-items.cancel', $this->dish), ['reason' => 'Changed mind'])->assertSessionHasNoErrors();

        expect($this->dish->refresh()->status)->toBe(DiningItemStatus::Cancelled)->and($this->dish->cancelled_by)->toBe($this->manager->id);
    });

    it('cancels a whole order and frees the table', function () {
        $this->orders->send($this->order);

        $this->actingAs($this->manager)->post(route('orders.cancel', $this->order), ['reason' => 'Walked out'])->assertRedirect(route('orders.index'));

        expect($this->order->refresh()->status)->toBe(DiningOrderStatus::Cancelled)
            ->and($this->table->openOrder()->exists())->toBeFalse();
    });
});

describe('payment', function () {
    beforeEach(function () {
        $this->orders = app(DiningOrderService::class);
        $this->order = openOrder($this->cashier, $this->table);
        $this->beer = stockedProduct($this->warehouse, 24, ['price' => '100.00']);
        $this->orders->addItem($this->order, ['product_id' => $this->beer->id, 'quantity' => 4], $this->cashier);
    });

    it('needs an open register session', function () {
        $this->actingAs($this->cashier)->post(route('orders.payments.store', $this->order), [
            'items' => wholeBill($this->order), 'payments' => [['method' => 'cash', 'amount' => '500']],
        ]);

        expect(Sale::query()->count())->toBe(0);
    });

    it('turns the order into a sale with the service charge and closes it', function () {
        openSession($this->cashier, $this->warehouse);

        $this->actingAs($this->cashier)->post(route('orders.payments.store', $this->order), [
            'items' => wholeBill($this->order), 'payments' => [['method' => 'cash', 'amount' => '500']],
        ])->assertSessionHasNoErrors();

        $sale = Sale::query()->sole();
        expect($sale->subtotal)->toBe('400.00')
            ->and($sale->service_charge)->toBe('40.00')
            ->and($sale->amount_due)->toBe('440.00')
            ->and($sale->change_given)->toBe('60.00')
            ->and($this->order->refresh()->status)->toBe(DiningOrderStatus::Paid)
            ->and(onHand($this->warehouse, $this->beer))->toBe('20.000');
        $this->actingAs($this->cashier)->get(route('sales.receipt', $sale))->assertInertia(fn (AssertableInertia $page) => $page->where('sale.dining_order', 'Table 1'));
    });

    it('charges the service charge on the discounted amount', function () {
        $session = openSession($this->manager, $this->warehouse);

        $sale = $this->orders->pay($this->order, wholeBill($this->order), [
            'order_discount_type' => 'percent', 'order_discount_value' => 20, 'payments' => [['method' => 'cash', 'amount' => 352]],
        ], $this->manager, $session);

        expect($sale->service_charge)->toBe('32.00')->and($sale->amount_due)->toBe('352.00');
    });

    it('splits the bill by quantity and stays open until everything is paid', function () {
        openSession($this->cashier, $this->warehouse);
        $item = $this->order->items()->sole();
        $pay = fn (array $items) => $this->actingAs($this->cashier)->post(route('orders.payments.store', $this->order), [
            'items' => $items, 'payments' => [['method' => 'cash', 'amount' => '500']],
        ]);

        $pay([['id' => $item->id, 'quantity' => 1]])->assertSessionHasNoErrors();
        expect($this->order->refresh()->status)->toBe(DiningOrderStatus::Open)
            ->and($this->order->items()->payable()->sole()->quantity)->toBe('3.000');

        $pay([['id' => $item->id, 'quantity' => 1]])->assertSessionHasErrors('items.0.id');

        $pay(wholeBill($this->order))->assertSessionHasNoErrors();
        expect($this->order->refresh()->status)->toBe(DiningOrderStatus::Paid)
            ->and(Sale::query()->orderBy('id')->pluck('amount_due')->all())->toBe(['110.00', '330.00'])
            ->and(onHand($this->warehouse, $this->beer))->toBe('20.000');
    });

    it('refuses to pay for more than was ordered', function () {
        openSession($this->cashier, $this->warehouse);

        $this->actingAs($this->cashier)->post(route('orders.payments.store', $this->order), [
            'items' => [['id' => $this->order->items()->sole()->id, 'quantity' => 5]], 'payments' => [['method' => 'cash', 'amount' => '900']],
        ])->assertSessionHasErrors('items.0.quantity');
    });

    it('closes a partly paid order when the rest is cancelled', function () {
        $session = openSession($this->cashier, $this->warehouse);
        $item = $this->order->items()->sole();
        $this->orders->pay($this->order, [['id' => $item->id, 'quantity' => 3]], ['payments' => [['method' => 'cash', 'amount' => 330]]], $this->cashier, $session);

        $this->actingAs($this->cashier)->post(route('order-items.cancel', $this->order->items()->payable()->sole()))->assertSessionHasNoErrors();

        expect($this->order->refresh()->status)->toBe(DiningOrderStatus::Paid);
    });

    it('sends items that were paid before being sent', function () {
        $session = openSession($this->cashier, $this->warehouse);
        $takeout = openOrder($this->cashier);
        $item = $this->orders->addItem($takeout, ['product_id' => menuItem()->id, 'quantity' => 1], $this->cashier);

        $sale = $this->orders->pay($takeout, wholeBill($takeout), ['payments' => [['method' => 'cash', 'amount' => 100]]], $this->cashier, $session);

        expect($item->refresh()->status)->toBe(DiningItemStatus::Sent)->and($sale->service_charge)->toBe('0.00');
    });
});

describe('recipes', function () {
    beforeEach(function () {
        $this->rum = stockedProduct($this->warehouse, 1, ['name' => 'Rum', 'cost' => '1000.00']);
        $this->cola = stockedProduct($this->warehouse, 10, ['name' => 'Cola', 'cost' => '50.00']);
        $this->cocktail = menuItem('180.00', ['name' => 'Rum Coke']);
        $this->cocktail->recipeItems()->createMany([
            ['ingredient_id' => $this->rum->id, 'quantity' => '0.045'],
            ['ingredient_id' => $this->cola->id, 'quantity' => '0.200'],
        ]);
        $this->sell = fn (array $payload = []) => $this->actingAs($this->cashier)->post(route('pos.sales.store'), [
            'items' => [['product_id' => $this->cocktail->id, 'quantity' => 2]], 'payments' => [['method' => 'cash', 'amount' => '10000']], ...$payload,
        ]);
    });

    it('deducts the ingredients instead of the dish and costs the sale from them', function () {
        openSession($this->cashier, $this->warehouse);

        ($this->sell)()->assertSessionHasNoErrors();

        expect(onHand($this->warehouse, $this->rum))->toBe('0.910')
            ->and(onHand($this->warehouse, $this->cola))->toBe('9.600')
            ->and(onHand($this->warehouse, $this->cocktail))->toBe('0.000')
            ->and(Sale::query()->sole()->items()->sole()->unit_cost)->toBe('55.00');
    });

    it('refuses a POS sale when an ingredient runs out', function () {
        openSession($this->cashier, $this->warehouse);

        ($this->sell)(['items' => [['product_id' => $this->cocktail->id, 'quantity' => 23]]])->assertSessionHasErrors('items.0.quantity');

        expect(Sale::query()->count())->toBe(0)->and(onHand($this->warehouse, $this->cola))->toBe('10.000');
    });

    it('still takes payment for a served order when an ingredient ran out', function () {
        $session = openSession($this->cashier, $this->warehouse);
        $order = openOrder($this->cashier);
        $orders = app(DiningOrderService::class);
        $orders->addItem($order, ['product_id' => $this->cocktail->id, 'quantity' => 23], $this->cashier);

        $orders->pay($order, wholeBill($order), ['payments' => [['method' => 'cash', 'amount' => 4140]]], $this->cashier, $session);

        expect(onHand($this->warehouse, $this->rum))->toBe('-0.035');
    });

    it('deducts the ingredient of a chosen modifier', function () {
        $session = openSession($this->cashier, $this->warehouse);
        $group = ModifierGroup::factory()->create();
        $double = $group->options()->create(['name' => 'Double', 'price' => 60, 'ingredient_id' => $this->rum->id, 'ingredient_quantity' => '0.045']);
        $this->cocktail->modifierGroups()->attach($group);
        $order = openOrder($this->cashier);
        $orders = app(DiningOrderService::class);
        $orders->addItem($order, ['product_id' => $this->cocktail->id, 'quantity' => 1, 'modifier_option_ids' => [$double->id]], $this->cashier);

        $sale = $orders->pay($order, wholeBill($order), ['payments' => [['method' => 'cash', 'amount' => 240]]], $this->cashier, $session);

        expect(onHand($this->warehouse, $this->rum))->toBe('0.910')
            ->and($sale->items()->sole()->modifiers)->toHaveCount(1);
    });

    it('puts ingredients back when the sale is voided, even after the recipe changed', function () {
        openSession($this->cashier, $this->warehouse);
        ($this->sell)();
        $this->cocktail->recipeItems()->delete();
        $service = app(SaleService::class);

        $service->approveVoid($service->requestVoid(Sale::query()->sole(), $this->cashier, 'Wrong order'), $this->manager);

        expect(onHand($this->warehouse, $this->rum))->toBe('1.000')->and(onHand($this->warehouse, $this->cocktail))->toBe('0.000');
    });

    it('does not put ingredients back when a dish is refunded', function () {
        openSession($this->cashier, $this->warehouse);
        ($this->sell)();
        $sale = Sale::query()->sole();

        $this->actingAs($this->manager)->post(route('sales.returns.store', $sale), [
            'items' => [['sale_item_id' => $sale->items()->sole()->id, 'quantity' => 1]], 'refund_mode' => 'cash', 'reason' => 'Too strong',
        ])->assertSessionHasNoErrors();

        expect($sale->refresh()->returned_total)->toBe('180.00')->and(onHand($this->warehouse, $this->rum))->toBe('0.910');
    });

    it('sells a product that is not stock-tracked without touching stock', function () {
        openSession($this->cashier, $this->warehouse);
        $corkage = menuItem('300.00', ['track_stock' => false]);

        ($this->sell)(['items' => [['product_id' => $corkage->id, 'quantity' => 1]]])->assertSessionHasNoErrors();

        expect(onHand($this->warehouse, $corkage))->toBe('0.000')->and(Sale::query()->count())->toBe(1);
    });

    it('saves a recipe and refuses an ingredient that has a recipe itself', function () {
        $dish = menuItem();
        $save = fn (Product $ingredient) => $this->actingAs($this->manager)->put(route('menu.recipe.update', $dish), [
            'ingredients' => [['ingredient_id' => $ingredient->id, 'quantity' => '0.5']], 'modifier_group_ids' => [],
        ]);

        $save($this->cocktail)->assertSessionHasErrors('ingredients.0.ingredient_id');
        $save($dish)->assertSessionHasErrors('ingredients.0.ingredient_id');
        $save($this->cola)->assertSessionHasNoErrors();

        expect($dish->recipeItems()->sole()->quantity)->toBe('0.500');
        $this->actingAs($this->manager)->get(route('menu.recipe.edit', $dish))->assertOk();
        $this->actingAs($this->manager)->get(route('menu.index'))->assertOk();
    });
});

it('manages tables but keeps those with past orders', function () {
    $this->actingAs($this->manager)->post(route('dining-tables.store'), ['name' => 'Bar 1', 'area' => 'Bar', 'seats' => 1])->assertSessionHasNoErrors();
    openOrder($this->cashier, $this->table);

    $this->actingAs($this->manager)->delete(route('dining-tables.destroy', $this->table));
    $this->actingAs($this->manager)->delete(route('dining-tables.destroy', DiningTable::query()->where('name', 'Bar 1')->sole()));

    expect(DiningTable::query()->pluck('name')->all())->toBe(['Table 1']);
});
