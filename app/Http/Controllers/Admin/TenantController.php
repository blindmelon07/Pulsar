<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Plan;
use App\Enums\SubscriptionStatus;
use App\Http\Controllers\Controller;
use App\Models\SubscriptionPayment;
use App\Models\Tenant;
use App\Models\TenantBackup;
use App\Services\SubscriptionBilling;
use App\Services\TenantBackups;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Super-admin view of every business: subscription status, plan and period changes, manual payments, suspension.
 */
class TenantController extends Controller
{
    public function index(Request $request): Response
    {
        $search = trim((string) $request->query('search'));
        $status = (string) $request->query('status');

        $tenants = Tenant::query()
            ->when($search !== '', fn ($query) => $query->where(fn ($query) => $query
                ->where('id', 'like', "%{$search}%")
                ->orWhere('name', 'like', "%{$search}%")
                ->orWhere('owner_email', 'like', "%{$search}%")))
            ->latest('created_at')
            ->get();

        $rows = $tenants->map(fn (Tenant $tenant): array => $this->row($tenant));
        $everyTenant = $search === '' ? $tenants : Tenant::query()->get();
        $allStatuses = $everyTenant->map(fn (Tenant $tenant): string => $tenant->subscriptionStatus()->value);
        $monthStart = CarbonImmutable::now()->startOfMonth();

        return Inertia::render('admin/tenants/index', [
            'tenants' => $rows->when($status !== '', fn ($rows) => $rows->where('status', $status))->values(),
            'filters' => ['search' => $search, 'status' => $status],
            'statuses' => collect(SubscriptionStatus::cases())->map(fn (SubscriptionStatus $case): array => ['value' => $case->value, 'label' => $case->label()]),
            'stats' => [
                'total' => $allStatuses->count(),
                'by_status' => $allStatuses->countBy()->all(),
                'monthly_recurring' => Money::fromCents($everyTenant
                    ->filter(fn (Tenant $tenant): bool => $tenant->subscriptionStatus() === SubscriptionStatus::Active)
                    ->sum(fn (Tenant $tenant): int => $tenant->currentPlan()->monthlyPriceInCents())),
                'collected_this_month' => Money::fromCents((int) SubscriptionPayment::query()
                    ->where('status', SubscriptionPayment::STATUS_PAID)
                    ->where('paid_at', '>=', $monthStart)
                    ->sum('amount')),
            ],
        ]);
    }

    public function show(Tenant $tenant): Response
    {
        return Inertia::render('admin/tenants/show', [
            'tenant' => [
                ...$this->row($tenant),
                'domains' => $tenant->domains()->pluck('domain'),
                'database' => $tenant->database()->getName(),
                'paid_plan' => $tenant->plan?->value,
                'trial_ends_at' => $tenant->trial_ends_at?->toDateString(),
                'paid_until' => $tenant->paid_until?->toDateString(),
                'suspended_at' => $tenant->suspended_at?->toDateTimeString(),
                'suspension_reason' => $tenant->suspension_reason,
            ],
            'plans' => collect(Plan::cases())->map(fn (Plan $plan): array => [
                'value' => $plan->value,
                'label' => $plan->label(),
                'monthly_price' => Money::fromCents($plan->priceInCents(1)),
                'yearly_price' => Money::fromCents($plan->priceInCents(12)),
            ]),
            'backups' => TenantBackup::query()->where('tenant_id', $tenant->id)->latest()->limit(30)->get()
                ->map(fn (TenantBackup $backup): array => [
                    'id' => $backup->id,
                    'kind' => $backup->kind,
                    'file' => $backup->fileName(),
                    'size' => $backup->size,
                    'created_at' => $backup->created_at->toDateTimeString(),
                ]),
            'keepDays' => (int) config('pulsar.backups.keep_days'),
            'payments' => $tenant->subscriptionPayments()->latest()->get()->map(fn (SubscriptionPayment $payment): array => [
                'id' => $payment->id,
                'plan' => $payment->plan->label(),
                'months' => $payment->months,
                'amount' => Money::fromCents($payment->amount),
                'status' => $payment->status,
                'method' => $payment->method,
                'reference' => $payment->reference,
                'notes' => $payment->notes,
                'period_start' => $payment->period_start?->toDateString(),
                'period_end' => $payment->period_end?->toDateString(),
                'paid_at' => $payment->paid_at?->toDateTimeString(),
                'created_at' => $payment->created_at->toDateTimeString(),
            ]),
        ]);
    }

    /**
     * Set the plan and period end dates directly (complimentary time, corrections).
     */
    public function update(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate([
            'plan' => ['nullable', Rule::enum(Plan::class)],
            'trial_ends_at' => ['nullable', 'date'],
            'paid_until' => ['nullable', 'date', 'required_with:plan'],
        ]);

        $tenant->update([
            'plan' => $validated['plan'] ?? null,
            'trial_ends_at' => isset($validated['trial_ends_at']) ? CarbonImmutable::parse($validated['trial_ends_at'])->endOfDay() : null,
            'paid_until' => isset($validated['paid_until']) ? CarbonImmutable::parse($validated['paid_until'])->endOfDay() : null,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Subscription for {$tenant->name} updated."]);

        return back();
    }

    public function storePayment(Request $request, Tenant $tenant, SubscriptionBilling $billing): RedirectResponse
    {
        $validated = $request->validate([
            'plan' => ['required', Rule::enum(Plan::class)],
            'months' => ['required', 'integer', 'min:1', 'max:36'],
            'amount' => ['required', 'numeric', 'min:0'],
            'reference' => ['nullable', 'string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        $payment = $billing->recordManualPayment(
            $tenant,
            Plan::from($validated['plan']),
            (int) $validated['months'],
            (string) $validated['amount'],
            $validated['reference'] ?? null,
            $validated['notes'] ?? null,
            (int) Auth::guard('super_admin')->id(),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Payment recorded. {$tenant->name} is paid until {$payment->period_end?->toFormattedDateString()}."]);

        return back();
    }

    public function suspend(Request $request, Tenant $tenant): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['nullable', 'string', 'max:255']]);

        $tenant->update(['suspended_at' => now(), 'suspension_reason' => $validated['reason'] ?? null]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$tenant->name} is suspended."]);

        return back();
    }

    public function unsuspend(Tenant $tenant): RedirectResponse
    {
        $tenant->update(['suspended_at' => null, 'suspension_reason' => null]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$tenant->name} is active again."]);

        return back();
    }

    public function backup(Tenant $tenant, TenantBackups $backups): RedirectResponse
    {
        try {
            $backup = $backups->create($tenant, TenantBackup::KIND_MANUAL);
        } catch (Throwable $exception) {
            report($exception);
            Inertia::flash('toast', ['type' => 'error', 'message' => "Backup failed: {$exception->getMessage()}"]);

            return back();
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => "Backup {$backup->fileName()} created."]);

        return back();
    }

    public function downloadBackup(TenantBackup $backup): StreamedResponse
    {
        abort_unless(Storage::disk($backup->disk)->exists($backup->path), 404);

        return Storage::disk($backup->disk)->download($backup->path, $backup->fileName());
    }

    /**
     * Permanently delete a business and its database, after taking a final backup (kept for
     * config('pulsar.backups.keep_final_days')). The super admin must type the business address to confirm.
     * A database made in the hosting control panel (manual mode) is left for the super admin to delete there.
     */
    public function destroy(Request $request, Tenant $tenant, TenantBackups $backups): RedirectResponse
    {
        $request->validate(['confirm' => ['required', 'string', Rule::in([$tenant->id])]], [
            'confirm.in' => "Type {$tenant->id} to confirm.",
        ]);

        try {
            $backup = $backups->create($tenant, TenantBackup::KIND_FINAL);
        } catch (Throwable $exception) {
            report($exception);
            Inertia::flash('toast', ['type' => 'error', 'message' => "Not deleted: the final backup failed ({$exception->getMessage()})."]);

            return back();
        }

        $name = $tenant->name;
        $tenant->delete();
        File::deleteDirectory(storage_path(config('tenancy.filesystem.suffix_base').$tenant->id));

        $message = "{$name} was deleted. Its final backup is {$backup->fileName()}.";

        if ($tenant->usesExistingDatabase()) {
            $message .= " Delete its database ({$tenant->database()->getName()}) in your hosting control panel.";
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return redirect()->route('admin.tenants.index');
    }

    /**
     * @return array{id: string, name: string, owner_email: string, status: string, status_label: string, plan_label: string, ends_at: string|null, days_left: int|null, created_at: string}
     */
    private function row(Tenant $tenant): array
    {
        $summary = $tenant->subscriptionSummary();

        return [
            'id' => $tenant->id,
            'name' => $tenant->name,
            'owner_email' => $tenant->owner_email,
            'status' => $summary['status'],
            'status_label' => $summary['status_label'],
            'plan_label' => $summary['plan_label'],
            'ends_at' => $summary['ends_at'],
            'days_left' => $summary['days_left'],
            'created_at' => $tenant->created_at->toDateString(),
        ];
    }
}
