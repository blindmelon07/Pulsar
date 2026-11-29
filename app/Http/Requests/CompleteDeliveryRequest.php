<?php

namespace App\Http\Requests;

use App\Services\DeliveryService;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * @phpstan-import-type CompletionData from DeliveryService
 */
class CompleteDeliveryRequest extends FormRequest
{
    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'failed' => ['boolean'],
            'failure_reason' => ['nullable', 'string', 'max:255'],
            'received_by' => ['nullable', 'string', 'max:255'],
            'items' => ['array'],
            'items.*' => ['nullable', 'numeric', 'min:0'],
            'signature' => ['nullable', 'string', 'max:2000000'],
            'photo' => ['nullable', 'image', 'max:8192'],
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return CompletionData
     */
    public function completionData(): array
    {
        $items = [];

        foreach ((array) $this->validated('items', []) as $id => $quantity) {
            $items[(int) $id] = (string) ($quantity ?? '0');
        }

        $optional = fn (string $key): ?string => $this->filled($key) ? $this->string($key)->value() : null;

        return [
            'failed' => $this->boolean('failed'),
            'failure_reason' => $optional('failure_reason'),
            'received_by' => $optional('received_by'),
            'items' => $items,
            'signature' => $optional('signature'),
            'photo' => $this->file('photo') instanceof UploadedFile ? $this->file('photo') : null,
            'latitude' => $optional('latitude'),
            'longitude' => $optional('longitude'),
            'notes' => $optional('notes'),
        ];
    }
}
