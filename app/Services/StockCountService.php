<?php

namespace App\Services;

use App\Enums\StockCountStatus;
use App\Enums\StockMovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\Product;
use App\Models\StockCount;
use App\Models\StockCountItem;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cycle counts: start (freeze system quantities) → count → submit → approve (post variances) or reject.
 */
class StockCountService
{
    public function __construct(
        private DocumentNumber $numbers,
        private StockLedger $ledger,
    ) {}

    /**
     * Start a count for the given products, or every product with a stock record in the warehouse.
     *
     * @param  list<int>  $productIds
     */
    public function start(Warehouse $warehouse, array $productIds, ?string $notes, User $user): StockCount
    {
        if (StockCount::query()->where('warehouse_id', $warehouse->id)->whereIn('status', [StockCountStatus::Counting, StockCountStatus::Submitted])->exists()) {
            throw ValidationException::withMessages(['warehouse_id' => "{$warehouse->name} already has a count in progress."]);
        }

        $productIds = $productIds !== []
            ? $productIds
            : WarehouseStock::query()->where('warehouse_id', $warehouse->id)->pluck('product_id')->all();

        if ($productIds === []) {
            throw ValidationException::withMessages(['product_ids' => 'There is nothing to count in this warehouse yet.']);
        }

        return DB::transaction(function () use ($warehouse, $productIds, $notes, $user): StockCount {
            $count = StockCount::query()->create([
                'number' => $this->numbers->next('stock_count'),
                'warehouse_id' => $warehouse->id,
                'status' => StockCountStatus::Counting,
                'user_id' => $user->id,
                'notes' => $notes,
            ]);

            $onHand = WarehouseStock::query()->where('warehouse_id', $warehouse->id)->pluck('quantity', 'product_id');

            foreach (Product::query()->whereIn('id', $productIds)->orderBy('name')->pluck('id') as $productId) {
                $count->items()->create(['product_id' => $productId, 'system_quantity' => $onHand[$productId] ?? 0]);
            }

            return $count;
        });
    }

    /**
     * @param  array<int, string|int|float|null>  $counted  counted base quantity keyed by count item id
     */
    public function record(StockCount $count, array $counted): StockCount
    {
        if ($count->status !== StockCountStatus::Counting) {
            throw ValidationException::withMessages(['count' => 'This count has been submitted and can no longer change.']);
        }

        DB::transaction(function () use ($count, $counted): void {
            foreach ($count->items()->get() as $item) {
                if (array_key_exists($item->id, $counted)) {
                    $value = $counted[$item->id];
                    $item->update(['counted_quantity' => $value === null || $value === '' ? null : number_format((float) $value, 3, '.', '')]);
                }
            }
        });

        return $count;
    }

    public function submit(StockCount $count): StockCount
    {
        if ($count->status !== StockCountStatus::Counting) {
            throw ValidationException::withMessages(['count' => 'This count has already been submitted.']);
        }

        if ($count->items()->whereNull('counted_quantity')->exists()) {
            throw ValidationException::withMessages(['count' => 'Enter a counted quantity for every item before submitting (0 if none were found).']);
        }

        $count->update(['status' => StockCountStatus::Submitted, 'submitted_at' => now()]);

        return $count;
    }

    /**
     * Post every non-zero variance to the stock ledger.
     */
    public function approve(StockCount $count, User $reviewer, ?string $notes): StockCount
    {
        $this->ensureSubmitted($count);

        return DB::transaction(function () use ($count, $reviewer, $notes): StockCount {
            /** @var StockCountItem $item */
            foreach ($count->items()->with('product')->get() as $item) {
                $variance = $item->variance();

                if ($variance === 0.0) {
                    continue;
                }

                try {
                    $this->ledger->record($count->warehouse, $item->product, StockMovementType::CountVariance, $variance, "Cycle count {$count->number}", $reviewer, $count);
                } catch (InsufficientStockException $exception) {
                    throw ValidationException::withMessages(['count' => "{$item->product->name}: stock has moved since the count started and the shortage is now larger than what is on hand. Start a new count."]);
                }
            }

            $count->update(['status' => StockCountStatus::Approved, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_notes' => $notes]);

            return $count;
        });
    }

    public function reject(StockCount $count, User $reviewer, string $notes): StockCount
    {
        $this->ensureSubmitted($count);

        $count->update(['status' => StockCountStatus::Rejected, 'reviewed_by' => $reviewer->id, 'reviewed_at' => now(), 'review_notes' => $notes]);

        return $count;
    }

    private function ensureSubmitted(StockCount $count): void
    {
        if ($count->status !== StockCountStatus::Submitted) {
            throw ValidationException::withMessages(['count' => 'Only submitted counts can be reviewed.']);
        }
    }
}
