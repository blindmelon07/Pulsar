<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Http\Requests\PosSaleRequest;
use App\Models\CashRegister;
use App\Models\User;
use App\Services\RegisterSessionService;
use App\Services\SaleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The cashier screen. Selling needs an open register session; without one the page offers to open it.
 */
class PosController extends Controller
{
    public function __construct(private RegisterSessionService $sessions) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $session = $this->sessions->currentFor($user);

        return Inertia::render('pos/index', [
            'session' => $session ? [
                'id' => $session->id,
                'register' => $session->register->name,
                'warehouse_id' => $session->register->warehouse_id,
                'warehouse' => $session->register->warehouse->name,
                'opened_at' => $session->opened_at->toIso8601String(),
            ] : null,
            'registers' => $session ? [] : CashRegister::query()
                ->where('is_active', true)
                ->whereDoesntHave('openSession')
                ->with('warehouse:id,name')
                ->orderBy('name')
                ->get()
                ->map(fn (CashRegister $register): array => [
                    'id' => $register->id,
                    'name' => $register->name,
                    'warehouse' => $register->warehouse->name,
                ]),
            'paymentMethods' => PaymentMethod::options(),
            'maxDiscountPercent' => (float) config('pulsar.pos.max_discount_percent'),
            'canOverrideDiscount' => $user->can('sales.discount.override'),
        ]);
    }

    public function store(PosSaleRequest $request, SaleService $sales): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $session = $this->sessions->currentFor($user);

        if ($session === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'Open a register session before selling.']);

            return back();
        }

        $sale = $sales->create($request->validated(), $user, $session->register->warehouse, $session);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Sale {$sale->number} completed."]);
        Inertia::flash('completedSale', [
            'id' => $sale->id,
            'number' => $sale->number,
            'total' => $sale->amount_due,
            'change' => $sale->change_given,
            'balance' => $sale->balance,
        ]);

        return back();
    }
}
