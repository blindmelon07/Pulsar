<?php

namespace App\Models\Concerns;

use Illuminate\Support\Carbon;

/**
 * Authenticator-app sign-in for a user model with two_factor_secret, two_factor_recovery_codes and
 * two_factor_confirmed_at columns. Both secrets are stored encrypted and never serialized.
 *
 * @property string|null $two_factor_secret
 * @property list<string>|null $two_factor_recovery_codes hashed
 * @property Carbon|null $two_factor_confirmed_at
 */
trait TwoFactorAuthenticatable
{
    public function initializeTwoFactorAuthenticatable(): void
    {
        $this->mergeCasts([
            'two_factor_secret' => 'encrypted',
            'two_factor_recovery_codes' => 'encrypted:array',
            'two_factor_confirmed_at' => 'datetime',
        ]);
        $this->makeHidden(['two_factor_secret', 'two_factor_recovery_codes']);
    }

    public function hasTwoFactorEnabled(): bool
    {
        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }
}
