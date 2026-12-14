<?php

namespace App\Http\Controllers\Central;

use App\Http\Controllers\Controller;
use App\Http\Requests\Central\SignUpRequest;
use App\Models\Tenant;
use App\Services\TenantProvisioner;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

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

    public function store(SignUpRequest $request, TenantProvisioner $provisioner): HttpResponse
    {
        /** @var array{company_name: string, subdomain: string, name: string, email: string, password: string} $data */
        $data = $request->safe()->only(['company_name', 'subdomain', 'name', 'email', 'password']);

        $tenant = $provisioner->provision($data);

        return Inertia::location($this->loginUrl($request, $tenant, $data['email']));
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
