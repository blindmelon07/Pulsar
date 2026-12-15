<?php

use App\Models\SuperAdmin;
use App\Services\TwoFactorAuthentication;
use App\Support\Totp;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

beforeEach(function () {
    $this->useCentralContext();
});

it('asks super admins with two-factor sign-in for a code, and the console can reset it', function () {
    $superAdmin = SuperAdmin::query()->create(['name' => 'Ops', 'email' => 'ops@pulsar.test', 'password' => 'secret-pass']);
    $twoFactor = app(TwoFactorAuthentication::class);
    $secret = $twoFactor->start($superAdmin);
    $twoFactor->confirm($superAdmin, Totp::code($secret, Totp::stepAt(now()->getTimestamp())));
    $this->travel(2)->minutes();

    $this->post('http://localhost/admin/login', ['email' => 'ops@pulsar.test', 'password' => 'secret-pass'])
        ->assertRedirect('http://localhost/admin/two-factor-challenge');
    $this->assertGuest('super_admin');

    $this->post('http://localhost/admin/two-factor-challenge', ['code' => Totp::code($secret, Totp::stepAt(now()->getTimestamp()))])
        ->assertRedirect('/admin/tenants');
    $this->assertAuthenticatedAs($superAdmin, 'super_admin');

    $this->get('http://localhost/admin/security')->assertInertia(fn ($page) => $page->component('admin/security')->where('enabled', true));

    Artisan::call('pulsar:super-admin', ['email' => 'ops@pulsar.test', '--reset-two-factor' => true]);
    expect($superAdmin->refresh()->hasTwoFactorEnabled())->toBeFalse();
});

it('lets a super admin change their password after giving the current one', function () {
    $superAdmin = SuperAdmin::query()->create(['name' => 'Ops', 'email' => 'ops@pulsar.test', 'password' => 'secret-pass']);
    $url = 'http://localhost/admin/password';

    $this->actingAs($superAdmin, 'super_admin')
        ->put($url, ['current_password' => 'wrong', 'password' => 'new-secret-pass', 'password_confirmation' => 'new-secret-pass'])
        ->assertSessionHasErrors('current_password');
    $this->put($url, ['current_password' => 'secret-pass', 'password' => 'new-secret-pass', 'password_confirmation' => 'typo'])
        ->assertSessionHasErrors('password');
    expect(Hash::check('secret-pass', $superAdmin->refresh()->password))->toBeTrue();

    $this->put($url, ['current_password' => 'secret-pass', 'password' => 'new-secret-pass', 'password_confirmation' => 'new-secret-pass'])
        ->assertSessionHasNoErrors();

    expect(Hash::check('new-secret-pass', $superAdmin->refresh()->password))->toBeTrue();
    $this->assertAuthenticatedAs($superAdmin, 'super_admin');
});
