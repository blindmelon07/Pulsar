<?php

namespace App\Console\Commands;

use App\Enums\SubscriptionStatus;
use App\Mail\SubscriptionReminder;
use App\Models\Tenant;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

#[Signature('pulsar:subscription-reminders')]
#[Description('Email business owners 7, 3 and 1 days before their trial or paid period ends, when it ends, and when the account turns read-only')]
class SendSubscriptionReminders extends Command
{
    /**
     * Read-only businesses are told only if they turned read-only this recently (so old accounts are not emailed).
     */
    private const READ_ONLY_NOTICE_DAYS = 7;

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $sent = 0;

        Tenant::query()->whereNull('suspended_at')->where('owner_email', '!=', '')->each(function (Tenant $tenant) use (&$sent): void {
            [$kind, $key] = $this->reminderFor($tenant) ?? [null, null];

            if ($kind === null || $key === $tenant->last_reminder) {
                return;
            }

            Mail::to($tenant->owner_email)->send(new SubscriptionReminder($tenant, $kind));
            $tenant->update(['last_reminder' => $key]);
            $sent++;
        });

        $this->info("Sent {$sent} subscription reminder(s).");

        return self::SUCCESS;
    }

    /**
     * The reminder due now and its de-duplication key (one email per milestone of a period).
     *
     * @return array{0: 'ending_soon'|'ended'|'read_only', 1: string}|null
     */
    private function reminderFor(Tenant $tenant): ?array
    {
        $summary = $tenant->subscriptionSummary();
        $endsAt = $summary['ends_at'];
        $daysLeft = $summary['days_left'];

        return match ($tenant->subscriptionStatus()) {
            SubscriptionStatus::Trialing, SubscriptionStatus::Active => $daysLeft !== null && $daysLeft <= 7
                ? ['ending_soon', "{$endsAt}:".($daysLeft > 3 ? 7 : ($daysLeft > 1 ? 3 : 1))]
                : null,
            SubscriptionStatus::Grace => ['ended', "{$endsAt}:ended"],
            SubscriptionStatus::ReadOnly => $summary['grace_ends_at'] !== null && now()->subDays(self::READ_ONLY_NOTICE_DAYS)->toDateString() <= $summary['grace_ends_at']
                ? ['read_only', "{$endsAt}:read_only"]
                : null,
            default => null,
        };
    }
}
