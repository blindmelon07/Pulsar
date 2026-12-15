<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\ManagesTwoFactorSetup;
use App\Services\CompanySettings;

/**
 * Every signed-in user's own Security page (password and two-factor sign-in).
 */
class AccountSecurityController extends Controller
{
    use ManagesTwoFactorSetup;

    protected function guardName(): string
    {
        return 'web';
    }

    protected function pageName(): string
    {
        return 'account/security';
    }

    protected function issuer(): string
    {
        return 'Pulsar ('.app(CompanySettings::class)->name().')';
    }

    protected function urls(): array
    {
        return [
            'password' => route('account.password.update', absolute: false),
            'enable' => route('account.two-factor.store', absolute: false),
            'confirm' => route('account.two-factor.confirm', absolute: false),
            'disable' => route('account.two-factor.destroy', absolute: false),
            'recoveryCodes' => route('account.two-factor.recovery-codes', absolute: false),
        ];
    }
}
