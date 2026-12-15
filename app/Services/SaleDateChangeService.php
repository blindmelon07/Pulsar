<?php

namespace App\Services;

use App\Enums\VoidRequestStatus;
use App\Models\DateChangeRequest;
use App\Models\Sale;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moving a sale to another date needs approval. Approving keeps the time of day and shifts the due date by the
 * same number of days; payments, stock movements and the register session keep their real dates.
 */
class SaleDateChangeService
{
    public function request(Sale $sale, User $user, string $requestedDate, string $reason): DateChangeRequest
    {
        if ($sale->isVoided()) {
            throw ValidationException::withMessages(['requested_date' => "Sale {$sale->number} has been voided."]);
        }

        $date = CarbonImmutable::parse($requestedDate)->startOfDay();

        if ($date->isSameDay($sale->sold_at)) {
            throw ValidationException::withMessages(['requested_date' => 'Choose a date different from the current sale date.']);
        }

        if ($date->isAfter(CarbonImmutable::today())) {
            throw ValidationException::withMessages(['requested_date' => 'A sale cannot be moved to a future date.']);
        }

        if ($sale->dateChangeRequests()->where('status', VoidRequestStatus::Pending)->exists()) {
            throw ValidationException::withMessages(['requested_date' => 'A date change for this sale is already waiting for approval.']);
        }

        return $sale->dateChangeRequests()->create([
            'requested_by' => $user->id,
            'current_sold_at' => $sale->sold_at,
            'requested_date' => $date->toDateString(),
            'reason' => $reason,
            'status' => VoidRequestStatus::Pending,
        ]);
    }

    public function approve(DateChangeRequest $request, User $approver, ?string $notes = null): Sale
    {
        $this->ensurePending($request);
        $sale = $request->sale;

        if ($sale->isVoided()) {
            throw ValidationException::withMessages(['request' => "Sale {$sale->number} has been voided."]);
        }

        return DB::transaction(function () use ($request, $approver, $notes, $sale): Sale {
            $soldAt = CarbonImmutable::parse($sale->sold_at);
            $newSoldAt = CarbonImmutable::parse($request->requested_date)->setTime($soldAt->hour, $soldAt->minute, $soldAt->second);
            $dayShift = (int) $soldAt->startOfDay()->diffInDays($newSoldAt->startOfDay(), false);

            $sale->update([
                'sold_at' => $newSoldAt,
                'due_date' => $sale->due_date === null ? null : CarbonImmutable::parse($sale->due_date)->addDays($dayShift)->toDateString(),
            ]);

            $request->update([
                'status' => VoidRequestStatus::Approved,
                'reviewed_by' => $approver->id,
                'reviewed_at' => now(),
                'review_notes' => $notes,
            ]);

            return $sale;
        });
    }

    public function reject(DateChangeRequest $request, User $reviewer, string $notes): DateChangeRequest
    {
        $this->ensurePending($request);

        $request->update([
            'status' => VoidRequestStatus::Rejected,
            'reviewed_by' => $reviewer->id,
            'reviewed_at' => now(),
            'review_notes' => $notes,
        ]);

        return $request;
    }

    private function ensurePending(DateChangeRequest $request): void
    {
        if ($request->status !== VoidRequestStatus::Pending) {
            throw ValidationException::withMessages(['request' => 'This date change request has already been reviewed.']);
        }
    }
}
