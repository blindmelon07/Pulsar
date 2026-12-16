<?php

namespace App\Http\Controllers\Restaurant;

use App\Enums\DiningItemStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\DiningOrderItemRequest;
use App\Models\DiningOrder;
use App\Models\DiningOrderItem;
use App\Models\User;
use App\Services\DiningOrderService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DiningOrderItemController extends Controller
{
    public function __construct(private DiningOrderService $orders) {}

    public function store(DiningOrderItemRequest $request, DiningOrder $order): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->orders->addItem($order, $request->itemData(), $user);

        return back();
    }

    public function update(Request $request, DiningOrderItem $item): RedirectResponse
    {
        $this->orders->updateItem($item, $request->validate([
            'quantity' => ['sometimes', 'required', 'numeric', 'min:0.001', 'max:9999'],
            'notes' => ['sometimes', 'nullable', 'string', 'max:200'],
        ]));

        return back();
    }

    public function cancel(Request $request, DiningOrderItem $item): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);
        /** @var User $user */
        $user = $request->user();
        $this->orders->cancelItem($item, $user, $validated['reason'] ?? null);

        return back();
    }

    public function serve(DiningOrderItem $item): RedirectResponse
    {
        $this->orders->advance($item, DiningItemStatus::Served);

        return back();
    }
}
