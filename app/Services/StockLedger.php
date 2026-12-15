<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Exceptions\InsufficientStockException;
use App\Models\Product;
use App\Models\StockMovement;
use App\Models\User;
use App\Models\Warehouse;
use App\Models\WarehouseStock;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * The single entry point for changing on-hand stock. Every change writes a ledger line with the running balance.
 */
class StockLedger
{
    /**
     * Quantities have three decimals; arithmetic is done in whole thousandths to stay exact.
     */
    private const SCALE = 3;

    private const UNITS_PER_WHOLE = 1000;

    /**
     * Record a stock movement and update the warehouse balance.
     *
     * For typed movements pass a positive quantity; the direction comes from the type.
     * For CountVariance pass the signed difference (counted minus on hand).
     *
     * @param  bool  $allowNegative  for goods that already left (e.g. offline sales synced later): record even below zero
     *
     * @throws InsufficientStockException when the movement would take the balance below zero
     */
    public function record(
        Warehouse $warehouse,
        Product $product,
        StockMovementType $type,
        string|int|float $quantity,
        ?string $notes = null,
        ?User $user = null,
        ?Model $reference = null,
        string|int|float|null $unitCost = null,
        bool $allowNegative = false,
    ): StockMovement {
        $delta = $this->signedQuantity($type, $this->toThousandths($quantity));

        return DB::transaction(function () use ($warehouse, $product, $type, $delta, $notes, $user, $reference, $unitCost, $allowNegative): StockMovement {
            WarehouseStock::query()->firstOrCreate(
                ['warehouse_id' => $warehouse->id, 'product_id' => $product->id],
                ['quantity' => 0],
            );

            /** @var WarehouseStock $stock */
            $stock = WarehouseStock::query()
                ->where('warehouse_id', $warehouse->id)
                ->where('product_id', $product->id)
                ->lockForUpdate()
                ->firstOrFail();

            $current = $this->toThousandths($stock->quantity);
            $balance = $current + $delta;

            if ($balance < 0 && ! $allowNegative) {
                throw InsufficientStockException::for($product->name, $this->format($current), $this->format(abs($delta)));
            }

            $stock->update(['quantity' => $this->format($balance)]);

            return StockMovement::query()->create([
                'warehouse_id' => $warehouse->id,
                'product_id' => $product->id,
                'type' => $type,
                'quantity' => $this->format($delta),
                'balance_after' => $this->format($balance),
                'unit_cost' => $unitCost,
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
                'notes' => $notes,
                'user_id' => $user?->id,
            ]);
        });
    }

    /**
     * Current on-hand quantity of a product in a warehouse.
     */
    public function onHand(Warehouse $warehouse, Product $product): string
    {
        $quantity = WarehouseStock::query()
            ->where('warehouse_id', $warehouse->id)
            ->where('product_id', $product->id)
            ->value('quantity');

        return $this->format($this->toThousandths($quantity ?? 0));
    }

    private function signedQuantity(StockMovementType $type, int $quantity): int
    {
        $isInbound = $type->isInbound();

        if ($isInbound === null) {
            if ($quantity === 0) {
                throw new InvalidArgumentException('A count variance cannot be zero.');
            }

            return $quantity;
        }

        if ($quantity <= 0) {
            throw new InvalidArgumentException('Quantity must be greater than zero.');
        }

        return $isInbound ? $quantity : -$quantity;
    }

    private function toThousandths(string|int|float $quantity): int
    {
        return (int) round((float) $quantity * self::UNITS_PER_WHOLE);
    }

    private function format(int $thousandths): string
    {
        return number_format($thousandths / self::UNITS_PER_WHOLE, self::SCALE, '.', '');
    }
}
