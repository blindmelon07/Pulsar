<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Models\SubscriptionPayment;
use App\Services\PayMongo;
use App\Services\SubscriptionBilling;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;

/**
 * Receives PayMongo events on the central domain. Only `checkout_session.payment.paid` matters: it marks the
 * matching subscription payment paid and extends the business. Anything else is acknowledged and ignored.
 */
class PayMongoWebhookController extends Controller
{
    public function __invoke(Request $request, PayMongo $payMongo, SubscriptionBilling $billing): JsonResponse
    {
        if (! $payMongo->hasValidSignature($request->header('Paymongo-Signature'), $request->getContent())) {
            return response()->json(['message' => 'Invalid signature.'], 400);
        }

        if ($request->input('data.attributes.type') !== 'checkout_session.payment.paid') {
            return response()->json(['message' => 'Ignored.']);
        }

        $payment = SubscriptionPayment::query()
            ->where('checkout_session_id', (string) $request->input('data.attributes.data.id'))
            ->first();
        $payments = $request->input('data.attributes.data.attributes.payments', []);
        $paymentId = PayMongo::firstPaidPaymentId(is_array($payments) ? $payments : []);

        if ($payment === null || $paymentId === null) {
            return response()->json(['message' => 'No matching payment.']);
        }

        $paidAmount = (int) data_get(collect($payments)->firstWhere('id', $paymentId), 'attributes.amount');

        if ($paidAmount < $payment->amount) {
            report(new RuntimeException("PayMongo paid {$paidAmount} for subscription payment {$payment->id} of {$payment->amount}."));

            return response()->json(['message' => 'Amount mismatch.']);
        }

        $billing->markPaid($payment, $paymentId);

        return response()->json(['message' => 'OK.']);
    }
}
