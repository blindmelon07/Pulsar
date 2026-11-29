<?php

namespace App\Http\Controllers;

use App\Enums\StockCountStatus;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\StockCountService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StockCountController extends Controller
{
    public function __construct(private StockCountService $counts) {}

    public function index(): Response
    {
        return Inertia::render('stock-counts/index', [
            'counts' => StockCount::query()
                ->with(['warehouse:id,name', 'user:id,name', 'reviewer:id,name'])
                ->withCount('items')
                ->latest('id')
                ->paginate(25)
                ->through(fn (StockCount $count): array => [
                    'id' => $count->id,
                    'number' => $count->number,
                    'warehouse' => $count->warehouse->name,
                    'items_count' => (int) $count->getAttribute('items_count'),
                    'status' => $count->status->value,
                    'status_label' => $count->status->label(),
                    'user' => $count->user->name,
                    'reviewer' => $count->reviewer?->name,
                    'created_at' => $count->created_at?->toIso8601String(),
                ]),
            'warehouses' => Warehouse::query()->where('is_active', true)->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'warehouse_id' => ['required', 'integer', Rule::exists('warehouses', 'id')->where('is_active', true)],
            'notes' => ['nullable', 'string', 'max:1000'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $count = $this->counts->start(Warehouse::query()->findOrFail($request->integer('warehouse_id')), [], $validated['notes'] ?? null, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Count {$count->number} started. System quantities are frozen as of now."]);

        return redirect()->route('stock-counts.show', $count);
    }

    public function show(Request $request, StockCount $stockCount): Response
    {
        /** @var User $user */
        $user = $request->user();
        $stockCount->load(['warehouse:id,name', 'user:id,name', 'reviewer:id,name', 'items.product:id,sku,name,unit_id,cost', 'items.product.unit:id,abbreviation']);
        $isReviewing = $stockCount->status !== StockCountStatus::Counting;

        return Inertia::render('stock-counts/show', [
            'count' => [
                'id' => $stockCount->id,
                'number' => $stockCount->number,
                'warehouse' => $stockCount->warehouse->name,
                'status' => $stockCount->status->value,
                'status_label' => $stockCount->status->label(),
                'user' => $stockCount->user->name,
                'reviewer' => $stockCount->reviewer?->name,
                'review_notes' => $stockCount->review_notes,
                'notes' => $stockCount->notes,
                'created_at' => $stockCount->created_at?->toIso8601String(),
            ],
            'items' => $stockCount->items->map(fn (StockCountItem $item): array => [
                'id' => $item->id,
                'sku' => $item->product->sku,
                'name' => $item->product->name,
                'unit' => $item->product->unit->abbreviation,
                // Counters do not see the system figure, so the count is blind until it is submitted.
                'system_quantity' => $isReviewing ? (float) $item->system_quantity : null,
                'counted_quantity' => $item->counted_quantity !== null ? (float) $item->counted_quantity : null,
                'variance' => $isReviewing ? $item->variance() : null,
                'variance_value' => $isReviewing ? round($item->variance() * (float) $item->product->cost, 2) : null,
            ]),
            'can' => [
                'count' => $stockCount->status === StockCountStatus::Counting,
                'review' => $stockCount->status === StockCountStatus::Submitted && $user->can('counts.approve'),
            ],
        ]);
    }

    public function update(Request $request, StockCount $stockCount): RedirectResponse
    {
        $validated = $request->validate(['counted' => ['required', 'array'], 'counted.*' => ['nullable', 'numeric', 'min:0', 'max:9999999']]);

        /** @var array<int, string|null> $counted */
        $counted = $validated['counted'];
        $this->counts->record($stockCount, $counted);

        if ($request->boolean('submit')) {
            $this->counts->submit($stockCount);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Count submitted for approval.']);
        } else {
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Counts saved.']);
        }

        return back();
    }

    public function approve(Request $request, StockCount $stockCount): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->counts->approve($stockCount, $user, $request->filled('review_notes') ? $request->string('review_notes')->value() : null);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Count approved. Variances posted to stock.']);

        return back();
    }

    public function reject(Request $request, StockCount $stockCount): RedirectResponse
    {
        $validated = $request->validate(['review_notes' => ['required', 'string', 'max:255']]);

        /** @var User $user */
        $user = $request->user();
        $this->counts->reject($stockCount, $user, $validated['review_notes']);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Count rejected. Start a new count to recount.']);

        return back();
    }
}
