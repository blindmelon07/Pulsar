<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Http\Requests\Central\SignUpRequest;
use App\Mail\ConfirmSignUp;
use App\Mail\NewSignUpRequest;
use App\Models\PendingSignUp;
use App\Models\SuperAdmin;
use App\Models\Tenant;
use App\Services\TenantProvisioner;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Stancl\Tenancy\Database\Models\Domain;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Throwable;

/**
 * The public site on the central domain: sign up a new business, or find an existing business's sign-in page.
 */
class SignUpController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('central/welcome', [
            'domain' => $request->getHost(),
        ]);
    }

    /**
     * Hold the sign-up and email a confirmation link. The business and its database are created only when the
     * link is opened, so bots and typos cannot create empty workspaces.
     */
    public function store(SignUpRequest $request): RedirectResponse
    {
        /** @var array{company_name: string, subdomain: string, name: string, email: string, password: string} $data */
        $data = $request->safe()->only(['company_name', 'subdomain', 'name', 'email', 'password']);
        $token = Str::random(48);

        $pendingSignUp = DB::connection((new PendingSignUp)->getConnectionName())->transaction(function () use ($data, $token): PendingSignUp {
            PendingSignUp::query()->where('email', $data['email'])->delete();

            return PendingSignUp::query()->create([
                ...$data,
                'password' => Hash::make($data['password']),
                'token_hash' => PendingSignUp::hashToken($token),
                'expires_at' => now()->addHours((int) config('pulsar.sign_up.link_hours')),
            ]);
        });

        try {
            Mail::to($pendingSignUp->email)->send(new ConfirmSignUp($pendingSignUp, route('central.sign-up.confirm', $token)));
        } catch (Throwable $exception) {
            report($exception);
            $pendingSignUp->delete();

            throw ValidationException::withMessages(['email' => 'We could not send an email to that address. Please check it and try again.']);
        }

        $request->session()->put('sign_up_email', $pendingSignUp->email);

        return redirect()->route('central.sign-up.sent');
    }

    public function sent(Request $request): Response
    {
        return Inertia::render('central/sign-up-status', [
            'status' => 'sent',
            'email' => $request->session()->get('sign_up_email'),
        ]);
    }

    /**
     * Opened from the confirmation email: create the business, then send the owner to its sign-in page. In manual
     * database mode (shared hosting) the request is only marked confirmed and waits for a super admin to create
     * its database and approve it.
     */
    public function confirm(Request $request, string $token, TenantProvisioner $provisioner): HttpResponse
    {
        $pendingSignUp = PendingSignUp::query()
            ->where('token_hash', PendingSignUp::hashToken($token))
            ->holdingAddress()
            ->first();

        if ($pendingSignUp === null) {
            return $this->statusPage($request, 'invalid');
        }

        $subdomainTaken = Tenant::query()->whereKey($pendingSignUp->subdomain)->exists()
            || Domain::query()->where('domain', $pendingSignUp->subdomain)->exists();

        if ($subdomainTaken) {
            $pendingSignUp->delete();

            return $this->statusPage($request, 'taken');
        }

        if (config('pulsar.tenant_databases') === 'manual') {
            $this->awaitApproval($pendingSignUp);

            return Inertia::render('central/sign-up-status', ['status' => 'awaiting', 'email' => $pendingSignUp->email])
                ->toResponse($request);
        }

        $tenant = $provisioner->provision([
            'company_name' => $pendingSignUp->company_name,
            'subdomain' => $pendingSignUp->subdomain,
            'name' => $pendingSignUp->name,
            'email' => $pendingSignUp->email,
            'password' => $pendingSignUp->password,
        ]);
        $pendingSignUp->delete();

        return redirect()->away($this->loginUrl($request, $tenant, $pendingSignUp->email));
    }

    /**
     * Mark the request confirmed (once) and tell the super admins it needs a database.
     */
    private function awaitApproval(PendingSignUp $pendingSignUp): void
    {
        if ($pendingSignUp->confirmed_at !== null) {
            return;
        }

        $pendingSignUp->update(['confirmed_at' => now()]);

        $superAdminEmails = SuperAdmin::query()->pluck('email');

        if ($superAdminEmails->isEmpty()) {
            return;
        }

        try {
            Mail::to($superAdminEmails->all())->send(new NewSignUpRequest($pendingSignUp, route('admin.sign-up-requests.index')));
        } catch (Throwable $exception) {
            report($exception);
        }
    }

    /**
     * @param  'invalid'|'taken'  $status
     */
    private function statusPage(Request $request, string $status): HttpResponse
    {
        return Inertia::render('central/sign-up-status', ['status' => $status, 'email' => null])
            ->toResponse($request)
            ->setStatusCode(HttpResponse::HTTP_GONE);
    }

    /**
     * Send someone who already has an account to their business's sign-in page.
     */
    public function find(Request $request): HttpResponse
    {
        $request->merge(['workspace' => strtolower(trim((string) $request->input('workspace')))]);
        $request->validate(['workspace' => ['required', 'string', 'max:30']]);

        $tenant = Tenant::query()->find($request->string('workspace')->value());

        if ($tenant === null) {
            throw ValidationException::withMessages(['workspace' => 'We could not find a business with that address.']);
        }

        return Inertia::location($this->loginUrl($request, $tenant));
    }

    private function loginUrl(Request $request, Tenant $tenant, ?string $email = null): string
    {
        $port = $request->getPort();
        $portSuffix = in_array($port, [80, 443, null], true) ? '' : ':'.$port;

        return $request->getScheme().'://'.$tenant->id.'.'.$request->getHost().$portSuffix.'/login'
            .($email !== null ? '?'.http_build_query(['email' => $email]) : '');
    }
}
