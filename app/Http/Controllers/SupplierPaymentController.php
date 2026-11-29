<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Http\Requests\SupplierPaymentRequest;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\PurchaseService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class SupplierPaymentController extends Controller
{
    public function store(SupplierPaymentRequest $request, PurchaseOrder $purchaseOrder, PurchaseService $purchases): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $payment = $purchases->recordPayment(
            $purchaseOrder,
            PaymentMethod::from($request->string('method')->value()),
            $request->string('amount')->value(),
            $request->filled('reference') ? $request->string('reference')->value() : null,
            $request->string('paid_date')->value(),
            $request->filled('notes') ? $request->string('notes')->value() : null,
            $user,
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Supplier payment {$payment->number} recorded."]);

        return back();
    }
}
