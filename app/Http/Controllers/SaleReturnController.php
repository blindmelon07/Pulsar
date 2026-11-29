<?php

namespace App\Http\Controllers;

use App\Enums\RefundMode;
use App\Http\Requests\SaleReturnRequest;
use App\Models\Sale;
use App\Models\User;
use App\Services\RegisterSessionService;
use App\Services\SaleService;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class SaleReturnController extends Controller
{
    /**
     * Return items from a sale. A cash refund comes out of the user's open register session, if any.
     */
    public function store(SaleReturnRequest $request, Sale $sale, SaleService $sales, RegisterSessionService $sessions): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var list<array{sale_item_id: int, quantity: string}> $items */
        $items = $request->validated('items');

        $return = $sales->processReturn(
            $sale,
            $items,
            RefundMode::from($request->string('refund_mode')->value()),
            $request->string('reason')->value(),
            $user,
            $sessions->currentFor($user),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => "Return {$return->number} processed."]);

        return back();
    }
}
