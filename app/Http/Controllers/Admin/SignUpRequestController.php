<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PendingSignUp;
use App\Models\Tenant;
use App\Services\TenantProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Stancl\Tenancy\Database\Models\Domain;

/**
 * Manual database mode (shared hosting): confirmed sign-ups wait here until the super admin creates an empty
 * database for them in the hosting control panel and approves them with its name, user and password.
 */
class SignUpRequestController extends Controller
{
    public function index(): Response
    {
        $requests = PendingSignUp::query()
            ->whereNotNull('confirmed_at')
            ->oldest('confirmed_at')
            ->get()
            ->map(fn (PendingSignUp $pendingSignUp): array => [
                'id' => $pendingSignUp->id,
                'company_name' => $pendingSignUp->company_name,
                'subdomain' => $pendingSignUp->subdomain,
                'name' => $pendingSignUp->name,
                'email' => $pendingSignUp->email,
                'confirmed_at' => $pendingSignUp->confirmed_at?->toIso8601String(),
            ]);

        return Inertia::render('admin/sign-up-requests/index', [
            'requests' => $requests,
            'manualMode' => config('pulsar.tenant_databases') === 'manual',
            'suggestedPrefix' => (string) config('tenancy.database.prefix'),
        ]);
    }

    /**
     * Create the business in the database made for it, then send the owner the welcome email.
     */
    public function approve(Request $request, PendingSignUp $pendingSignUp, TenantProvisioner $provisioner): RedirectResponse
    {
        abort_if($pendingSignUp->confirmed_at === null, 404);

        $validated = $request->validate([
            'db_name' => ['required', 'string', 'max:64'],
            'db_username' => ['required', 'string', 'max:64'],
            'db_password' => ['required', 'string', 'max:255'],
        ], [], ['db_name' => 'database name', 'db_username' => 'database user', 'db_password' => 'database password']);

        $subdomainTaken = Tenant::query()->whereKey($pendingSignUp->subdomain)->exists()
            || Domain::query()->where('domain', $pendingSignUp->subdomain)->exists();

        if ($subdomainTaken) {
            throw ValidationException::withMessages(['db_name' => "The address {$pendingSignUp->subdomain} already belongs to another business. Reject this request."]);
        }

        $tenant = $provisioner->provision([
            'company_name' => $pendingSignUp->company_name,
            'subdomain' => $pendingSignUp->subdomain,
            'name' => $pendingSignUp->name,
            'email' => $pendingSignUp->email,
            'password' => $pendingSignUp->password,
        ], [
            'name' => $validated['db_name'],
            'username' => $validated['db_username'],
            'password' => $validated['db_password'],
        ]);
        $pendingSignUp->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "{$tenant->name} is ready. The owner was emailed a sign-in link."]);

        return redirect()->route('admin.tenants.show', $tenant);
    }

    public function destroy(PendingSignUp $pendingSignUp): RedirectResponse
    {
        $pendingSignUp->delete();

        Inertia::flash('toast', ['type' => 'success', 'message' => "The request for {$pendingSignUp->company_name} was rejected."]);

        return redirect()->route('admin.sign-up-requests.index');
    }
}
