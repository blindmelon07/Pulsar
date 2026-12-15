<?php

namespace App\Http\Controllers\Concerns;

use App\Models\SuperAdmin;
use App\Models\User;
use App\Services\TwoFactorAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The second sign-in step: after the password, ask for an authenticator or recovery code, then sign in.
 */
trait HandlesTwoFactorChallenge
{
    abstract protected function guardName(): string;

    abstract protected function pageName(): string;

    abstract protected function loginRoute(): string;

    abstract protected function challengeUrl(): string;

    /**
     * Where to go after signing in when there is no intended URL.
     */
    abstract protected function homeUrl(User|SuperAdmin $user): string;

    public function create(TwoFactorAuthentication $twoFactor): Response|RedirectResponse
    {
        if ($twoFactor->pendingLogin($this->guardName()) === null) {
            return redirect()->route($this->loginRoute());
        }

        return Inertia::render($this->pageName(), ['action' => $this->challengeUrl(), 'loginUrl' => route($this->loginRoute())]);
    }

    public function store(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $pending = $twoFactor->pendingLogin($this->guardName());

        if ($pending === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'That took too long. Please sign in again.']);

            return redirect()->route($this->loginRoute());
        }

        $validated = $request->validate(['code' => ['required', 'string', 'max:32']]);
        $throttleKey = "two-factor-challenge:{$this->guardName()}:{$pending['id']}";

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            throw ValidationException::withMessages(['code' => __('auth.throttle', ['seconds' => RateLimiter::availableIn($throttleKey), 'minutes' => 1])]);
        }

        /** @var User|SuperAdmin|null $user */
        $user = Auth::guard($this->guardName())->getProvider()->retrieveById($pending['id']);

        if ($user === null || ($user instanceof User && ! $user->is_active)) {
            $twoFactor->forgetPendingLogin($this->guardName());

            return redirect()->route($this->loginRoute());
        }

        if (! $twoFactor->verify($user, $validated['code'])) {
            RateLimiter::hit($throttleKey);

            throw ValidationException::withMessages(['code' => 'That code is not right.']);
        }

        RateLimiter::clear($throttleKey);
        $twoFactor->forgetPendingLogin($this->guardName());
        Auth::guard($this->guardName())->login($user, $pending['remember']);
        $request->session()->regenerate();

        return redirect()->intended($this->homeUrl($user));
    }
}
