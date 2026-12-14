<?php

namespace App\Http\Requests\Central;

use App\Services\TenantProvisioner;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class SignUpRequest extends FormRequest
{
    protected function prepareForValidation(): void
    {
        $this->merge(['subdomain' => strtolower(trim((string) $this->input('subdomain')))]);
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:120'],
            'subdomain' => [
                'required', 'string', 'min:3', 'max:30', 'regex:/^[a-z0-9](?:[a-z0-9-]*[a-z0-9])?$/',
                Rule::notIn(TenantProvisioner::RESERVED_SUBDOMAINS),
                Rule::unique('tenants', 'id'),
                Rule::unique('domains', 'domain'),
            ],
            'name' => ['required', 'string', 'max:120'],
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'confirmed', Password::defaults()],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'subdomain.regex' => 'Use lowercase letters, numbers and dashes only, not starting or ending with a dash.',
            'subdomain.not_in' => 'That address is reserved. Please choose another.',
            'subdomain.unique' => 'That address is already taken.',
        ];
    }
}
