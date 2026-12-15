<?php

namespace App\Services;

use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use App\Models\CashRegister;
use App\Models\RegisterCashMovement;
use App\Models\RegisterSession;
use App\Models\RegisterSessionCorrection;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Opens, tracks and closes cashier shifts.
 *
 * Expected cash = opening float + cash received - cash refunded + cash in - cash out.
 *
 * @phpstan-type SessionSummary array{opening_float: string, cash_sales: string, cash_refunds: string, cash_in: string, cash_out: string, expected_cash: string, by_method: list<array{method: string, label: string, amount: string}>, sales_count: int}
 */
class RegisterSessionService
{
    public function currentFor(User $user): ?RegisterSession
    {
        return RegisterSession::query()->open()->where('opened_by', $user->id)->with('register.warehouse:id,name')->first();
    }

    /**
     * @throws ValidationException when the register or the user already has an open session
     */
    public function open(CashRegister $register, User $user, string|int|float $openingFloat): RegisterSession
    {
        if (! $register->is_active) {
            throw ValidationException::withMessages(['cash_register_id' => 'This register is inactive.']);
        }

        return DB::transaction(function () use ($register, $user, $openingFloat): RegisterSession {
            CashRegister::query()->whereKey($register->id)->lockForUpdate()->first();

            if (RegisterSession::query()->open()->where('cash_register_id', $register->id)->exists()) {
                throw ValidationException::withMessages(['cash_register_id' => 'This register already has an open session.']);
            }

            if (RegisterSession::query()->open()->where('opened_by', $user->id)->exists()) {
                throw ValidationException::withMessages(['cash_register_id' => 'You already have an open session on another register.']);
            }

            return RegisterSession::query()->create([
                'cash_register_id' => $register->id,
                'opened_by' => $user->id,
                'opening_float' => Money::fromCents(Money::toCents($openingFloat)),
                'opened_at' => now(),
            ]);
        });
    }

    public function addCashMovement(RegisterSession $session, CashMovementType $type, string|int|float $amount, string $reason, User $user): RegisterCashMovement
    {
        $this->ensureOpen($session);

        if ($type === CashMovementType::CashOut && Money::toCents($amount) > $this->expectedCashCents($session)) {
            throw ValidationException::withMessages(['amount' => 'There is not that much cash in the drawer.']);
        }

        return $session->cashMovements()->create([
            'type' => $type,
            'amount' => Money::fromCents(Money::toCents($amount)),
            'reason' => $reason,
            'user_id' => $user->id,
        ]);
    }

    /**
     * @param  array<string, int|string>  $breakdown  count of each bill/coin, keyed by denomination
     */
    public function close(RegisterSession $session, User $user, array $breakdown, ?string $notes = null): RegisterSession
    {
        $this->ensureOpen($session);

        ['counted' => $counted, 'breakdown' => $cleanBreakdown] = $this->countCash($breakdown);

        $expected = $this->expectedCashCents($session);

        $session->update([
            'closed_by' => $user->id,
            'closed_at' => now(),
            'expected_cash' => Money::fromCents($expected),
            'counted_cash' => Money::fromCents($counted),
            'variance' => Money::fromCents($counted - $expected),
            'cash_breakdown' => $cleanBreakdown,
            'closing_notes' => $notes,
        ]);

        return $session;
    }

    /**
     * Replace the cash count of a closed session (e.g. a miscounted bundle found later), keeping the old count.
     *
     * @param  array<string, int|string>  $breakdown  count of each bill/coin, keyed by denomination
     */
    public function correct(RegisterSession $session, User $user, array $breakdown, string $reason): RegisterSessionCorrection
    {
        if ($session->isOpen()) {
            throw ValidationException::withMessages(['session' => 'Close the session before correcting its count.']);
        }

        ['counted' => $counted, 'breakdown' => $cleanBreakdown] = $this->countCash($breakdown);
        $previous = Money::toCents((string) $session->counted_cash);

        if ($counted === $previous && $cleanBreakdown === $session->cash_breakdown) {
            throw ValidationException::withMessages(['breakdown' => 'The new count is the same as the current one.']);
        }

        return DB::transaction(function () use ($session, $user, $cleanBreakdown, $counted, $previous, $reason): RegisterSessionCorrection {
            $correction = $session->corrections()->create([
                'user_id' => $user->id,
                'previous_counted_cash' => Money::fromCents($previous),
                'counted_cash' => Money::fromCents($counted),
                'previous_breakdown' => $session->cash_breakdown,
                'cash_breakdown' => $cleanBreakdown,
                'reason' => $reason,
            ]);

            $session->update([
                'counted_cash' => Money::fromCents($counted),
                'variance' => Money::fromCents($counted - Money::toCents((string) $session->expected_cash)),
                'cash_breakdown' => $cleanBreakdown,
            ]);

            return $correction;
        });
    }

    /**
     * @return SessionSummary
     */
    public function summary(RegisterSession $session): array
    {
        $cashPayments = $session->payments()->where('method', PaymentMethod::Cash)->get(['amount']);
        $cashSales = $cashPayments->filter(fn ($payment): bool => (float) $payment->amount > 0)->sum(fn ($payment): int => Money::toCents($payment->amount));
        $cashRefunds = -$cashPayments->filter(fn ($payment): bool => (float) $payment->amount < 0)->sum(fn ($payment): int => Money::toCents($payment->amount));

        $movements = $session->cashMovements()->get(['type', 'amount']);
        $cashIn = $movements->where('type', CashMovementType::CashIn)->sum(fn ($movement): int => Money::toCents($movement->amount));
        $cashOut = $movements->where('type', CashMovementType::CashOut)->sum(fn ($movement): int => Money::toCents($movement->amount));

        $byMethod = DB::table('payments')
            ->where('register_session_id', $session->id)
            ->selectRaw('method, SUM(amount) as total')
            ->groupBy('method')
            ->get()
            ->map(fn (object $row): array => [
                'method' => (string) $row->method,
                'label' => PaymentMethod::from((string) $row->method)->label(),
                'amount' => Money::fromCents(Money::toCents($row->total)),
            ])
            ->all();

        $opening = Money::toCents($session->opening_float);

        return [
            'opening_float' => Money::fromCents($opening),
            'cash_sales' => Money::fromCents($cashSales),
            'cash_refunds' => Money::fromCents($cashRefunds),
            'cash_in' => Money::fromCents($cashIn),
            'cash_out' => Money::fromCents($cashOut),
            'expected_cash' => Money::fromCents($opening + $cashSales - $cashRefunds + $cashIn - $cashOut),
            'by_method' => array_values($byMethod),
            'sales_count' => $session->sales()->count(),
        ];
    }

    public function expectedCashCents(RegisterSession $session): int
    {
        return Money::toCents($this->summary($session)['expected_cash']);
    }

    /**
     * @param  array<string, int|string>  $breakdown
     * @return array{counted: int, breakdown: array<string, int>}
     */
    private function countCash(array $breakdown): array
    {
        $counted = 0;
        $cleanBreakdown = [];

        foreach (config('pulsar.denominations') as $denomination) {
            $key = (string) $denomination;
            $count = max(0, (int) ($breakdown[$key] ?? 0));
            $cleanBreakdown[$key] = $count;
            $counted += Money::toCents($denomination) * $count;
        }

        return ['counted' => $counted, 'breakdown' => $cleanBreakdown];
    }

    private function ensureOpen(RegisterSession $session): void
    {
        if (! $session->isOpen()) {
            throw ValidationException::withMessages(['session' => 'This register session is already closed.']);
        }
    }
}
