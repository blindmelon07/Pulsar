<?php

use App\Enums\Plan;
use App\Mail\SubscriptionReceipt;
use App\Models\SubscriptionPayment;
use App\Models\SuperAdmin;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    $this->useCentralContext();
    CarbonImmutable::setTestNow('2026-12-15 10:00:00');
    Tenant::query()->findOrFail('acme')->update(['plan' => null, 'paid_until' => null, 'trial_ends_at' => '2026-12-20 10:00:00']);
});

it('creates super admins from the console and signs them in to a separate panel', function () {
    $this->get('http://localhost/admin/tenants')->assertRedirect('http://localhost/admin/login');

    Artisan::call('pulsar:super-admin', ['email' => 'Ops@Pulsar.test', '--name' => 'Ops']);
    preg_match('/Password: (\S+)/', Artisan::output(), $matches);

    $this->post('http://localhost/admin/login', ['email' => 'ops@pulsar.test', 'password' => 'wrong'])->assertSessionHasErrors('email');
    $this->post('http://localhost/admin/login', ['email' => 'ops@pulsar.test', 'password' => $matches[1]])
        ->assertRedirect('/admin/tenants');

    $this->get('http://localhost/admin/tenants')->assertOk()->assertInertia(fn ($page) => $page
        ->component('admin/tenants/index')
        ->where('tenants.0.id', 'acme')
        ->where('tenants.0.status', 'trialing')
        ->where('superAdmin.name', 'Ops'));
});

it('records manual payments, adjusts periods and suspends businesses', function () {
    Mail::fake();
    $superAdmin = SuperAdmin::query()->create(['name' => 'Ops', 'email' => 'ops@pulsar.test', 'password' => 'secret-pass']);
    $acme = 'http://localhost/admin/tenants/acme';

    $this->actingAs($superAdmin, 'super_admin')->post("{$acme}/payments", [
        'plan' => 'business', 'months' => 3, 'amount' => '5997.00', 'reference' => 'BDO-123',
    ])->assertSessionHasNoErrors();

    $payment = SubscriptionPayment::query()->sole();
    expect($payment->method)->toBe('manual')
        ->and($payment->amount)->toBe(599_700)
        ->and($payment->recorded_by)->toBe($superAdmin->id)
        ->and(Tenant::query()->findOrFail('acme')->paid_until->toDateTimeString())->toBe('2027-03-20 10:00:00');
    Mail::assertSent(SubscriptionReceipt::class, fn (SubscriptionReceipt $mail) => $mail->hasTo('owner@acme.test')
        && str_contains($mail->render(), 'BDO-123'));

    $this->actingAs($superAdmin, 'super_admin')->put($acme, ['plan' => 'enterprise', 'paid_until' => '2027-06-30', 'trial_ends_at' => null])
        ->assertSessionHasNoErrors();
    $tenant = Tenant::query()->findOrFail('acme');
    expect($tenant->plan)->toBe(Plan::Enterprise)
        ->and($tenant->paid_until->toDateString())->toBe('2027-06-30')
        ->and($tenant->trial_ends_at)->toBeNull();

    $this->actingAs($superAdmin, 'super_admin')->post("{$acme}/suspend", ['reason' => 'Chargeback'])->assertSessionHasNoErrors();
    expect(Tenant::query()->findOrFail('acme')->subscriptionStatus()->value)->toBe('suspended');

    $this->actingAs($superAdmin, 'super_admin')->post("{$acme}/unsuspend")->assertSessionHasNoErrors();
    expect(Tenant::query()->findOrFail('acme')->subscriptionStatus()->value)->toBe('active');
});
