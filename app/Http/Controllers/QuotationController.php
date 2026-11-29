<?php

namespace App\Http\Controllers;

use App\Enums\DiscountType;
use App\Enums\PaymentMethod;
use App\Enums\QuotationStatus;
use App\Http\Requests\PaymentRequest;
use App\Http\Requests\QuotationRequest;
use App\Models\Payment;
use App\Models\Quotation;
use App\Models\QuotationItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\QuotationService;
use App\Services\RegisterSessionService;
use App\Support\Money;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class QuotationController extends Controller
{
    public function __construct(private QuotationService $quotations) {}

    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(QuotationStatus::class)],
        ]);

        $filters = ['search' => $validated['search'] ?? '', 'status' => $validated['status'] ?? null];

        return Inertia::render('quotations/index', [
            'quotations' => Quotation::query()
                ->with(['customer:id,name', 'user:id,name'])
                ->withSum('payments as down_payment', 'amount')
                ->when($filters['search'], fn ($query, string $search) => $query->where(
                    fn ($query) => $query->where('number', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($query) => $query->where('name', 'like', "%{$search}%")),
                ))
                ->when($filters['status'], fn ($query, string $status) => $query->where('status', $status))
                ->latest('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (Quotation $quotation): array => [
                    'id' => $quotation->id,
                    'number' => $quotation->number,
                    'customer' => $quotation->customer->name,
                    'prepared_by' => $quotation->user->name,
                    'total' => $quotation->total,
                    'down_payment' => (float) $quotation->getAttribute('down_payment'),
                    'status' => $quotation->status->value,
                    'status_label' => $quotation->status->label(),
                    'valid_until' => $quotation->valid_until?->toDateString(),
                    'created_at' => $quotation->created_at?->toIso8601String(),
                ]),
            'filters' => $filters,
            'statuses' => QuotationStatus::options(),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('quotations/form', ['quotation' => null, 'discountTypes' => DiscountType::options()]);
    }

    public function store(QuotationRequest $request): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $quotation = $this->quotations->save(null, $request->quotationData(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Quotation {$quotation->number} saved and sent for approval."]);

        return redirect()->route('quotations.show', $quotation);
    }

    public function show(Request $request, Quotation $quotation): Response
    {
        /** @var User $user */
        $user = $request->user();
        $quotation->load(['customer', 'user:id,name', 'approver:id,name', 'sale:id,number', 'items.product:id,sku,name', 'payments.user:id,name']);
        $downPayment = $quotation->payments->sum(fn (Payment $payment): int => Money::toCents($payment->amount));

        return Inertia::render('quotations/show', [
            'quotation' => [
                ...$this->presentQuotation($quotation),
                'down_payment' => Money::fromCents($downPayment),
                'remaining' => Money::fromCents(Money::toCents($quotation->total) - $downPayment),
            ],
            'payments' => $quotation->payments->map(fn (Payment $payment): array => [
                'id' => $payment->id,
                'method' => $payment->method->label(),
                'amount' => $payment->amount,
                'reference' => $payment->reference,
                'user' => $payment->user->name,
                'paid_at' => $payment->paid_at->toIso8601String(),
            ]),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
            'paymentMethods' => PaymentMethod::options(),
            'can' => [
                'edit' => $user->can('quotations.manage') && $quotation->status->isEditable(),
                'approve' => $user->can('quotations.approve') && $quotation->status === QuotationStatus::Draft,
                'collect' => $user->can('sales.payments') && $quotation->status === QuotationStatus::Approved,
                'convert' => $user->can('pos.use') && $quotation->status === QuotationStatus::Approved,
            ],
        ]);
    }

    public function edit(Quotation $quotation): Response|RedirectResponse
    {
        if (! $quotation->status->isEditable()) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'This quotation can no longer be edited.']);

            return redirect()->route('quotations.show', $quotation);
        }

        $quotation->load(['customer', 'items.product:id,sku,name,price,unit_id', 'items.product.unit:id,abbreviation', 'items.product.units.unit:id,abbreviation']);

        return Inertia::render('quotations/form', [
            'quotation' => $this->presentQuotation($quotation),
            'discountTypes' => DiscountType::options(),
        ]);
    }

    public function update(QuotationRequest $request, Quotation $quotation): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->quotations->save($quotation, $request->quotationData(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Quotation updated and sent for approval.']);

        return redirect()->route('quotations.show', $quotation);
    }

    public function approve(Request $request, Quotation $quotation): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->quotations->approve($quotation, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Quotation approved.']);

        return back();
    }

    public function reject(Request $request, Quotation $quotation): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->quotations->reject($quotation, $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Quotation rejected. It can be edited and resubmitted.']);

        return back();
    }

    public function storePayment(PaymentRequest $request, Quotation $quotation, RegisterSessionService $sessions): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        $this->quotations->recordDownPayment(
            $quotation,
            PaymentMethod::from($request->string('method')->value()),
            $request->validated('amount'),
            $request->validated('reference'),
            $user,
            $sessions->currentFor($user),
        );

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Down payment recorded.']);

        return back();
    }

    public function convert(Request $request, Quotation $quotation): RedirectResponse
    {
        $validated = $request->validate(['warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)]]);

        /** @var User $user */
        $user = $request->user();
        $sale = $this->quotations->convert($quotation, $user, Warehouse::query()->findOrFail($request->integer('warehouse_id')));

        Inertia::flash('toast', ['type' => 'success', 'message' => "Quotation converted to sale {$sale->number}."]);

        return redirect()->route('sales.show', $sale);
    }

    /**
     * @return array<string, mixed>
     */
    private function presentQuotation(Quotation $quotation): array
    {
        return [
            'id' => $quotation->id,
            'number' => $quotation->number,
            'status' => $quotation->status->value,
            'status_label' => $quotation->status->label(),
            'customer' => $quotation->customer->only(['id', 'code', 'name', 'phone', 'address', 'payment_terms_days', 'credit_limit']),
            'prepared_by' => $quotation->relationLoaded('user') ? $quotation->user->name : null,
            'approved_by' => $quotation->relationLoaded('approver') ? $quotation->approver?->name : null,
            'approved_at' => $quotation->approved_at?->toIso8601String(),
            'sale' => $quotation->relationLoaded('sale') ? $quotation->sale?->only(['id', 'number']) : null,
            'valid_until' => $quotation->valid_until?->toDateString(),
            'subtotal' => $quotation->subtotal,
            'discount_total' => $quotation->discount_total,
            'order_discount_type' => $quotation->order_discount_type?->value,
            'order_discount_value' => $quotation->order_discount_value,
            'delivery_fee' => $quotation->delivery_fee,
            'total' => $quotation->total,
            'notes' => $quotation->notes,
            'created_at' => $quotation->created_at?->toIso8601String(),
            'items' => $quotation->items->map(fn (QuotationItem $item): array => [
                'id' => $item->id,
                'product_id' => $item->product_id,
                'product_unit_id' => $item->product_unit_id,
                'sku' => $item->product->sku,
                'name' => $item->product->name,
                'unit_name' => $item->unit_name,
                'quantity' => (float) $item->quantity,
                'unit_price' => $item->unit_price,
                'discount_type' => $item->discount_type?->value,
                'discount_value' => $item->discount_value,
                'discount_amount' => $item->discount_amount,
                'line_total' => $item->line_total,
                'product' => $item->product->relationLoaded('units') ? [
                    'id' => $item->product->id,
                    'sku' => $item->product->sku,
                    'name' => $item->product->name,
                    'price' => $item->product->price,
                    'unit' => $item->product->unit->abbreviation,
                    'units' => $item->product->units->map(fn ($unit): array => [
                        'id' => $unit->id,
                        'unit' => $unit->unit->abbreviation,
                        'conversion_factor' => (float) $unit->conversion_factor,
                        'price' => $unit->price,
                    ])->values(),
                ] : null,
            ])->values(),
        ];
    }
}
