<?php

namespace App\Http\Middleware;

use App\Services\RestaurantSettings;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps the restaurant pages away from businesses that are not set up as a restaurant or bar.
 */
class EnsureRestaurantMode
{
    public function __construct(private RestaurantSettings $settings) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->settings->isRestaurant()) {
            return $next($request);
        }

        $message = 'This page is for restaurants and bars. An admin can switch the business type under Business type.';

        if ($request->expectsJson()) {
            abort(Response::HTTP_FORBIDDEN, $message);
        }

        Inertia::flash('toast', ['type' => 'error', 'message' => $message]);

        return redirect()->route('dashboard');
    }
}
