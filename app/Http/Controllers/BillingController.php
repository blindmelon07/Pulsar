<?php

namespace App\Http\Controllers;

use App\Enums\Module;
use App\Enums\Plan;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Services\PayMongo;
use App\Services\PlanLimits;
use App\Services\SubscriptionBilling;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

/**
 * The business's own billing page: current plan and status, paying for a plan through PayMongo, and history.
 */
class BillingController extends Controller
{
    public function index(PayMongo $payMongo, PlanLimits $limits): Response
    {
        $tenant = $this->tenant();

        return Inertia::render('billing/index', [
            'subscription' => $tenant->subscriptionSummary(),
            'paidPlan' => $tenant->plan?->value,
            'plans' => Plan::options(),
            'limits' => $limits->summary(),
            'moduleLabels' => collect(Module::cases())->mapWithKeys(fn (Module $module): array => [$module->value => $module->label()]),
            'onlinePayments' => $payMongo->isConfigured(),
            'graceDays' => (int) config('pulsar.billing.grace_days'),
            'payments' => $tenant->subscriptionPayments()
                ->where('status', SubscriptionPayment::STATUS_PAID)
                ->latest('paid_at')
                ->limit(24)
                ->get()
                ->map(fn (SubscriptionPayment $payment): array => [
                    'id' => $payment->id,
                    'plan' => $payment->plan->label(),
                    'months' => $payment->months,
                    'amount' => Money::fromCents($payment->amount),
                    'method' => $payment->method,
                    'reference' => $payment->reference,
                    'period_start' => $payment->period_start?->toDateString(),
                    'period_end' => $payment->period_end?->toDateString(),
                    'paid_at' => $payment->paid_at?->toDateTimeString(),
                ]),
        ]);
    }

    public function checkout(Request $request, SubscriptionBilling $billing, PayMongo $payMongo, PlanLimits $limits): HttpResponse
    {
        $validated = $request->validate([
            'plan' => ['required', Rule::enum(Plan::class)],
            'months' => ['required', 'integer', Rule::in([1, 12])],
        ]);

        $problems = $limits->problemsFor(Plan::from($validated['plan']));
        if ($problems !== []) {
            throw ValidationException::withMessages(['plan' => implode(' ', $problems)]);
        }

        if (! $payMongo->isConfigured()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Online payment is not set up yet. Please contact support to pay.']);

            return back();
        }

        try {
            $checkoutUrl = $billing->startCheckout(
                $this->tenant(),
                Plan::from($validated['plan']),
                (int) $validated['months'],
                fn (SubscriptionPayment $payment): string => route('billing.return', $payment->id),
                route('billing.index'),
                $request->user()?->getAttribute('email'),
            );
        } catch (Throwable $exception) {
            report($exception);
            Inertia::flash('toast', ['type' => 'error', 'message' => 'We could not reach PayMongo. Please try again in a moment.']);

            return back();
        }

        return Inertia::location($checkoutUrl);
    }

    /**
     * PayMongo sends the buyer here after paying; confirm with PayMongo rather than trusting the redirect.
     */
    public function return(int $payment, SubscriptionBilling $billing): RedirectResponse
    {
        /** @var SubscriptionPayment $subscriptionPayment */
        $subscriptionPayment = $this->tenant()->subscriptionPayments()->findOrFail($payment);

        try {
            $subscriptionPayment = $billing->syncCheckout($subscriptionPayment);
        } catch (Throwable $exception) {
            report($exception);
        }

        $this->tenant()->refresh();

        Inertia::flash('toast', $subscriptionPayment->isPaid()
            ? ['type' => 'success', 'message' => "Thank you! Your {$subscriptionPayment->plan->label()} plan is active until {$subscriptionPayment->period_end?->toFormattedDateString()}."]
            : ['type' => 'error', 'message' => 'We have not received the payment confirmation yet. This page will update once PayMongo confirms it.']);

        return redirect()->route('billing.index');
    }

    private function tenant(): Tenant
    {
        /** @var Tenant */
        return tenant();
    }
}
