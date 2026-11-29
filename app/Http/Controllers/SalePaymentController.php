<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Http\Requests\PaymentRequest;
use App\Models\Sale;
use App\Models\User;
use App\Services\RegisterSessionService;
use App\Services\SaleService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class SalePaymentController extends Controller
{
    /**
     * Record money received against a sale's balance. Cash goes into the user's open register session, if any.
     */
    public function store(PaymentRequest $request, Sale $sale, SaleService $sales, RegisterSessionService $sessions): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $sales->recordPayment(
            $sale,
            PaymentMethod::from($request->string('method')->value()),
            $request->validated('amount'),
            $request->validated('reference'),
            $user,
            $sessions->currentFor($user),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Payment recorded.']);

        return back();
    }
}
