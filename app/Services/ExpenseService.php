<?php

namespace App\Services;

use App\Enums\CashMovementType;
use App\Enums\PaymentMethod;
use App\Models\Expense;
use App\Models\RegisterCashMovement;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Records expenses. A cash expense can be paid from the user's open register drawer,
 * in which case a cash-out movement is created so the drawer's expected cash stays right.
 *
 * @phpstan-type ExpenseData array{expense_category_id: int, expense_date: string, payee: string|null, description: string, amount: string, method: string, reference: string|null, from_register: bool}
 */
class ExpenseService
{
    public function __construct(
        private DocumentNumber $numbers,
        private RegisterSessionService $sessions,
    ) {}

    /**
     * @param  ExpenseData  $data
     */
    public function create(array $data, User $user): Expense
    {
        return DB::transaction(function () use ($data, $user): Expense {
            $expense = Expense::query()->create([
                ...$this->attributes($data),
                'number' => $this->numbers->next('expense'),
                'user_id' => $user->id,
            ]);

            if ($data['from_register']) {
                $expense->update(['register_cash_movement_id' => $this->drawerCashOut($expense->number, $data, $user)->id]);
            }

            return $expense;
        });
    }

    /**
     * @param  ExpenseData  $data
     */
    public function update(Expense $expense, array $data): Expense
    {
        $movement = $expense->cashMovement;

        if ($movement !== null) {
            $changesMoney = Money::toCents($data['amount']) !== Money::toCents($expense->amount) || $data['method'] !== $expense->method->value;

            if ($changesMoney && ! $movement->session->isOpen()) {
                throw ValidationException::withMessages(['amount' => 'This expense was paid from a register session that is now closed, so its amount and method can no longer change.']);
            }

            if ($data['method'] !== PaymentMethod::Cash->value) {
                throw ValidationException::withMessages(['method' => 'An expense paid from the register drawer must stay a cash expense.']);
            }
        }

        return DB::transaction(function () use ($expense, $data, $movement): Expense {
            $movement?->update(['amount' => Money::fromCents(Money::toCents($data['amount'])), 'reason' => $this->movementReason($expense->number, $data['description'])]);
            $expense->update($this->attributes($data));

            return $expense;
        });
    }

    public function delete(Expense $expense): void
    {
        $movement = $expense->cashMovement;

        if ($movement !== null && ! $movement->session->isOpen()) {
            throw ValidationException::withMessages(['expense' => 'This expense was paid from a register session that is now closed and cannot be deleted.']);
        }

        DB::transaction(function () use ($expense, $movement): void {
            $expense->delete();
            $movement?->delete();
        });
    }

    /**
     * @param  ExpenseData  $data
     */
    private function drawerCashOut(string $number, array $data, User $user): RegisterCashMovement
    {
        if ($data['method'] !== PaymentMethod::Cash->value) {
            throw ValidationException::withMessages(['from_register' => 'Only cash expenses can be paid from the register drawer.']);
        }

        $session = $this->sessions->currentFor($user);

        if ($session === null) {
            throw ValidationException::withMessages(['from_register' => 'You have no open register session to pay this from.']);
        }

        return $this->sessions->addCashMovement($session, CashMovementType::CashOut, $data['amount'], $this->movementReason($number, $data['description']), $user);
    }

    private function movementReason(string $reference, string $description): string
    {
        return mb_substr("Expense {$reference}: {$description}", 0, 255);
    }

    /**
     * @param  ExpenseData  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'expense_category_id' => $data['expense_category_id'],
            'expense_date' => $data['expense_date'],
            'payee' => $data['payee'],
            'description' => $data['description'],
            'amount' => Money::fromCents(Money::toCents($data['amount'])),
            'method' => PaymentMethod::from($data['method']),
            'reference' => $data['reference'],
        ];
    }
}
