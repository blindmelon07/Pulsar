<?php

namespace App\Http\Controllers\Restaurant;

use App\Http\Controllers\Controller;
use App\Http\Requests\DiningPaymentRequest;
use App\Models\DiningOrder;
use App\Models\User;
use App\Services\DiningOrderService;
use App\Services\RegisterSessionService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class DiningOrderPaymentController extends Controller
{
    public function store(DiningPaymentRequest $request, DiningOrder $order, DiningOrderService $orders, RegisterSessionService $sessions): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $session = $sessions->currentFor($user);

        if ($session === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Open a register session in the POS before taking payment.']);

            return back();
        }

        $sale = $orders->pay($order, $request->selection(), [...$request->tenderData(), ...$request->cartAdjustments()], $user, $session);

        Inertia::flash('completedSale', [
            'id' => $sale->id,
            'number' => $sale->number,
            'total' => $sale->amount_due,
            'change' => $sale->change_given,
            'balance' => $sale->balance,
        ]);

        return back();
    }
}
