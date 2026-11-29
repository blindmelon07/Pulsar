<?php

namespace App\Http\Requests;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class CloseSessionRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'breakdown' => ['required', 'array'],
            'breakdown.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'closing_notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
