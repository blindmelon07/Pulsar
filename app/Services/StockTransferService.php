<?php

namespace App\Services;

use App\Enums\StockMovementType;
use App\Enums\TransferStatus;
use App\Exceptions\InsufficientStockException;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Draft → dispatched (stock leaves the source, now in transit) → received (stock arrives at the destination).
 * Anything not received is recorded as lost in transit.
 *
 * @phpstan-type TransferData array{from_warehouse_id: int, to_warehouse_id: int, notes: string|null, items: list<array{product_id: int, quantity: string}>}
 */
class StockTransferService
{
    public function __construct(
        private DocumentNumber $numbers,
        private StockLedger $ledger,
    ) {}

    /**
     * @param  TransferData  $data
     */
    public function save(?StockTransfer $transfer, array $data, User $user): StockTransfer
    {
        if ($transfer !== null && $transfer->status !== TransferStatus::Draft) {
            throw ValidationException::withMessages(['transfer' => 'Only draft transfers can be edited.']);
        }

        if ($data['from_warehouse_id'] === $data['to_warehouse_id']) {
            throw ValidationException::withMessages(['to_warehouse_id' => 'Choose a different destination warehouse.']);
        }

        return DB::transaction(function () use ($transfer, $data, $user): StockTransfer {
            $attributes = [
                'from_warehouse_id' => $data['from_warehouse_id'],
                'to_warehouse_id' => $data['to_warehouse_id'],
                'notes' => $data['notes'],
            ];

            if ($transfer === null) {
                $transfer = StockTransfer::query()->create([
                    ...$attributes,
                    'number' => $this->numbers->next('stock_transfer'),
                    'status' => TransferStatus::Draft,
                    'user_id' => $user->id,
                ]);
            } else {
                $transfer->update($attributes);
                $transfer->items()->delete();
            }

            foreach ($data['items'] as $item) {
                $transfer->items()->create(['product_id' => $item['product_id'], 'quantity' => number_format((float) $item['quantity'], 3, '.', '')]);
            }

            return $transfer;
        });
    }

    public function dispatch(StockTransfer $transfer, User $user): StockTransfer
    {
        if ($transfer->status !== TransferStatus::Draft) {
            throw ValidationException::withMessages(['transfer' => 'This transfer has already been dispatched.']);
        }

        return DB::transaction(function () use ($transfer, $user): StockTransfer {
            foreach ($transfer->items()->with('product')->get() as $index => $item) {
                try {
                    $this->ledger->record($transfer->fromWarehouse, $item->product, StockMovementType::TransferOut, $item->quantity, "Transfer {$transfer->number} to {$transfer->toWarehouse->name}", $user, $transfer);
                } catch (InsufficientStockException $exception) {
                    throw ValidationException::withMessages(["items.{$index}" => $exception->getMessage()]);
                }
            }

            $transfer->update(['status' => TransferStatus::InTransit, 'dispatched_at' => now(), 'dispatched_by' => $user->id]);

            return $transfer;
        });
    }

    /**
     * @param  array<int, string|int|float>  $receivedQuantities  received base quantity keyed by transfer item id; missing items count as fully received
     */
    public function receive(StockTransfer $transfer, array $receivedQuantities, User $user): StockTransfer
    {
        if ($transfer->status !== TransferStatus::InTransit) {
            throw ValidationException::withMessages(['transfer' => 'Only transfers in transit can be received.']);
        }

        return DB::transaction(function () use ($transfer, $receivedQuantities, $user): StockTransfer {
            /** @var StockTransferItem $item */
            foreach ($transfer->items()->with('product')->get() as $item) {
                $received = round((float) ($receivedQuantities[$item->id] ?? $item->quantity), 3);

                if ($received < 0 || $received > (float) $item->quantity) {
                    throw ValidationException::withMessages(["received.{$item->id}" => "Received quantity of {$item->product->name} must be between 0 and {$item->quantity}."]);
                }

                $item->update(['received_quantity' => number_format($received, 3, '.', '')]);

                if ($received > 0) {
                    $this->ledger->record($transfer->toWarehouse, $item->product, StockMovementType::TransferIn, $received, "Transfer {$transfer->number} from {$transfer->fromWarehouse->name}", $user, $transfer);
                }
            }

            $transfer->update(['status' => TransferStatus::Received, 'received_at' => now(), 'received_by' => $user->id]);

            return $transfer;
        });
    }

    public function cancel(StockTransfer $transfer): StockTransfer
    {
        if ($transfer->status !== TransferStatus::Draft) {
            throw ValidationException::withMessages(['transfer' => 'Only draft transfers can be cancelled. Receive a dispatched transfer at its destination instead.']);
        }

        $transfer->update(['status' => TransferStatus::Cancelled]);

        return $transfer;
    }
}
