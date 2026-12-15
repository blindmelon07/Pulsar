<?php

namespace App\Http\Requests;

use App\Enums\PaymentMethod;
use App\Services\CollectionService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * @phpstan-import-type CollectionData from CollectionService
 */
class FieldCollectionRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $isCheque = $this->input('method') === PaymentMethod::Cheque->value;

        return [
            'method' => ['required', Rule::enum(PaymentMethod::class)->except([PaymentMethod::Card, PaymentMethod::Exchange])],
            'reference' => ['nullable', 'string', 'max:64'],
            'or_number' => ['required', 'string', 'max:32'],
            'allocations' => ['required', 'array', 'min:1'],
            'allocations.*.sale_id' => ['required', 'integer', 'distinct'],
            'allocations.*.amount' => ['nullable', 'numeric', 'min:0', 'max:99999999'],
            'cheque.bank' => [Rule::requiredIf($isCheque), 'nullable', 'string', 'max:64'],
            'cheque.cheque_number' => [Rule::requiredIf($isCheque), 'nullable', 'string', 'max:32'],
            'cheque.cheque_date' => [Rule::requiredIf($isCheque), 'nullable', 'date'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
        ];
    }

    /**
     * Get custom attributes for validator errors.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'or_number' => 'official receipt (OR) number',
            'cheque.bank' => 'bank',
            'cheque.cheque_number' => 'cheque number',
            'cheque.cheque_date' => 'cheque date',
        ];
    }

    /**
     * @return CollectionData
     */
    public function collectionData(): array
    {
        $allocations = [];

        foreach ((array) $this->validated('allocations', []) as $allocation) {
            $allocation = (array) $allocation;
            $allocations[] = ['sale_id' => (int) $allocation['sale_id'], 'amount' => (string) ($allocation['amount'] ?? '0')];
        }

        $optional = fn (string $key): ?string => $this->filled($key) ? $this->string($key)->value() : null;
        $isCheque = $this->input('method') === PaymentMethod::Cheque->value;

        return [
            'method' => $this->string('method')->value(),
            'reference' => $optional('reference'),
            'or_number' => $this->string('or_number')->value(),
            'allocations' => $allocations,
            'cheque' => $isCheque ? [
                'bank' => $this->string('cheque.bank')->value(),
                'cheque_number' => $this->string('cheque.cheque_number')->value(),
                'cheque_date' => $this->string('cheque.cheque_date')->value(),
            ] : null,
            'latitude' => $optional('latitude'),
            'longitude' => $optional('longitude'),
        ];
    }
}
