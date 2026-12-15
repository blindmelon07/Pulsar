<?php

namespace App\Http\Controllers\Concerns;

use App\Models\SuperAdmin;
use App\Models\User;
use App\Services\TwoFactorAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The signed-in user's own "Security" page: change the password, turn authenticator-app sign-in on (scan, then
 * confirm with a code), off, and get new recovery codes. Changes other than confirming ask for the current password.
 */
trait ManagesTwoFactorSetup
{
    abstract protected function guardName(): string;

    abstract protected function pageName(): string;

    /**
     * Name shown in the authenticator app.
     */
    abstract protected function issuer(): string;

    /**
     * @return array{password: string, enable: string, confirm: string, disable: string, recoveryCodes: string}
     */
    abstract protected function urls(): array;

    public function show(Request $request, TwoFactorAuthentication $twoFactor): Response
    {
        $user = $this->securityUser($request);
        $isPending = $user->two_factor_secret !== null && $user->two_factor_confirmed_at === null;

        return Inertia::render($this->pageName(), [
            'enabled' => $user->hasTwoFactorEnabled(),
            'enabledAt' => $user->two_factor_confirmed_at?->toIso8601String(),
            'setup' => $isPending ? [
                'secret' => trim(chunk_split((string) $user->two_factor_secret, 4, ' ')),
                'uri' => $twoFactor->provisioningUri($user, $this->issuer()),
            ] : null,
            'recoveryCodesLeft' => count($user->two_factor_recovery_codes ?? []),
            'urls' => $this->urls(),
        ]);
    }

    /**
     * Changes the password after checking the current one. A new remember token signs out "remember me" sessions
     * on other devices.
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'current_password' => ['required', 'string', 'current_password:'.$this->guardName()],
            'password' => ['required', 'string', 'confirmed', 'different:current_password', PasswordRule::defaults()],
        ]);

        $this->securityUser($request)->forceFill([
            'password' => $validated['password'],
            'remember_token' => Str::random(60),
        ])->save();

        $request->session()->regenerate();

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your password has been changed.']);

        return back();
    }

    public function enable(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $this->confirmPassword($request);
        $twoFactor->start($this->securityUser($request));

        return back();
    }

    public function confirm(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $validated = $request->validate(['code' => ['required', 'string', 'max:16']]);
        $codes = $twoFactor->confirm($this->securityUser($request), $validated['code']);

        if ($codes === null) {
            throw ValidationException::withMessages(['code' => 'That code is not right. Check the time on your phone and try the newest code.']);
        }

        Inertia::flash('recoveryCodes', $codes);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Two-factor sign-in is on.']);

        return back();
    }

    public function disable(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $this->confirmPassword($request);
        $twoFactor->disable($this->securityUser($request));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Two-factor sign-in is off.']);

        return back();
    }

    public function regenerateRecoveryCodes(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $this->confirmPassword($request);
        $user = $this->securityUser($request);

        if (! $user->hasTwoFactorEnabled()) {
            return back();
        }

        Inertia::flash('recoveryCodes', $twoFactor->regenerateRecoveryCodes($user));

        return back();
    }

    private function confirmPassword(Request $request): void
    {
        $request->validate(['password' => ['required', 'string', 'current_password:'.$this->guardName()]]);
    }

    private function securityUser(Request $request): User|SuperAdmin
    {
        /** @var User|SuperAdmin */
        return $request->user($this->guardName());
    }
}
