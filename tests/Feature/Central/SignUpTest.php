<?php

use App\Enums\Role;
use App\Mail\ConfirmSignUp;
use App\Mail\WelcomeToPulsar;
use App\Models\CashRegister;
use App\Models\PendingSignUp;
use App\Models\Tenant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\CompanySettings;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->useCentralContext();
});

afterEach(function () {
    tenancy()->end();
    Tenant::query()->whereKeyNot('acme')->get()->each->delete();
});

/**
 * @return array<string, string>
 */
function signUpDetails(array $overrides = []): array
{
    return [
        'company_name' => 'Northwind Trading',
        'subdomain' => 'northwind',
        'name' => 'Nina Santos',
        'email' => 'nina@northwind.test',
        'password' => 'secret-pass-123',
        'password_confirmation' => 'secret-pass-123',
        ...$overrides,
    ];
}

/**
 * The confirmation link from the last ConfirmSignUp email sent to the address.
 */
function confirmationLinkFor(string $email): string
{
    $link = null;
    Mail::assertSent(ConfirmSignUp::class, function (ConfirmSignUp $mail) use ($email, &$link): bool {
        $link = $mail->confirmUrl;

        return $mail->hasTo($email);
    });

    return (string) $link;
}

it('creates the business only after the emailed link is opened, with an admin, starter data and its name', function () {
    Mail::fake();
    config(['app.url' => 'https://pulsar.example']);

    $this->post('http://localhost/sign-up', signUpDetails(['subdomain' => ' Northwind ', 'email' => 'Nina@Northwind.test']))
        ->assertSessionHasNoErrors()
        ->assertRedirect('http://localhost/sign-up/sent');
    $this->get('http://localhost/sign-up/sent')->assertInertia(fn ($page) => $page
        ->component('central/sign-up-status')->where('status', 'sent')->where('email', 'nina@northwind.test'));

    expect(Tenant::query()->whereKey('northwind')->exists())->toBeFalse()
        ->and(PendingSignUp::query()->sole()->password)->not->toBe('secret-pass-123');

    $link = confirmationLinkFor('nina@northwind.test');
    expect($link)->toStartWith('http://localhost/sign-up/confirm/');

    $this->get($link)->assertRedirect('http://northwind.localhost/login?email=nina%40northwind.test');
    $this->get($link)->assertStatus(410);
    expect(PendingSignUp::query()->count())->toBe(0);

    $tenant = Tenant::query()->findOrFail('northwind');
    expect($tenant->name)->toBe('Northwind Trading')
        ->and($tenant->subscriptionStatus()->value)->toBe('trialing')
        ->and((int) round(now()->diffInDays($tenant->trial_ends_at)))->toBe(14)
        ->and($tenant->domains()->pluck('domain')->all())->toBe(['northwind'])
        ->and(file_exists(database_path($tenant->database()->getName())))->toBeTrue();

    $tenant->run(function () {
        $owner = User::query()->where('email', 'nina@northwind.test')->firstOrFail();

        expect($owner->hasRole(Role::Admin->value))->toBeTrue()
            ->and(Hash::check('secret-pass-123', $owner->password))->toBeTrue()
            ->and(User::query()->count())->toBe(1)
            ->and(Warehouse::query()->where('code', 'WH-MAIN')->exists())->toBeTrue()
            ->and(CashRegister::query()->where('code', 'REG-01')->exists())->toBeTrue()
            ->and(app(CompanySettings::class)->name())->toBe('Northwind Trading');
    });

    expect(User::query()->where('email', 'nina@northwind.test')->exists())->toBeFalse();

    Mail::assertSent(WelcomeToPulsar::class, fn (WelcomeToPulsar $mail) => $mail->hasTo('nina@northwind.test')
        && str_contains($mail->render(), 'https://northwind.localhost/login'));
});

it('rejects subdomains that are reserved, taken or malformed', function (string $subdomain) {
    $this->post('http://localhost/sign-up', signUpDetails(['subdomain' => $subdomain]))
        ->assertSessionHasErrors(['subdomain']);

    expect(Tenant::query()->count())->toBe(1);
})->with(['reserved' => 'admin', 'taken' => 'acme', 'underscore' => 'north_wind', 'leading dash' => '-north', 'too short' => 'ab']);

it('holds a requested address for its own email only, ignores bots, and expires links', function () {
    Mail::fake();

    $this->post('http://localhost/sign-up', signUpDetails())->assertSessionHasNoErrors();
    $firstLink = confirmationLinkFor('nina@northwind.test');

    $this->post('http://localhost/sign-up', signUpDetails(['email' => 'someone@else.test']))->assertSessionHasErrors(['subdomain']);
    $this->post('http://localhost/sign-up', signUpDetails(['subdomain' => 'botshop', 'email' => 'bot@spam.test', 'website' => 'http://spam.test']))
        ->assertSessionHasErrors(['website']);

    Mail::fake();
    $this->post('http://localhost/sign-up', signUpDetails(['company_name' => 'Northwind Retail']))->assertSessionHasNoErrors();
    $secondLink = confirmationLinkFor('nina@northwind.test');
    expect(PendingSignUp::query()->sole()->company_name)->toBe('Northwind Retail');
    $this->get($firstLink)->assertStatus(410);

    $this->travel(25)->hours();
    $this->get($secondLink)->assertStatus(410)->assertInertia(fn ($page) => $page->where('status', 'invalid'));
    expect(Tenant::query()->count())->toBe(1);
});

it('finds an existing workspace and keeps the app off the central domain', function () {
    $this->post('http://localhost/find-workspace', ['workspace' => 'ACME'])->assertRedirect('http://acme.localhost/login');
    $this->post('http://localhost/find-workspace', ['workspace' => 'nobody'])->assertSessionHasErrors(['workspace']);

    $this->get('http://localhost/dashboard')->assertNotFound();
    $this->get('http://localhost/login')->assertRedirect('/');
    $this->get('http://nobody.localhost/dashboard')->assertRedirect('http://localhost/');
});
