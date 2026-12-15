<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;

it('emails a reset link on the business subdomain and lets the user set a new password', function () {
    Notification::fake();
    $user = User::factory()->create(['email' => 'cashier@acme.test']);

    $this->post(route('password.email'), ['email' => 'cashier@acme.test'])->assertSessionHasNoErrors();
    $this->post(route('password.email'), ['email' => 'nobody@acme.test'])->assertSessionHasNoErrors();

    $token = null;
    Notification::assertSentTo($user, ResetPassword::class, function (ResetPassword $notification) use ($user, &$token): bool {
        $token = $notification->token;

        return str_starts_with($notification->toMail($user)->actionUrl, 'http://acme.localhost/reset-password/');
    });
    Notification::assertCount(1);

    $this->post(route('password.store'), [
        'token' => 'wrong', 'email' => 'cashier@acme.test', 'password' => 'new-secret-123', 'password_confirmation' => 'new-secret-123',
    ])->assertSessionHasErrors('email');

    $this->post(route('password.store'), [
        'token' => $token, 'email' => 'cashier@acme.test', 'password' => 'new-secret-123', 'password_confirmation' => 'new-secret-123',
    ])->assertRedirect(route('login', ['email' => 'cashier@acme.test']));

    expect(Hash::check('new-secret-123', $user->refresh()->password))->toBeTrue();
});

it('sends no reset link to deactivated users', function () {
    Notification::fake();
    User::factory()->create(['email' => 'gone@acme.test', 'is_active' => false]);

    $this->post(route('password.email'), ['email' => 'gone@acme.test'])->assertSessionHasNoErrors();

    Notification::assertNothingSent();
});
