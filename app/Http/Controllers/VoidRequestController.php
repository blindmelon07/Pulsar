<?php

namespace App\Http\Controllers;

use App\Enums\VoidRequestStatus;
use App\Models\Sale;
use App\Models\User;
use App\Models\VoidRequest;
use App\Services\SaleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Cashiers ask for a sale to be voided; a user with sales.void.approve decides.
 */
class VoidRequestController extends Controller
{
    public function __construct(private SaleService $sales) {}

    public function index(Request $request): Response
    {
        $status = $request->validate(['status' => ['nullable', Rule::enum(VoidRequestStatus::class)]])['status'] ?? VoidRequestStatus::Pending->value;

        return Inertia::render('void-requests/index', [
            'requests' => VoidRequest::query()
                ->where('status', $status)
                ->with(['sale:id,number,amount_due,sold_at,customer_id', 'sale.customer:id,name', 'requester:id,name', 'reviewer:id,name'])
                ->latest('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (VoidRequest $voidRequest): array => [
                    'id' => $voidRequest->id,
                    'sale_id' => $voidRequest->sale_id,
                    'sale_number' => $voidRequest->sale->number,
                    'sale_total' => $voidRequest->sale->amount_due,
                    'customer' => $voidRequest->sale->customer?->name,
                    'reason' => $voidRequest->reason,
                    'status' => $voidRequest->status->value,
                    'requested_by' => $voidRequest->requester->name,
                    'reviewed_by' => $voidRequest->reviewer?->name,
                    'review_notes' => $voidRequest->review_notes,
                    'created_at' => $voidRequest->created_at?->toIso8601String(),
                ]),
            'status' => $status,
            'statuses' => VoidRequestStatus::options(),
        ]);
    }

    public function store(Request $request, Sale $sale): RedirectResponse
    {
        $validated = $request->validate(['reason' => ['required', 'string', 'max:255']]);

        /** @var User $user */
        $user = $request->user();
        $this->sales->requestVoid($sale, $user, $validated['reason']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Void request sent for approval.']);

        return back();
    }

    public function approve(Request $request, VoidRequest $voidRequest): RedirectResponse
    {
        $validated = $request->validate(['review_notes' => ['nullable', 'string', 'max:255']]);

        /** @var User $user */
        $user = $request->user();
        $sale = $this->sales->approveVoid($voidRequest, $user, $validated['review_notes'] ?? null);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Sale {$sale->number} voided. Stock was returned and payments refunded."]);

        return back();
    }

    public function reject(Request $request, VoidRequest $voidRequest): RedirectResponse
    {
        $validated = $request->validate(['review_notes' => ['required', 'string', 'max:255']]);

        /** @var User $user */
        $user = $request->user();
        $this->sales->rejectVoid($voidRequest, $user, $validated['review_notes']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Void request rejected.']);

        return back();
    }
}
