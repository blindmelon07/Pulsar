<?php

namespace App\Http\Controllers\Restaurant;

use App\Enums\DiningItemStatus;
use App\Enums\KitchenStation;
use App\Http\Controllers\Controller;
use App\Models\DiningOrderItem;
use App\Services\DiningOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The kitchen and bar screens: one ticket per order and round, oldest first.
 */
class KitchenController extends Controller
{
    public function index(Request $request): Response
    {
        $station = KitchenStation::tryFrom($request->string('station')->value());

        $tickets = DiningOrderItem::query()
            ->whereIn('status', DiningItemStatus::inKitchen())
            ->when($station, fn ($query, KitchenStation $station) => $query->where('station', $station))
            ->with(['product:id,name,deleted_at', 'order.diningTable:id,name', 'user:id,name'])
            ->orderBy('sent_at')
            ->orderBy('id')
            ->get()
            ->toBase()
            ->groupBy(fn (DiningOrderItem $item): string => "{$item->dining_order_id}-{$item->round}")
            ->map(function (Collection $items, string $key): array {
                /** @var DiningOrderItem $first */
                $first = $items->first();

                return [
                    'key' => $key,
                    'number' => $first->order->number,
                    'title' => $first->order->title(),
                    'type' => $first->order->type->label(),
                    'round' => $first->round,
                    'server' => $first->user->name,
                    'sent_at' => $first->sent_at?->toIso8601String(),
                    'items' => $items->map(fn (DiningOrderItem $item): array => [
                        'id' => $item->id,
                        'name' => $item->product->name,
                        'quantity' => (float) $item->quantity,
                        'unit_name' => $item->product_unit_id === null ? null : $item->unit_name,
                        'modifiers' => $item->modifierNames(),
                        'notes' => $item->notes,
                        'station' => $item->station?->label(),
                        'status' => $item->status->value,
                        'status_label' => $item->status->label(),
                        'next' => $item->status->next()?->value,
                    ])->values(),
                ];
            })
            ->values();

        return Inertia::render('kitchen/index', [
            'tickets' => $tickets,
            'station' => $station?->value,
            'stations' => KitchenStation::options(),
        ]);
    }

    public function advance(Request $request, DiningOrderItem $item, DiningOrderService $orders): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::enum(DiningItemStatus::class)->only([DiningItemStatus::Preparing, DiningItemStatus::Ready, DiningItemStatus::Served])],
        ]);

        $orders->advance($item, DiningItemStatus::from($validated['status']));

        return back();
    }
}
