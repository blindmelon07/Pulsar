<?php

namespace App\Services;

use App\Enums\Plan;
use App\Mail\SubscriptionReceipt;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Turns payments into subscription time. A paid period starts when the current paid or trial period ends (or now,
 * if that is already past), so paying early never loses days, and the paid plan applies at once.
 */
class SubscriptionBilling
{
    public function __construct(private PayMongo $payMongo) {}

    /**
     * Open a PayMongo checkout for the plan and return the URL to send the buyer to.
     *
     * @param  Closure(SubscriptionPayment): string  $successUrl  where PayMongo returns the buyer after paying
     */
    public function startCheckout(Tenant $tenant, Plan $plan, int $months, Closure $successUrl, string $cancelUrl, ?string $email): string
    {
        $payment = SubscriptionPayment::query()->create([
            'tenant_id' => $tenant->id,
            'plan' => $plan,
            'months' => $months,
            'amount' => $plan->priceInCents($months),
            'status' => SubscriptionPayment::STATUS_PENDING,
            'method' => SubscriptionPayment::METHOD_PAYMONGO,
        ]);

        $period = $months === 12 ? '1 year' : ($months === 1 ? '1 month' : "{$months} months");
        $session = $this->payMongo->createCheckoutSession([
            'amount' => $payment->amount,
            'name' => "Pulsar {$plan->label()} plan",
            'description' => "Pulsar {$plan->label()} plan, {$period}, for {$tenant->name}",
            'reference' => 'PULSAR-'.$payment->id,
            'email' => $email,
            'success_url' => $successUrl($payment),
            'cancel_url' => $cancelUrl,
            'metadata' => ['tenant_id' => $tenant->id, 'subscription_payment_id' => (string) $payment->id],
        ]);

        $payment->update(['checkout_session_id' => $session['id']]);

        return $session['checkout_url'];
    }

    /**
     * Ask PayMongo whether a pending checkout was paid (used when the buyer returns, in case the webhook is late).
     */
    public function syncCheckout(SubscriptionPayment $payment): SubscriptionPayment
    {
        if ($payment->isPaid() || $payment->checkout_session_id === null) {
            return $payment;
        }

        $paymentId = $this->payMongo->paidPaymentId($payment->checkout_session_id);

        return $paymentId === null ? $payment : $this->markPaid($payment, $paymentId);
    }

    /**
     * Mark a payment paid, extend its tenant and email the owner a receipt. Safe to call twice (webhook and return
     * page): the second call changes nothing and sends nothing.
     */
    public function markPaid(SubscriptionPayment $payment, ?string $reference = null): SubscriptionPayment
    {
        $newlyPaid = false;

        $payment = DB::connection($payment->getConnectionName())->transaction(function () use ($payment, $reference, &$newlyPaid): SubscriptionPayment {
            /** @var SubscriptionPayment $payment */
            $payment = SubscriptionPayment::query()->lockForUpdate()->findOrFail($payment->id);

            if ($payment->isPaid()) {
                return $payment;
            }

            /** @var Tenant $tenant */
            $tenant = Tenant::query()->lockForUpdate()->findOrFail($payment->tenant_id);
            $now = CarbonImmutable::now();
            $start = max(array_filter([$now, $tenant->paid_until, $tenant->trial_ends_at]));
            $end = $start->addMonthsNoOverflow($payment->months);

            $tenant->update(['plan' => $payment->plan, 'paid_until' => $end]);
            $payment->update([
                'status' => SubscriptionPayment::STATUS_PAID,
                'reference' => $reference ?? $payment->reference,
                'period_start' => $start,
                'period_end' => $end,
                'paid_at' => $now,
            ]);
            $newlyPaid = true;

            return $payment;
        });

        if ($newlyPaid) {
            $this->sendReceipt($payment);
        }

        return $payment;
    }

    /**
     * A failed email must never undo or block a payment, so problems are only reported.
     */
    private function sendReceipt(SubscriptionPayment $payment): void
    {
        /** @var Tenant $tenant */
        $tenant = Tenant::query()->findOrFail($payment->tenant_id);

        if ($tenant->owner_email === '') {
            return;
        }

        try {
            Mail::to($tenant->owner_email)->send(new SubscriptionReceipt($payment, $tenant));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * A payment received outside PayMongo (bank transfer, cash), recorded by a super admin.
     */
    public function recordManualPayment(Tenant $tenant, Plan $plan, int $months, string $amount, ?string $reference, ?string $notes, int $superAdminId): SubscriptionPayment
    {
        $payment = SubscriptionPayment::query()->create([
            'tenant_id' => $tenant->id,
            'plan' => $plan,
            'months' => $months,
            'amount' => Money::toCents($amount),
            'status' => SubscriptionPayment::STATUS_PENDING,
            'method' => SubscriptionPayment::METHOD_MANUAL,
            'reference' => $reference,
            'notes' => $notes,
            'recorded_by' => $superAdminId,
        ]);

        return $this->markPaid($payment);
    }
}
