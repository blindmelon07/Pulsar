<?php

namespace App\Http\Controllers;

use App\Enums\VoidRequestStatus;
use App\Models\DateChangeRequest;
use App\Models\Sale;
use App\Models\User;
use App\Services\SaleDateChangeService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Staff ask for a sale to be moved to another date; a user with sales.date.approve decides.
 */
class DateChangeRequestController extends Controller
{
    public function __construct(private SaleDateChangeService $dateChanges) {}

    public function index(Request $request): Response
    {
        $status = $request->validate(['status' => ['nullable', Rule::enum(VoidRequestStatus::class)]])['status'] ?? VoidRequestStatus::Pending->value;

        return Inertia::render('date-change-requests/index', [
            'requests' => DateChangeRequest::query()
                ->where('status', $status)
                ->with(['sale:id,number,amount_due,sold_at,customer_id', 'sale.customer:id,name', 'requester:id,name', 'reviewer:id,name'])
                ->latest('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (DateChangeRequest $dateChange): array => [
                    'id' => $dateChange->id,
                    'sale_id' => $dateChange->sale_id,
                    'sale_number' => $dateChange->sale->number,
                    'sale_total' => $dateChange->sale->amount_due,
                    'customer' => $dateChange->sale->customer?->name,
                    'current_sold_at' => $dateChange->current_sold_at->toIso8601String(),
                    'requested_date' => $dateChange->requested_date->toDateString(),
                    'reason' => $dateChange->reason,
                    'status' => $dateChange->status->value,
                    'requested_by' => $dateChange->requester->name,
                    'reviewed_by' => $dateChange->reviewer?->name,
                    'review_notes' => $dateChange->review_notes,
                    'created_at' => $dateChange->created_at?->toIso8601String(),
                ]),
            'status' => $status,
            'statuses' => VoidRequestStatus::options(),
        ]);
    }

    public function store(Request $request, Sale $sale): RedirectResponse
    {
        $validated = $request->validate([
            'requested_date' => ['required', 'date_format:Y-m-d'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $this->dateChanges->request($sale, $user, $validated['requested_date'], $validated['reason']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Date change sent for approval.']);

        return back();
    }

    public function approve(Request $request, DateChangeRequest $dateChangeRequest): RedirectResponse
    {
        $validated = $request->validate(['review_notes' => ['nullable', 'string', 'max:255']]);

        /** @var User $user */
        $user = $request->user();
        $sale = $this->dateChanges->approve($dateChangeRequest, $user, $validated['review_notes'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Sale {$sale->number} moved to {$sale->sold_at->toFormattedDateString()}."]);

        return back();
    }

    public function reject(Request $request, DateChangeRequest $dateChangeRequest): RedirectResponse
    {
        $validated = $request->validate(['review_notes' => ['required', 'string', 'max:255']]);

        /** @var User $user */
        $user = $request->user();
        $this->dateChanges->reject($dateChangeRequest, $user, $validated['review_notes']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Date change rejected.']);

        return back();
    }
}
