<?php

namespace App\Http\Requests;

use App\Models\RegisterSession;
use App\Models\User;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A sale the POS rang up while offline, sent when the connection is back. Same cart as an online sale, plus the
 * device's id for the sale, when it happened and the register session it happened in.
 */
class OfflineSaleRequest extends PosSaleRequest
{
    /**
     * Only the cashier who opened the session (or a register manager) may sync sales into it.
     */
    public function authorize(): bool
    {
        /** @var User $user */
        $user = $this->user();
        $session = RegisterSession::query()->find($this->integer('register_session_id'));

        return $session === null || $session->opened_by === $user->id || $user->can('registers.manage');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'client_uuid' => ['required', 'uuid'],
            'sold_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(5)->toIso8601String(), 'after:'.now()->subDays(14)->toIso8601String()],
            'register_session_id' => ['required', 'integer', 'exists:register_sessions,id'],
            'expected_amount_due' => ['nullable', 'numeric'],
        ];
    }
}
