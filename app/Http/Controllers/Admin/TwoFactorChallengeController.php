<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\HandlesTwoFactorChallenge;
use App\Http\Controllers\Controller;
use App\Models\SuperAdmin;
use App\Models\User;

class TwoFactorChallengeController extends Controller
{
    use HandlesTwoFactorChallenge;

    protected function guardName(): string
    {
        return 'super_admin';
    }

    protected function pageName(): string
    {
        return 'central/two-factor-challenge';
    }

    protected function loginRoute(): string
    {
        return 'admin.login';
    }

    protected function challengeUrl(): string
    {
        return route('admin.two-factor.challenge.store', absolute: false);
    }

    protected function homeUrl(User|SuperAdmin $user): string
    {
        return route('admin.tenants.index', absolute: false);
    }
}
