<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Concerns\HandlesTwoFactorChallenge;
use App\Http\Controllers\Controller;
use App\Models\SuperAdmin;
use App\Models\User;

class TwoFactorChallengeController extends Controller
{
    use HandlesTwoFactorChallenge;

    protected function guardName(): string
    {
        return 'web';
    }

    protected function pageName(): string
    {
        return 'auth/two-factor-challenge';
    }

    protected function loginRoute(): string
    {
        return 'login';
    }

    protected function challengeUrl(): string
    {
        return route('two-factor.challenge.store', absolute: false);
    }

    protected function homeUrl(User|SuperAdmin $user): string
    {
        /** @var User $user */
        return LoginController::homeUrl($user);
    }
}
