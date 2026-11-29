<?php

namespace App\Http\Controllers;

use App\Enums\ChequeStatus;
use App\Models\Cheque;
use App\Models\Sale;
use App\Services\CollectionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Customer cheques collected in the field: on hand (including post-dated), deposited, cleared or bounced.
 */
class ChequeController extends Controller
{
    public function __construct(private CollectionService $collections) {}

    public function index(Request $request): Response
    {
        $status = $request->validate(['status' => ['nullable', Rule::enum(ChequeStatus::class)]])['status'] ?? null;

        return Inertia::render('cheques/index', [
            'cheques' => Cheque::query()
                ->with(['customer:id,name', 'receiver:id,name', 'payments' => fn ($query) => $query->where('amount', '>', 0)->with('payable')])
                ->when($status, fn ($query, string $status) => $query->where('status', $status))
                ->orderByRaw("CASE WHEN status = 'pending' THEN 0 ELSE 1 END")
                ->orderBy('cheque_date')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (Cheque $cheque): array => [
                    'id' => $cheque->id,
                    'customer' => $cheque->customer->name,
                    'bank' => $cheque->bank,
                    'cheque_number' => $cheque->cheque_number,
                    'cheque_date' => $cheque->cheque_date->toDateString(),
                    'is_post_dated' => $cheque->isPostDated(),
                    'amount' => $cheque->amount,
                    'status' => $cheque->status->value,
                    'status_label' => $cheque->status->label(),
                    'received_by' => $cheque->receiver->name,
                    'invoices' => $cheque->payments->map(fn ($payment): string => $payment->payable instanceof Sale ? $payment->payable->number : '')->filter()->values(),
                    'notes' => $cheque->notes,
                ]),
            'status' => $status,
            'statuses' => ChequeStatus::options(),
            'totals' => [
                'on_hand' => (float) Cheque::query()->where('status', ChequeStatus::Pending)->sum('amount'),
                'post_dated' => (float) Cheque::query()->where('status', ChequeStatus::Pending)->whereDate('cheque_date', '>', today())->sum('amount'),
                'deposited' => (float) Cheque::query()->where('status', ChequeStatus::Deposited)->sum('amount'),
            ],
        ]);
    }

    public function deposit(Cheque $cheque): RedirectResponse
    {
        $this->collections->depositCheque($cheque);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Cheque #{$cheque->cheque_number} marked deposited."]);

        return back();
    }

    public function clear(Cheque $cheque): RedirectResponse
    {
        $this->collections->clearCheque($cheque);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Cheque #{$cheque->cheque_number} cleared."]);

        return back();
    }

    public function bounce(Request $request, Cheque $cheque): RedirectResponse
    {
        $validated = $request->validate(['notes' => ['required', 'string', 'max:255']]);
        $this->collections->bounceCheque($cheque, $validated['notes']);
        Inertia::flash('toast', ['type' => 'error', 'message' => "Cheque #{$cheque->cheque_number} bounced. The customer's invoices are open again."]);

        return back();
    }
}
