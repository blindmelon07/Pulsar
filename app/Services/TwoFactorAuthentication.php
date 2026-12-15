<?php

namespace App\Services;

use App\Models\SuperAdmin;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * Turning authenticator-app sign-in on and off, and checking the codes typed at sign-in.
 * Works for business users and super admins alike.
 */
class TwoFactorAuthentication
{
    public const RECOVERY_CODE_COUNT = 8;

    public const PENDING_MINUTES = 10;

    /**
     * Start setup: store a fresh, unconfirmed secret. Sign-in does not ask for codes until it is confirmed.
     */
    public function start(User|SuperAdmin $user): string
    {
        $secret = Totp::generateSecret();
        $user->forceFill(['two_factor_secret' => $secret, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();

        return $secret;
    }

    /**
     * Finish setup with a code from the app; returns the recovery codes (shown once) or null when the code is wrong.
     *
     * @return list<string>|null
     */
    public function confirm(User|SuperAdmin $user, string $code): ?array
    {
        if ($user->two_factor_secret === null || $user->two_factor_confirmed_at !== null || ! $this->checkTotp($user, $code)) {
            return null;
        }

        $codes = $this->newRecoveryCodes();
        $user->forceFill([
            'two_factor_recovery_codes' => $this->hashAll($codes),
            'two_factor_confirmed_at' => now(),
        ])->save();

        return $codes;
    }

    public function disable(User|SuperAdmin $user): void
    {
        $user->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
    }

    /**
     * Replace the recovery codes; the old ones stop working.
     *
     * @return list<string>
     */
    public function regenerateRecoveryCodes(User|SuperAdmin $user): array
    {
        $codes = $this->newRecoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $this->hashAll($codes)])->save();

        return $codes;
    }

    /**
     * Check a sign-in code: an app code (each usable once), or a recovery code (removed once used).
     */
    public function verify(User|SuperAdmin $user, string $code): bool
    {
        if (! $user->hasTwoFactorEnabled()) {
            return false;
        }

        $code = trim($code);

        if (preg_match('/^\d[\d\s]*$/', $code) === 1) {
            return $this->checkTotp($user, $code);
        }

        return $this->useRecoveryCode($user, $code);
    }

    /**
     * The link authenticator apps read.
     */
    public function provisioningUri(User|SuperAdmin $user, string $issuer): ?string
    {
        return $user->two_factor_secret === null ? null : Totp::provisioningUri($user->two_factor_secret, $user->email, $issuer);
    }

    /**
     * Remember who passed the password step, until they enter a code (for at most PENDING_MINUTES).
     */
    public function rememberPendingLogin(string $guard, User|SuperAdmin $user, bool $remember): void
    {
        session()->put("login.two_factor.{$guard}", [
            'id' => $user->getKey(),
            'remember' => $remember,
            'expires_at' => now()->addMinutes(self::PENDING_MINUTES)->getTimestamp(),
        ]);
    }

    /**
     * @return array{id: int, remember: bool}|null
     */
    public function pendingLogin(string $guard): ?array
    {
        /** @var array{id: int, remember: bool, expires_at: int}|null $pending */
        $pending = session()->get("login.two_factor.{$guard}");

        if ($pending === null || $pending['expires_at'] < now()->getTimestamp()) {
            return null;
        }

        return ['id' => (int) $pending['id'], 'remember' => (bool) $pending['remember']];
    }

    public function forgetPendingLogin(string $guard): void
    {
        session()->forget("login.two_factor.{$guard}");
    }

    private function checkTotp(User|SuperAdmin $user, string $code): bool
    {
        $step = Totp::matchingStep((string) $user->two_factor_secret, $code, now()->getTimestamp());

        if ($step === null) {
            return false;
        }

        // A code seen once (e.g. read over someone's shoulder) cannot be replayed within its validity window.
        return Cache::add('two-factor-used:'.class_basename($user).":{$user->getKey()}:{$step}", true, Totp::PERIOD * 4);
    }

    private function useRecoveryCode(User|SuperAdmin $user, string $code): bool
    {
        $normalized = strtolower(str_replace(' ', '', $code));
        $hashes = $user->two_factor_recovery_codes ?? [];

        foreach ($hashes as $index => $hash) {
            if (Hash::check($normalized, $hash)) {
                unset($hashes[$index]);
                $user->forceFill(['two_factor_recovery_codes' => array_values($hashes)])->save();

                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    private function newRecoveryCodes(): array
    {
        return array_map(
            fn (): string => strtolower(Str::random(5).'-'.Str::random(5)),
            range(1, self::RECOVERY_CODE_COUNT),
        );
    }

    /**
     * @param  list<string>  $codes
     * @return list<string>
     */
    private function hashAll(array $codes): array
    {
        return array_map(fn (string $code): string => Hash::make($code), $codes);
    }
}
