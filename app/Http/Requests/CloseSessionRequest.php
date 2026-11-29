<?php

namespace App\Http\Requests;

use App\Models\RegisterSession;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CloseSessionRequest extends FormRequest
{
    /**
     * Only the cashier who opened the session, or someone who manages registers, may close it.
     */
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();
        /** @var RegisterSession $session */
        $session = $this->route('session');

        return $session->opened_by === $user->id || $user->can('registers.manage');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'breakdown' => ['present', 'array'],
            'breakdown.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'closing_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
