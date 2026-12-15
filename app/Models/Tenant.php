<?php

namespace App\Models;

use App\Enums\Module;
use App\Enums\Plan;
use App\Enums\SubscriptionStatus;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Stancl\Tenancy\Contracts\TenantWithDatabase;
use Stancl\Tenancy\Database\Concerns\HasDatabase;
use Stancl\Tenancy\Database\Concerns\HasDomains;
use Stancl\Tenancy\Database\Models\Tenant as BaseTenant;

/**
 * A subscribing business. Lives in the central database; its id doubles as its subdomain and names its own
 * database, where all of its POS, inventory, distribution and HR data is kept.
 *
 * Access: a paid period (plan + paid_until) wins over the free trial (trial_ends_at, top plan). When both have
 * ended the business keeps full use for config('pulsar.billing.grace_days'), then becomes read-only.
 *
 * A business approved in manual database mode (shared hosting) runs on a database made in the hosting control
 * panel: its name, user and password are stored as tenancy internals (the password encrypted), and the app never
 * creates or drops it.
 *
 * @property string $id
 * @property string $name
 * @property string $owner_email
 * @property Plan|null $plan the last plan paid for
 * @property CarbonImmutable|null $trial_ends_at
 * @property CarbonImmutable|null $paid_until
 * @property CarbonImmutable|null $suspended_at
 * @property string|null $suspension_reason
 * @property string|null $last_reminder key of the last subscription reminder emailed (see pulsar:subscription-reminders)
 * @property CarbonImmutable $created_at
 */
class Tenant extends BaseTenant implements TenantWithDatabase
{
    use HasDatabase, HasDomains;

    /**
     * @return list<string>
     */
    public static function getCustomColumns(): array
    {
        return ['id', 'name', 'owner_email', 'plan', 'trial_ends_at', 'paid_until', 'suspended_at', 'suspension_reason', 'last_reminder'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'plan' => Plan::class,
            'trial_ends_at' => 'immutable_datetime',
            'paid_until' => 'immutable_datetime',
            'suspended_at' => 'immutable_datetime',
            'tenancy_db_password' => 'encrypted',
        ];
    }

    /**
     * Whether the business runs on a database made outside the app (manual mode), which the app must never drop.
     */
    public function usesExistingDatabase(): bool
    {
        return $this->getInternal('create_database') === false;
    }

    /**
     * @return HasMany<SubscriptionPayment, $this>
     */
    public function subscriptionPayments(): HasMany
    {
        return $this->hasMany(SubscriptionPayment::class);
    }

    public function subscriptionStatus(): SubscriptionStatus
    {
        $now = CarbonImmutable::now();

        return match (true) {
            $this->suspended_at !== null => SubscriptionStatus::Suspended,
            $this->plan !== null && $this->paid_until?->isAfter($now) === true => SubscriptionStatus::Active,
            $this->trial_ends_at?->isAfter($now) === true => SubscriptionStatus::Trialing,
            $this->accessEndsAt()?->addDays((int) config('pulsar.billing.grace_days'))->isAfter($now) === true => SubscriptionStatus::Grace,
            default => SubscriptionStatus::ReadOnly,
        };
    }

    /**
     * The plan whose modules are open: the trial plan while trialing or when nothing was ever paid.
     */
    public function currentPlan(): Plan
    {
        if ($this->plan === null || ($this->trial_ends_at?->isFuture() === true && $this->paid_until?->isFuture() !== true)) {
            return Plan::trial();
        }

        return $this->plan;
    }

    public function hasModule(Module $module): bool
    {
        return $this->currentPlan()->includes($module);
    }

    /**
     * When the current paid or trial period ends (before any grace days).
     */
    public function accessEndsAt(): ?CarbonImmutable
    {
        $ends = array_filter([$this->paid_until, $this->trial_ends_at]);

        return $ends === [] ? null : max($ends);
    }

    /**
     * Shared with every page of the business's app.
     *
     * @return array{status: string, status_label: string, plan: string, plan_label: string, ends_at: string|null, days_left: int|null, read_only: bool, grace_ends_at: string|null}
     */
    public function subscriptionSummary(): array
    {
        $status = $this->subscriptionStatus();
        $endsAt = $this->accessEndsAt();

        return [
            'status' => $status->value,
            'status_label' => $status->label(),
            'plan' => $this->currentPlan()->value,
            'plan_label' => $this->currentPlan()->label(),
            'ends_at' => $endsAt?->toDateString(),
            'days_left' => $endsAt === null ? null : max(0, (int) ceil(CarbonImmutable::now()->diffInDays($endsAt, false))),
            'read_only' => ! $status->allowsChanges(),
            'grace_ends_at' => $endsAt?->addDays((int) config('pulsar.billing.grace_days'))->toDateString(),
        ];
    }

    /**
     * Absolute URL of a page on this business's subdomain, on the first central domain with APP_URL's scheme and port.
     */
    public function url(string $path = '/'): string
    {
        $appUrl = parse_url((string) config('app.url'));
        $port = isset($appUrl['port']) ? ':'.$appUrl['port'] : '';
        $centralDomain = collect(config('tenancy.central_domains'))->first();

        return ($appUrl['scheme'] ?? 'https').'://'.$this->id.'.'.$centralDomain.$port.'/'.ltrim($path, '/');
    }
}
