<?php

namespace App\Http\Controllers\Restaurant;

use App\Enums\DiningItemStatus;
use App\Enums\DiningOrderType;
use App\Enums\KitchenStation;
use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\DiningOrder;
use App\Models\DiningOrderItem;
use App\Models\DiningTable;
use App\Models\ModifierGroup;
use App\Models\ModifierOption;
use App\Models\Product;
use App\Models\ProductUnit;
use App\Models\Sale;
use App\Models\User;
use App\Services\CompanySettings;
use App\Services\DiningOrderService;
use App\Services\RegisterSessionService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The floor (tables, tabs and takeout) and the order screen.
 */
class DiningOrderController extends Controller
{
    public function __construct(private DiningOrderService $orders) {}

    public function index(): Response
    {
        $open = DiningOrder::query()->open()
            ->with(['diningTable:id,name', 'user:id,name', 'items' => fn ($query) => $query->payable()])
            ->orderBy('opened_at')
            ->get();
        $byTable = $open->whereNotNull('dining_table_id')->keyBy('dining_table_id');

        return Inertia::render('orders/index', [
            'tables' => DiningTable::query()->orderBy('area')->orderBy('name')->get()->toBase()
                ->filter(fn (DiningTable $table): bool => $table->is_active || $byTable->has($table->id))
                ->values()
                ->map(fn (DiningTable $table): array => [
                    'id' => $table->id,
                    'name' => $table->name,
                    'area' => $table->area,
                    'seats' => $table->seats,
                    'order' => ($order = $byTable->get($table->id)) === null ? null : $this->summary($order),
                ]),
            'others' => $open->whereNull('dining_table_id')->values()->toBase()->map(fn (DiningOrder $order): array => $this->summary($order)),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'type' => ['required', Rule::enum(DiningOrderType::class)],
            'dining_table_id' => ['nullable', 'required_if:type,'.DiningOrderType::DineIn->value, 'integer'],
            'name' => ['nullable', 'required_if:type,'.DiningOrderType::Tab->value, 'string', 'max:100'],
            'guests' => ['nullable', 'integer', 'min:1', 'max:500'],
        ], ['name.required_if' => 'Enter a name for the tab.']);

        /** @var User $user */
        $user = $request->user();
        $order = $this->orders->open([
            'type' => DiningOrderType::from($validated['type']),
            'dining_table_id' => isset($validated['dining_table_id']) ? (int) $validated['dining_table_id'] : null,
            'name' => $validated['name'] ?? null,
            'guests' => isset($validated['guests']) ? (int) $validated['guests'] : null,
        ], $user);

        return redirect()->route('orders.show', $order);
    }

    public function show(Request $request, DiningOrder $order, RegisterSessionService $sessions): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('orders/show', [
            'order' => fn (): array => $this->present($order),
            'menu' => fn (): array => $this->menu(),
            'freeTables' => fn () => DiningTable::query()->where('is_active', true)->whereDoesntHave('openOrder')->orderBy('name')->get(['id', 'name']),
            'otherOrders' => fn () => DiningOrder::query()->open()->whereKeyNot($order->id)->with('diningTable:id,name')->orderBy('opened_at')->get()
                ->map(fn (DiningOrder $other): array => ['id' => $other->id, 'name' => $other->title()]),
            'paymentMethods' => PaymentMethod::options(),
            'maxDiscountPercent' => (float) config('pulsar.pos.max_discount_percent'),
            'can' => fn (): array => [
                'pay' => $user->can('pos.use'),
                'hasSession' => $user->can('pos.use') && $sessions->currentFor($user) !== null,
                'overrideDiscount' => $user->can('sales.discount.override'),
                'receipt' => $user->can('sales.view'),
            ],
        ]);
    }

    public function update(Request $request, DiningOrder $order): RedirectResponse
    {
        $validated = $request->validate([
            'dining_table_id' => ['sometimes', 'required', 'integer'],
            'name' => ['sometimes', 'nullable', 'string', 'max:100'],
            'guests' => ['sometimes', 'nullable', 'integer', 'min:1', 'max:500'],
            'service_charge_percent' => ['sometimes', 'required', 'numeric', 'min:0', 'max:100'],
        ]);

        if (isset($validated['dining_table_id'])) {
            $validated['dining_table_id'] = (int) $validated['dining_table_id'];
        }

        $this->orders->update($order, $validated);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Order updated.']);

        return back();
    }

    public function send(DiningOrder $order): RedirectResponse
    {
        $round = $this->orders->send($order);

        Inertia::flash('toast', $round === null
            ? ['type' => 'error', 'message' => 'There is nothing new to send.']
            : ['type' => 'success', 'message' => "Round {$round} sent."]);

        return back();
    }

    public function merge(Request $request, DiningOrder $order): RedirectResponse
    {
        $validated = $request->validate(['target_id' => ['required', 'integer', Rule::exists('dining_orders', 'id')]]);
        $target = $this->orders->merge($order, DiningOrder::query()->whereKey((int) $validated['target_id'])->firstOrFail());

        Inertia::flash('toast', ['type' => 'success', 'message' => "Merged into {$target->number}."]);

        return redirect()->route('orders.show', $target);
    }

    public function cancel(Request $request, DiningOrder $order): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        /** @var User $user */
        $user = $request->user();
        $this->orders->cancel($order, $user, $validated['reason'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Order {$order->number} cancelled."]);

        return redirect()->route('orders.index');
    }

    /**
     * The bill to hand to the guests before they pay. Not a receipt.
     */
    public function bill(DiningOrder $order): Response
    {
        return Inertia::render('print/bill', [
            'order' => $this->present($order),
            'company' => app(CompanySettings::class)->all(),
        ]);
    }

    /**
     * Printable kitchen/bar tickets of one round (the latest by default), one per station.
     */
    public function ticket(Request $request, DiningOrder $order): Response
    {
        $order->load('diningTable:id,name');
        $round = $request->integer('round') ?: (int) $order->items()->max('round');

        $stations = $order->items()
            ->where('round', $round)
            ->whereNotNull('station')
            ->where('status', '!=', DiningItemStatus::Cancelled)
            ->with(['product:id,name,deleted_at', 'user:id,name'])
            ->orderBy('id')
            ->get()
            ->toBase()
            ->groupBy(fn (DiningOrderItem $item): string => (string) $item->station?->value)
            ->map(function (Collection $items, string $station): array {
                /** @var DiningOrderItem $first */
                $first = $items->first();

                return [
                    'station' => KitchenStation::from($station)->label(),
                    'sent_at' => $first->sent_at?->toIso8601String(),
                    'server' => $first->user->name,
                    'items' => $items->map(fn (DiningOrderItem $item): array => $this->presentItem($item))->values(),
                ];
            })
            ->values();

        return Inertia::render('print/kitchen-ticket', [
            'order' => ['number' => $order->number, 'title' => $order->title(), 'type' => $order->type->label(), 'guests' => $order->guests],
            'round' => $round,
            'stations' => $stations,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function summary(DiningOrder $order): array
    {
        return [
            'id' => $order->id,
            'number' => $order->number,
            'title' => $order->title(),
            'name' => $order->name,
            'type' => $order->type->label(),
            'guests' => $order->guests,
            'server' => $order->user->name,
            'opened_at' => $order->opened_at->toIso8601String(),
            'total' => Money::fromCents($this->orders->totals($order, $order->items)['total']),
            'unsent' => $order->items->where('status', DiningItemStatus::New)->count(),
            'ready' => $order->items->where('status', DiningItemStatus::Ready)->count(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function present(DiningOrder $order): array
    {
        $order->load(['diningTable:id,name', 'user:id,name', 'items.product:id,name,deleted_at', 'sales' => fn ($query) => $query->orderBy('id')]);
        $totals = $this->orders->totals($order, $order->items->filter(fn (DiningOrderItem $item): bool => $item->isPayable()));

        return [
            'id' => $order->id,
            'number' => $order->number,
            'title' => $order->title(),
            'type' => $order->type->value,
            'type_label' => $order->type->label(),
            'status' => $order->status->value,
            'status_label' => $order->status->label(),
            'table_id' => $order->dining_table_id,
            'name' => $order->name,
            'guests' => $order->guests,
            'server' => $order->user->name,
            'opened_at' => $order->opened_at->toIso8601String(),
            'cancel_reason' => $order->cancel_reason,
            'service_charge_percent' => (float) $order->service_charge_percent,
            'subtotal' => Money::fromCents($totals['subtotal']),
            'service_charge' => Money::fromCents($totals['service_charge']),
            'total' => Money::fromCents($totals['total']),
            'items' => $order->items->sortBy('id')->values()->toBase()->map(fn (DiningOrderItem $item): array => $this->presentItem($item)),
            'sales' => $order->sales->toBase()->map(fn (Sale $sale): array => ['id' => $sale->id, 'number' => $sale->number, 'amount_due' => $sale->amount_due, 'voided' => $sale->isVoided()]),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function presentItem(DiningOrderItem $item): array
    {
        return [
            'id' => $item->id,
            'name' => $item->product->name,
            'unit_name' => $item->product_unit_id === null ? null : $item->unit_name,
            'quantity' => (float) $item->quantity,
            'unit_price' => $item->unit_price,
            'total' => Money::fromCents($item->totalCents()),
            'modifiers' => $item->modifierNames(),
            'notes' => $item->notes,
            'status' => $item->status->value,
            'status_label' => $item->status->label(),
            'round' => $item->round,
            'paid' => $item->sale_id !== null,
            'cancel_reason' => $item->cancel_reason,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function menu(): array
    {
        return Product::query()
            ->where('is_active', true)
            ->where('show_on_menu', true)
            ->with(['category:id,name', 'unit:id,abbreviation', 'units.unit:id,abbreviation', 'modifierGroups.options'])
            ->orderBy('name')
            ->get()
            ->toBase()
            ->map(fn (Product $product): array => [
                'id' => $product->id,
                'name' => $product->name,
                'category' => $product->category?->name,
                'price' => $product->price,
                'unit' => $product->unit->abbreviation,
                'units' => $product->units->map(fn (ProductUnit $unit): array => ['id' => $unit->id, 'unit' => $unit->unit->abbreviation, 'price' => $unit->price]),
                'modifier_groups' => $product->modifierGroups->map(fn (ModifierGroup $group): array => [
                    'id' => $group->id,
                    'name' => $group->name,
                    'min_select' => $group->min_select,
                    'max_select' => $group->max_select,
                    'options' => $group->options->map(fn (ModifierOption $option): array => ['id' => $option->id, 'name' => $option->name, 'price' => $option->price])->all(),
                ])->all(),
            ])
            ->values()
            ->all();
    }
}
