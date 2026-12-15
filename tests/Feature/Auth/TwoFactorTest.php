<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\TwoFactorAuthentication;
use App\Support\Totp;
use Illuminate\Support\Facades\Hash;

/**
 * Turn on two-factor sign-in for the user and return their secret.
 */
function enableTwoFactor(User $user): string
{
    $twoFactor = app(TwoFactorAuthentication::class);
    $secret = $twoFactor->start($user);
    $twoFactor->confirm($user, Totp::code($secret, Totp::stepAt(now()->getTimestamp())));

    return $secret;
}

function currentCode(string $secret, int $stepOffset = 0): string
{
    return Totp::code($secret, Totp::stepAt(now()->getTimestamp()) + $stepOffset);
}

it('generates RFC 6238 codes', function () {
    $secret = Totp::base32Encode('12345678901234567890');

    expect(Totp::code($secret, Totp::stepAt(59)))->toBe('287082')
        ->and(Totp::code($secret, Totp::stepAt(1111111109)))->toBe('081804')
        ->and(Totp::code($secret, Totp::stepAt(2000000000)))->toBe('279037');
});

it('sets up two-factor sign-in from the security page with a password, a code and recovery codes', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->post(route('account.two-factor.store'), ['password' => 'wrong'])->assertSessionHasErrors('password');
    $this->actingAs($user)->post(route('account.two-factor.store'), ['password' => 'password'])->assertSessionHasNoErrors();

    $user->refresh();
    $this->actingAs($user)->get(route('account.security'))->assertInertia(fn ($page) => $page
        ->component('account/security')
        ->where('enabled', false)
        ->where('setup.uri', fn (string $uri) => str_starts_with($uri, 'otpauth://totp/') && str_contains($uri, 'secret='.$user->two_factor_secret)));

    $this->actingAs($user)->post(route('account.two-factor.confirm'), ['code' => '000000'])->assertSessionHasErrors('code');
    $this->actingAs($user)->post(route('account.two-factor.confirm'), ['code' => currentCode($user->two_factor_secret)])
        ->assertSessionHas('inertia.flash_data.recoveryCodes', fn (array $codes) => count($codes) === 8);

    expect($user->refresh()->hasTwoFactorEnabled())->toBeTrue()
        ->and($user->getRawOriginal('two_factor_secret'))->not->toBe($user->two_factor_secret)
        ->and($user->toArray())->not->toHaveKey('two_factor_secret')
        ->and(AuditLog::query()->where('auditable_id', $user->id)->get()->pluck('new_values')->flatten()->implode(' '))->not->toContain($user->two_factor_secret);
});

it('asks for a code after the password, and signs in only with a valid one', function () {
    $user = User::factory()->create();
    $secret = enableTwoFactor($user);
    $this->travel(2)->minutes();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertRedirect(route('two-factor.challenge'));
    $this->assertGuest();
    $this->get(route('two-factor.challenge'))->assertInertia(fn ($page) => $page->component('auth/two-factor-challenge'));

    $this->post(route('two-factor.challenge.store'), ['code' => '123456'])->assertSessionHasErrors('code');
    $this->assertGuest();

    $this->post(route('two-factor.challenge.store'), ['code' => currentCode($secret, -1)])->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});

it('does not accept the same code twice', function () {
    $user = User::factory()->create();
    $secret = enableTwoFactor($user);
    $this->travel(2)->minutes();
    $code = currentCode($secret);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('two-factor.challenge.store'), ['code' => $code]);
    $this->assertAuthenticatedAs($user);

    auth()->logout();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('two-factor.challenge.store'), ['code' => $code])->assertSessionHasErrors('code');
    $this->assertGuest();
});

it('signs in once with each recovery code', function () {
    $user = User::factory()->create();
    $twoFactor = app(TwoFactorAuthentication::class);
    $secret = $twoFactor->start($user);
    $codes = $twoFactor->confirm($user, currentCode($secret));

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('two-factor.challenge.store'), ['code' => strtoupper($codes[0])])->assertRedirect(route('dashboard'));

    auth()->logout();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);
    $this->post(route('two-factor.challenge.store'), ['code' => $codes[0]])->assertSessionHasErrors('code');
    expect($user->refresh()->two_factor_recovery_codes)->toHaveCount(7);
});

it('locks the code step after five wrong codes, and expires it', function () {
    $user = User::factory()->create();
    $secret = enableTwoFactor($user);
    $this->travel(2)->minutes();
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    foreach (range(1, 5) as $attempt) {
        $this->post(route('two-factor.challenge.store'), ['code' => '000000']);
    }

    $this->post(route('two-factor.challenge.store'), ['code' => currentCode($secret)])->assertSessionHasErrors('code');
    expect(session('errors')->first('code'))->toStartWith('Too many login attempts');
    $this->assertGuest();

    $this->travel(11)->minutes();
    $this->post(route('two-factor.challenge.store'), ['code' => currentCode($secret)])->assertRedirect(route('login'));
    $this->assertGuest();
});

it('lets the user turn it off with their password, and an admin reset it for them', function () {
    $user = User::factory()->create();
    enableTwoFactor($user);

    $this->actingAs($user)->delete(route('account.two-factor.destroy'), ['password' => 'password'])->assertSessionHasNoErrors();
    expect($user->refresh()->hasTwoFactorEnabled())->toBeFalse();

    enableTwoFactor($user);
    $this->actingAs(userWithRole(Role::Cashier))->delete(route('users.two-factor.destroy', $user))->assertForbidden();
    $this->actingAs(userWithRole(Role::Admin))->delete(route('users.two-factor.destroy', $user))->assertSessionHasNoErrors();

    expect($user->refresh()->hasTwoFactorEnabled())->toBeFalse()
        ->and(AuditLog::query()->where('event', 'two_factor_reset')->exists())->toBeTrue();
});

it('lets a business user change their own password from the security page', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->put(route('account.password.update'), ['current_password' => 'wrong', 'password' => 'new-secret-pass', 'password_confirmation' => 'new-secret-pass'])
        ->assertSessionHasErrors('current_password');

    $this->actingAs($user)
        ->put(route('account.password.update'), ['current_password' => 'password', 'password' => 'new-secret-pass', 'password_confirmation' => 'new-secret-pass'])
        ->assertSessionHasNoErrors();

    expect(Hash::check('new-secret-pass', $user->refresh()->password))->toBeTrue();
});
