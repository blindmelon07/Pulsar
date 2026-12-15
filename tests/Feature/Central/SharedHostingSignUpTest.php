<?php

use App\Enums\Role;
use App\Mail\ConfirmSignUp;
use App\Mail\NewSignUpRequest;
use App\Mail\WelcomeToPulsar;
use App\Models\PendingSignUp;
use App\Models\SuperAdmin;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->useCentralContext();
    config(['pulsar.tenant_databases' => 'manual']);
    $this->superAdmin = SuperAdmin::query()->create(['name' => 'Ops', 'email' => 'ops@pulsar.test', 'password' => 'secret-pass']);
    $this->databaseFiles = [];
});

afterEach(function () {
    tenancy()->end();
    Tenant::query()->whereKeyNot('acme')->get()->each->delete();

    foreach ($this->databaseFiles as $file) {
        @unlink(database_path($file));
    }
});

/**
 * An SQLite file standing in for a database made in the hosting control panel.
 */
function panelDatabase(object $test, string $file, bool $withTable = false): string
{
    $test->databaseFiles[] = $file;
    touch(database_path($file));

    if ($withTable) {
        (new PDO('sqlite:'.database_path($file)))->exec('create table leftovers (id integer)');
    }

    return $file;
}

/**
 * Sign up and open the emailed link; returns the confirmation link.
 */
function signUpAndConfirm(object $test): string
{
    $test->post('http://localhost/sign-up', [
        'company_name' => 'Northwind Trading',
        'subdomain' => 'northwind',
        'name' => 'Nina Santos',
        'email' => 'nina@northwind.test',
        'password' => 'secret-pass-123',
        'password_confirmation' => 'secret-pass-123',
    ])->assertSessionHasNoErrors();

    $link = null;
    Mail::assertSent(ConfirmSignUp::class, function (ConfirmSignUp $mail) use (&$link): bool {
        $link = $mail->confirmUrl;

        return str_contains($mail->render(), 'usually within one business day');
    });

    $test->get($link)->assertOk()->assertInertia(fn ($page) => $page
        ->component('central/sign-up-status')->where('status', 'awaiting')->where('email', 'nina@northwind.test'));

    return (string) $link;
}

it('waits for a super admin after the email is confirmed and keeps the address until then', function () {
    Mail::fake();

    $link = signUpAndConfirm($this);

    expect(Tenant::query()->whereKey('northwind')->exists())->toBeFalse()
        ->and(PendingSignUp::query()->sole()->confirmed_at)->not->toBeNull();
    Mail::assertSent(NewSignUpRequest::class, fn (NewSignUpRequest $mail) => $mail->hasTo('ops@pulsar.test')
        && $mail->reviewUrl === 'http://localhost/admin/sign-up-requests');

    $this->travel(3)->days();
    $this->get($link)->assertOk()->assertInertia(fn ($page) => $page->where('status', 'awaiting'));
    Mail::assertSentCount(2);

    $this->artisan('model:prune', ['--model' => [PendingSignUp::class]]);
    expect(PendingSignUp::query()->count())->toBe(1);

    $this->post('http://localhost/sign-up', [
        'company_name' => 'Copycat', 'subdomain' => 'northwind', 'name' => 'Copy', 'email' => 'copy@cat.test',
        'password' => 'secret-pass-123', 'password_confirmation' => 'secret-pass-123',
    ])->assertSessionHasErrors(['subdomain']);

    $this->actingAs($this->superAdmin, 'super_admin')
        ->get('http://localhost/admin/sign-up-requests')
        ->assertInertia(fn ($page) => $page
            ->component('admin/sign-up-requests/index')
            ->where('manualMode', true)
            ->has('requests', 1)
            ->where('requests.0.subdomain', 'northwind'));
});

it('creates the business in the database made for it, keeping the password encrypted and the database on delete', function () {
    Mail::fake();
    signUpAndConfirm($this);
    $pendingSignUp = PendingSignUp::query()->sole();
    $approveUrl = "http://localhost/admin/sign-up-requests/{$pendingSignUp->id}/approve";
    $credentials = ['db_username' => 'u484_northwind', 'db_password' => 'panel-secret-1'];

    $this->actingAs($this->superAdmin, 'super_admin');

    $this->post($approveUrl, ['db_name' => 'missing.sqlite', ...$credentials])->assertSessionHasErrors(['db_name']);
    $this->post($approveUrl, ['db_name' => panelDatabase($this, 'used.sqlite', withTable: true), ...$credentials])
        ->assertSessionHasErrors(['db_name' => 'That database already has tables. Use a new, empty database for each business.']);
    expect(Tenant::query()->whereKey('northwind')->exists())->toBeFalse();

    $this->post($approveUrl, ['db_name' => panelDatabase($this, 'northwind.sqlite'), ...$credentials])
        ->assertSessionHasNoErrors()
        ->assertRedirect('http://localhost/admin/tenants/northwind');

    $tenant = Tenant::query()->findOrFail('northwind');
    $storedData = json_decode((string) DB::table('tenants')->where('id', 'northwind')->value('data'), true);

    expect(PendingSignUp::query()->count())->toBe(0)
        ->and($tenant->usesExistingDatabase())->toBeTrue()
        ->and($tenant->database()->getName())->toBe('northwind.sqlite')
        ->and($tenant->database()->getPassword())->toBe('panel-secret-1')
        ->and($tenant->database()->connection()['username'])->toBe('u484_northwind')
        ->and($storedData['tenancy_db_password'])->not->toContain('panel-secret-1');

    $tenant->run(function () {
        $owner = User::query()->sole();

        expect($owner->email)->toBe('nina@northwind.test')
            ->and($owner->hasRole(Role::Admin->value))->toBeTrue()
            ->and(Hash::check('secret-pass-123', $owner->password))->toBeTrue();
    });
    Mail::assertSent(WelcomeToPulsar::class, fn (WelcomeToPulsar $mail) => $mail->hasTo('nina@northwind.test'));

    $tenant->delete();
    expect(file_exists(database_path('northwind.sqlite')))->toBeTrue();
});

it('lets the super admin reject a request', function () {
    Mail::fake();
    signUpAndConfirm($this);

    $this->actingAs($this->superAdmin, 'super_admin')
        ->delete('http://localhost/admin/sign-up-requests/'.PendingSignUp::query()->sole()->id)
        ->assertRedirect('http://localhost/admin/sign-up-requests');

    expect(PendingSignUp::query()->count())->toBe(0)
        ->and(Tenant::query()->whereKey('northwind')->exists())->toBeFalse();
});

it('switches to a control-panel database even when the central user cannot see it', function () {
    $this->app['env'] = 'local';
    $tenant = Tenant::withoutEvents(fn (): Tenant => Tenant::query()->create([
        'id' => 'hidden', 'name' => 'Hidden DB', 'owner_email' => 'owner@hidden.test',
        'tenancy_create_database' => false, 'tenancy_db_name' => 'not-visible-to-central.sqlite',
    ]));

    tenancy()->initialize($tenant);

    expect(DB::connection('tenant')->getConfig('database'))->toEndWith('not-visible-to-central.sqlite');
});
