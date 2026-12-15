<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Concerns\ManagesTwoFactorSetup;
use App\Http\Controllers\Controller;

/**
 * A super admin's own Security page (password and two-factor sign-in).
 */
class SecurityController extends Controller
{
    use ManagesTwoFactorSetup;

    protected function guardName(): string
    {
        return 'super_admin';
    }

    protected function pageName(): string
    {
        return 'admin/security';
    }

    protected function issuer(): string
    {
        return 'Pulsar Admin';
    }

    protected function urls(): array
    {
        return [
            'password' => route('admin.password.update', absolute: false),
            'enable' => route('admin.two-factor.store', absolute: false),
            'confirm' => route('admin.two-factor.confirm', absolute: false),
            'disable' => route('admin.two-factor.destroy', absolute: false),
            'recoveryCodes' => route('admin.two-factor.recovery-codes', absolute: false),
        ];
    }
}
