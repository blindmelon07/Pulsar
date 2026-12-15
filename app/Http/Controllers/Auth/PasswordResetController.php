<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Forgot password" for business users, on the business's own subdomain. Reset tokens live in that business's
 * database, and the emailed link points back to the same subdomain.
 */
class PasswordResetController extends Controller
{
    public function create(): Response
    {
        return Inertia::render('auth/forgot-password');
    }

    /**
     * Always answers the same way, so the form does not reveal which emails have accounts.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'string', 'email']]);

        Password::broker()->sendResetLink(['email' => $request->string('email')->value(), 'is_active' => true]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'If that email belongs to an active account, a reset link is on its way.']);

        return back();
    }

    public function edit(Request $request, string $token): Response
    {
        return Inertia::render('auth/reset-password', [
            'token' => $token,
            'email' => $request->string('email')->limit(255, '')->value(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::broker()->reset(
            ['email' => $validated['email'], 'password' => $validated['password'], 'password_confirmation' => $validated['password'], 'token' => $validated['token'], 'is_active' => true],
            function (User $user, string $password): void {
                $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();

                event(new PasswordReset($user));
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => __($status)]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Your password has been changed. You can sign in now.']);

        return redirect()->route('login', ['email' => $validated['email']]);
    }
}
