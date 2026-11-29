<?php

namespace App\Services;

use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use App\Models\Agent;
use App\Models\Payment;
use App\Models\Remittance;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Agents turn over the money they collected in the field (collections and van sales) to a cashier.
 * Cash is counted against what the payments say; the difference is the variance.
 *
 * @phpstan-type Pending array{cash: string, cheques_total: string, cheques_count: int, other: string, payments_count: int}
 */
class RemittanceService
{
    public function __construct(
        private DocumentNumber $numbers,
        private RegisterSessionService $sessions,
    ) {}

    /**
     * Field payments the agent has not handed over yet. Refunds and bounced cheques net them down.
     *
     * @return Builder<Payment>
     */
    public function unremitted(Agent $agent): Builder
    {
        return Payment::query()
            ->where('user_id', $agent->user_id)
            ->whereNull('register_session_id')
            ->whereNull('remittance_id');
    }

    /**
     * @return Pending
     */
    public function pending(Agent $agent): array
    {
        $payments = $this->unremitted($agent)->get(['method', 'amount', 'cheque_id']);
        $sum = fn ($rows): int => $rows->sum(fn (Payment $payment): int => Money::toCents($payment->amount));

        $cheques = $payments->where('method', PaymentMethod::Cheque);

        return [
            'cash' => Money::fromCents($sum($payments->where('method', PaymentMethod::Cash))),
            'cheques_total' => Money::fromCents($sum($cheques)),
            'cheques_count' => $cheques->filter(fn (Payment $payment): bool => Money::toCents($payment->amount) > 0)->pluck('cheque_id')->filter()->unique()->count(),
            'other' => Money::fromCents($sum($payments->reject(fn (Payment $payment): bool => in_array($payment->method, [PaymentMethod::Cash, PaymentMethod::Cheque], true)))),
            'payments_count' => $payments->count(),
        ];
    }

    /**
     * Record the turnover. Counted cash goes into the cashier's open register drawer, if they have one.
     */
    public function receive(Agent $agent, string|int|float $cashReceived, ?string $notes, User $cashier): Remittance
    {
        return DB::transaction(function () use ($agent, $cashReceived, $notes, $cashier): Remittance {
            $paymentIds = $this->unremitted($agent)->lockForUpdate()->pluck('id');

            if ($paymentIds->isEmpty()) {
                throw ValidationException::withMessages(['agent_id' => 'This agent has nothing to remit.']);
            }

            $pending = $this->pending($agent);
            $received = Money::toCents($cashReceived);
            $session = $this->sessions->currentFor($cashier);
            $movement = $session !== null && $received > 0
                ? $this->sessions->addCashMovement($session, CashMovementType::CashIn, Money::fromCents($received), "Remittance from {$agent->code} ({$agent->user->name})", $cashier)
                : null;

            $remittance = Remittance::query()->create([
                'number' => $this->numbers->next('remittance'),
                'agent_id' => $agent->id,
                'received_by' => $cashier->id,
                'register_cash_movement_id' => $movement?->id,
                'cash_expected' => $pending['cash'],
                'cash_received' => Money::fromCents($received),
                'cheques_total' => $pending['cheques_total'],
                'cheques_count' => $pending['cheques_count'],
                'other_total' => $pending['other'],
                'variance' => Money::fromCents($received - Money::toCents($pending['cash'])),
                'notes' => $notes,
            ]);

            Payment::query()->whereIn('id', $paymentIds)->update(['remittance_id' => $remittance->id]);

            return $remittance;
        });
    }
}
