<?php

use App\Enums\Plan;
use App\Enums\Role;
use App\Mail\SubscriptionReceipt;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    CarbonImmutable::setTestNow('2026-12-15 10:00:00');
    config(['services.paymongo.secret_key' => 'sk_test_123', 'services.paymongo.webhook_secret' => 'whsk_test_456']);

    /** @var Tenant $tenant */
    $tenant = tenant();
    $tenant->update(['plan' => null, 'paid_until' => null, 'trial_ends_at' => '2026-12-20 10:00:00']);
    $this->tenantModel = $tenant;
    $this->admin = userWithRole(Role::Admin);
});

/**
 * @return array<string, mixed>
 */
function paidCheckoutSession(string $id, int $amount): array
{
    return ['data' => ['id' => $id, 'attributes' => ['payments' => [
        ['id' => 'pay_abc', 'attributes' => ['status' => 'paid', 'amount' => $amount]],
    ]]]];
}

it('opens a PayMongo checkout and activates the plan after the trial when the buyer returns', function () {
    Http::fake([
        'api.paymongo.com/v1/checkout_sessions' => Http::response(['data' => ['id' => 'cs_test_1', 'attributes' => ['checkout_url' => 'https://checkout.paymongo.com/cs_test_1']]]),
        'api.paymongo.com/v1/checkout_sessions/cs_test_1' => Http::response(paidCheckoutSession('cs_test_1', 1_999_000)),
    ]);

    $this->actingAs($this->admin)->post(route('billing.checkout'), ['plan' => 'business', 'months' => 12])
        ->assertRedirect('https://checkout.paymongo.com/cs_test_1');

    $payment = SubscriptionPayment::query()->sole();
    expect($payment->status)->toBe('pending')
        ->and($payment->amount)->toBe(1_999_000)
        ->and($payment->checkout_session_id)->toBe('cs_test_1');

    Http::assertSent(fn (Request $request) => $request->url() === 'https://api.paymongo.com/v1/checkout_sessions'
        && $request['data']['attributes']['line_items'][0]['amount'] === 1_999_000
        && $request['data']['attributes']['success_url'] === route('billing.return', $payment->id)
        && $request->hasHeader('Authorization', 'Basic '.base64_encode('sk_test_123:')));

    $this->actingAs($this->admin)->get(route('billing.return', $payment->id))->assertRedirect(route('billing.index'));
    $this->actingAs($this->admin)->get(route('billing.return', $payment->id))->assertRedirect(route('billing.index'));

    $this->tenantModel->refresh();
    expect($this->tenantModel->plan)->toBe(Plan::Business)
        ->and($this->tenantModel->paid_until->toDateTimeString())->toBe('2027-12-20 10:00:00')
        ->and($payment->refresh()->status)->toBe('paid')
        ->and($payment->reference)->toBe('pay_abc');
});

it('refuses checkout when PayMongo is not set up, and keeps billing to admins', function () {
    config(['services.paymongo.secret_key' => null]);
    Http::fake();

    $this->actingAs($this->admin)->post(route('billing.checkout'), ['plan' => 'basic', 'months' => 1])->assertRedirect();
    expect(SubscriptionPayment::query()->count())->toBe(0);
    Http::assertNothingSent();

    $this->actingAs(userWithRole(Role::Manager))->get(route('billing.index'))->assertForbidden();
});

it('marks a checkout paid from a signed PayMongo webhook, once, and rejects bad signatures', function () {
    $this->useCentralContext();
    Mail::fake();
    $payment = SubscriptionPayment::query()->create([
        'tenant_id' => 'acme', 'plan' => Plan::Basic, 'months' => 1, 'amount' => 99_900,
        'status' => 'pending', 'method' => 'paymongo', 'checkout_session_id' => 'cs_test_2',
    ]);
    $body = json_encode(['data' => ['attributes' => [
        'type' => 'checkout_session.payment.paid',
        'data' => paidCheckoutSession('cs_test_2', 99_900)['data'],
    ]]]);
    $timestamp = now()->getTimestamp();
    $signature = "t={$timestamp},te=".hash_hmac('sha256', "{$timestamp}.{$body}", 'whsk_test_456').',li=';
    $send = fn (string $header) => $this->call('POST', 'http://localhost/webhooks/paymongo', [], [], [], ['HTTP_PAYMONGO_SIGNATURE' => $header, 'CONTENT_TYPE' => 'application/json'], $body);

    $send("t={$timestamp},te=forged,li=")->assertStatus(400);
    expect($payment->refresh()->status)->toBe('pending');

    $send($signature)->assertOk();
    $send($signature)->assertOk();

    expect($payment->refresh()->status)->toBe('paid')
        ->and(Tenant::query()->findOrFail('acme')->paid_until->toDateTimeString())->toBe('2027-01-20 10:00:00')
        ->and(SubscriptionPayment::query()->where('status', 'paid')->count())->toBe(1);

    Mail::assertSentCount(1);
    Mail::assertSent(SubscriptionReceipt::class, function (SubscriptionReceipt $mail) use ($payment): bool {
        $html = $mail->render();

        return $mail->hasTo('owner@acme.test')
            && $mail->receiptNumber() === 'PULSAR-'.str_pad((string) $payment->id, 6, '0', STR_PAD_LEFT)
            && str_contains($html, 'PHP 999.00')
            && str_contains($html, 'Dec 20, 2026 to Jan 20, 2027');
    });
});
