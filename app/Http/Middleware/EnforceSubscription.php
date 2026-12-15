<?php

namespace App\Http\Middleware;

use App\Enums\Module;
use App\Enums\SubscriptionStatus;
use App\Models\Tenant;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Applies the business's subscription to every tenant request: a suspended business sees only a notice, pages of
 * modules outside the plan are refused, and once the grace period is over nothing can be changed (sign-in,
 * sign-out, password reset and billing still work, so the business can pay).
 */
class EnforceSubscription
{
    /**
     * Routes that keep working while read-only.
     *
     * @var list<string>
     */
    private const ALWAYS_ALLOWED = ['login', 'login.store', 'logout', 'password.*', 'two-factor.*', 'account.*', 'billing.*'];

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Tenant $tenant */
        $tenant = tenant();
        $status = $tenant->subscriptionStatus();

        if ($status === SubscriptionStatus::Suspended && ! $request->routeIs('logout')) {
            return Inertia::render('auth/suspended', [
                'business' => $tenant->name,
                'reason' => $tenant->suspension_reason,
            ])->toResponse($request)->setStatusCode(Response::HTTP_FORBIDDEN);
        }

        $module = Module::forRoute($request->route()?->getName());

        if ($module !== null && ! $tenant->hasModule($module)) {
            return $this->refuse($request, "{$module->label()} is not included in your {$tenant->currentPlan()->label()} plan. Upgrade from Billing to use it.", toDashboard: true);
        }

        if (! $status->allowsChanges() && ! $request->isMethodSafe() && ! $request->routeIs(...self::ALWAYS_ALLOWED)) {
            return $this->refuse($request, 'Your subscription has ended, so the system is read-only. Renew from Billing to continue.');
        }

        return $next($request);
    }

    private function refuse(Request $request, string $message, bool $toDashboard = false): Response
    {
        if ($request->expectsJson()) {
            abort(Response::HTTP_FORBIDDEN, $message);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return $toDashboard ? redirect()->route('dashboard') : redirect()->back();
    }
}
