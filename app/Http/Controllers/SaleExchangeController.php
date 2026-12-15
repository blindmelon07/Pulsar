<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\RefundMode;
use App\Http\Requests\SaleExchangeRequest;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Services\RegisterSessionService;
use App\Services\SaleService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Exchanges: items come back from a sale and replacements go out as a new sale, settled in one step.
 * Cash in or out goes through the user's open register session, if any.
 */
class SaleExchangeController extends Controller
{
    public function __construct(private SaleService $sales) {}

    public function create(Request $request, Sale $sale): Response|RedirectResponse
    {
        if ($sale->isVoided()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => "Sale {$sale->number} has been voided."]);

            return redirect()->route('sales.show', $sale);
        }

        $sale->load(['customer:id,name', 'warehouse:id,name', 'items.product:id,sku,name']);

        return Inertia::render('sales/exchange', [
            'sale' => [
                'id' => $sale->id,
                'number' => $sale->number,
                'customer' => $sale->customer?->name,
                'warehouse_id' => $sale->warehouse_id,
                'warehouse' => $sale->warehouse->name,
                'balance' => $sale->balance,
            ],
            'items' => $sale->items
                ->filter(fn (SaleItem $item): bool => $item->returnableQuantity() > 0)
                ->values()
                ->map(fn (SaleItem $item): array => [
                    'id' => $item->id,
                    'name' => $item->product->name,
                    'sku' => $item->product->sku,
                    'unit_name' => $item->unit_name,
                    'returnable_quantity' => $item->returnableQuantity(),
                    'refund_per_unit' => Money::fromCents((int) round(
                        $this->sales->returnValueCents($sale, [['sale_item_id' => $item->id, 'quantity' => $item->returnableQuantity()]]) / $item->returnableQuantity(),
                    )),
                ]),
            'paymentMethods' => PaymentMethod::options(),
            'refundModes' => array_map(
                fn (RefundMode $mode): array => ['value' => $mode->value, 'label' => $mode->label()],
                [RefundMode::Cash, RefundMode::GCash, RefundMode::BankTransfer],
            ),
            'maxDiscountPercent' => (float) config('pulsar.pos.max_discount_percent'),
            'canOverrideDiscount' => $request->user()?->can('sales.discount.override') === true,
        ]);
    }

    public function store(SaleExchangeRequest $request, Sale $sale, RegisterSessionService $sessions): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $return = $this->sales->exchange(
            $sale,
            $request->returnItems(),
            $request->replacementSale(),
            RefundMode::from($request->string('refund_mode')->value()),
            $request->string('reason')->value(),
            $user,
            $sessions->currentFor($user),
        );

        /** @var Sale $newSale */
        $newSale = $return->exchangeSale;
        Inertia::flash('toast', ['type' => 'success', 'message' => "Exchange done: return {$return->number}, new sale {$newSale->number}."]);

        return redirect()->route('sales.show', $newSale);
    }
}
