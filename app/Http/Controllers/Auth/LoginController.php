<?php

namespace App\Http\Controllers\Auth;

use App\Enums\Role;
use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\TwoFactorAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class LoginController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('auth/login', [
            'email' => $request->string('email')->limit(255, '')->value(),
        ]);
    }

    public function store(LoginRequest $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $user = $request->validateCredentials();

        if ($user->hasTwoFactorEnabled()) {
            $twoFactor->rememberPendingLogin('web', $user, $request->boolean('remember'));

            return redirect()->route('two-factor.challenge');
        }

        Auth::guard('web')->login($user, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(self::homeUrl($user));
    }

    /**
     * Field agents land on the field app; everyone else on the dashboard.
     */
    public static function homeUrl(User $user): string
    {
        $isFieldOnly = $user->getRoleNames()->all() === [Role::Agent->value] && $user->agent()->exists();

        return route($isFieldOnly ? 'field.home' : 'dashboard', absolute: false);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
