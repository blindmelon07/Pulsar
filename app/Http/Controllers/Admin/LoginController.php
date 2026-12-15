<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SuperAdmin;
use App\Services\TwoFactorAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Sign-in for platform super admins on the central domain (separate `super_admin` guard and users).
 */
class LoginController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('central/admin-login');
    }

    public function store(Request $request, TwoFactorAuthentication $twoFactor): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ]);

        $guard = Auth::guard('super_admin');

        if (! $guard->validate($credentials)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        /** @var SuperAdmin $superAdmin */
        $superAdmin = $guard->getLastAttempted();

        if ($superAdmin->hasTwoFactorEnabled()) {
            $twoFactor->rememberPendingLogin('super_admin', $superAdmin, $request->boolean('remember'));

            return redirect()->route('admin.two-factor.challenge');
        }

        $guard->login($superAdmin, $request->boolean('remember'));
        $request->session()->regenerate();

        return redirect()->intended(route('admin.tenants.index', absolute: false));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('super_admin')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
