<?php

use App\Mail\SubscriptionReminder;
use App\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;

beforeEach(function () {
    Mail::fake();
    CarbonImmutable::setTestNow('2026-12-15 08:00:00');
    Tenant::query()->findOrFail('acme')->update(['plan' => null, 'paid_until' => null, 'trial_ends_at' => '2026-12-21 20:00:00']);
});

/**
 * Run the reminder command on a given day and return the kinds emailed to Acme's owner.
 *
 * @return list<string>
 */
function remindersSentOn(string $date): array
{
    Mail::fake();
    CarbonImmutable::setTestNow($date);
    Artisan::call('pulsar:subscription-reminders');

    return Mail::sent(SubscriptionReminder::class)
        ->each(fn (SubscriptionReminder $mail) => expect($mail->hasTo('owner@acme.test'))->toBeTrue())
        ->map(fn (SubscriptionReminder $mail): string => $mail->kind)
        ->values()
        ->all();
}

it('emails the owner once per milestone as the trial runs out, ends and turns read-only', function () {
    expect(remindersSentOn('2026-12-15 08:00:00'))->toBe(['ending_soon'])
        ->and(remindersSentOn('2026-12-16 08:00:00'))->toBe([])
        ->and(remindersSentOn('2026-12-19 08:00:00'))->toBe(['ending_soon'])
        ->and(remindersSentOn('2026-12-21 08:00:00'))->toBe(['ending_soon'])
        ->and(remindersSentOn('2026-12-22 08:00:00'))->toBe(['ended'])
        ->and(remindersSentOn('2026-12-25 08:00:00'))->toBe([])
        ->and(remindersSentOn('2026-12-29 08:00:00'))->toBe(['read_only'])
        ->and(remindersSentOn('2026-12-30 08:00:00'))->toBe([]);

    config(['app.url' => 'https://pulsar.example:8443']);
    $mail = new SubscriptionReminder(Tenant::query()->findOrFail('acme'), 'read_only');
    $mail->assertSeeInHtml('https://acme.localhost:8443/billing', false);
});

it('starts over after a payment and skips suspended businesses', function () {
    expect(remindersSentOn('2026-12-15 08:00:00'))->toBe(['ending_soon']);

    Tenant::query()->findOrFail('acme')->update(['plan' => 'basic', 'paid_until' => '2027-01-20 20:00:00']);
    expect(remindersSentOn('2026-12-16 08:00:00'))->toBe([])
        ->and(remindersSentOn('2027-01-14 08:00:00'))->toBe(['ending_soon']);

    Tenant::query()->findOrFail('acme')->update(['suspended_at' => now()]);
    expect(remindersSentOn('2027-01-18 08:00:00'))->toBe([]);
});
