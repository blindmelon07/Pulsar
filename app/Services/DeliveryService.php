<?php

namespace App\Services;

use App\Enums\DeliveryStatus;
use App\Enums\TripStatus;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * Delivery receipts for sales: create, complete with proof of delivery, and return what was not delivered.
 *
 * The sale already took the stock out when it was invoiced, so undelivered goods come back through a sale return.
 *
 * @phpstan-type CompletionData array{failed: bool, failure_reason: string|null, received_by: string|null, items: array<int, string>, signature: string|null, photo: UploadedFile|null, latitude: string|null, longitude: string|null, notes: string|null}
 */
class DeliveryService
{
    public const PROOF_DISK = 'local';

    public function __construct(
        private DocumentNumber $numbers,
        private SaleService $sales,
    ) {}

    /**
     * Create a delivery for everything on the sale that has not been returned or already delivered.
     */
    public function createFromSale(Sale $sale, User $user, ?string $notes = null): Delivery
    {
        if ($sale->isVoided()) {
            throw ValidationException::withMessages(['sale' => 'A voided sale cannot be delivered.']);
        }

        if ($sale->customer_id === null) {
            throw ValidationException::withMessages(['sale' => 'Walk-in sales have no delivery address. Set a customer on the sale first.']);
        }

        if ($sale->deliveries()->get()->contains(fn (Delivery $delivery): bool => $delivery->status->isOpen())) {
            throw ValidationException::withMessages(['sale' => 'This sale already has a delivery in progress.']);
        }

        $delivered = DeliveryItem::query()
            ->whereIn('delivery_id', $sale->deliveries()->pluck('id'))
            ->selectRaw('sale_item_id, SUM(COALESCE(delivered_quantity, 0)) as delivered')
            ->groupBy('sale_item_id')
            ->toBase()
            ->pluck('delivered', 'sale_item_id');

        $lines = $sale->items()->get()
            ->map(fn (SaleItem $item): array => [
                'sale_item_id' => $item->id,
                'quantity' => round($item->returnableQuantity() - (float) ($delivered[$item->id] ?? 0), 3),
            ])
            ->filter(fn (array $line): bool => $line['quantity'] > 0)
            ->values();

        if ($lines->isEmpty()) {
            throw ValidationException::withMessages(['sale' => 'Everything on this sale has already been delivered or returned.']);
        }

        return DB::transaction(function () use ($sale, $user, $notes, $lines): Delivery {
            $delivery = $sale->deliveries()->create([
                'number' => $this->numbers->next('delivery'),
                'customer_id' => $sale->customer_id,
                'status' => DeliveryStatus::Pending,
                'notes' => $notes,
                'user_id' => $user->id,
            ]);

            foreach ($lines as $line) {
                $delivery->items()->create(['sale_item_id' => $line['sale_item_id'], 'quantity' => number_format($line['quantity'], 3, '.', '')]);
            }

            return $delivery;
        });
    }

    /**
     * Record the outcome at the customer's door. Deliveries on a trip return leftovers when the trip completes;
     * deliveries without a trip return them immediately.
     *
     * @param  CompletionData  $data
     */
    public function complete(Delivery $delivery, array $data, User $user): Delivery
    {
        if (! $delivery->status->isOpen()) {
            throw ValidationException::withMessages(['delivery' => 'This delivery has already been completed.']);
        }

        if ($delivery->trip !== null && $delivery->trip->status !== TripStatus::InProgress) {
            throw ValidationException::withMessages(['delivery' => 'Start the trip before completing its deliveries.']);
        }

        if ($data['failed'] && empty($data['failure_reason'])) {
            throw ValidationException::withMessages(['failure_reason' => 'Say why the delivery failed.']);
        }

        if (! $data['failed'] && (empty($data['received_by']) || empty($data['signature']))) {
            throw ValidationException::withMessages(['received_by' => 'Get the receiver\'s name and signature.']);
        }

        return DB::transaction(function () use ($delivery, $data, $user): Delivery {
            $deliveredAll = true;
            $deliveredAny = false;

            /** @var DeliveryItem $item */
            foreach ($delivery->items()->get() as $item) {
                $quantity = $data['failed'] ? 0.0 : round((float) ($data['items'][$item->id] ?? $item->quantity), 3);

                if ($quantity < 0 || $quantity > (float) $item->quantity) {
                    throw ValidationException::withMessages(["items.{$item->id}" => "Delivered quantity must be between 0 and {$item->quantity}."]);
                }

                $item->update(['delivered_quantity' => number_format($quantity, 3, '.', '')]);
                $deliveredAll = $deliveredAll && $quantity === (float) $item->quantity;
                $deliveredAny = $deliveredAny || $quantity > 0;
            }

            $status = match (true) {
                $data['failed'] || ! $deliveredAny => DeliveryStatus::Failed,
                $deliveredAll => DeliveryStatus::Delivered,
                default => DeliveryStatus::PartiallyDelivered,
            };

            $delivery->update([
                'status' => $status,
                'received_by' => $status === DeliveryStatus::Failed ? null : $data['received_by'],
                'signature_path' => $status === DeliveryStatus::Failed ? null : $this->storeSignature($delivery, $data['signature']),
                'photo_path' => $data['photo']?->store("deliveries/{$delivery->id}", self::PROOF_DISK),
                'latitude' => $data['latitude'],
                'longitude' => $data['longitude'],
                'delivered_at' => now(),
                'failure_reason' => $status === DeliveryStatus::Failed ? $data['failure_reason'] : null,
                'notes' => $data['notes'] ?? $delivery->notes,
            ]);

            if ($delivery->trip_id === null) {
                $this->returnUndelivered($delivery, $user);
            }

            return $delivery;
        });
    }

    /**
     * Put back into stock whatever the customer did not take, credited to their balance or refunded.
     */
    public function returnUndelivered(Delivery $delivery, User $user): void
    {
        $items = array_values($delivery->items()->get()
            ->filter(fn (DeliveryItem $item): bool => $item->undeliveredQuantity() > 0)
            ->map(fn (DeliveryItem $item): array => ['sale_item_id' => $item->sale_item_id, 'quantity' => $item->undeliveredQuantity()])
            ->all());

        $sale = $delivery->sale;

        if ($items !== [] && ! $sale->isVoided()) {
            $mode = $this->sales->refundModeFor($sale, $this->sales->returnValueCents($sale, $items));
            $reason = $delivery->status === DeliveryStatus::Failed
                ? "Failed delivery {$delivery->number}: {$delivery->failure_reason}"
                : "Not delivered on {$delivery->number}";
            $return = $this->sales->processReturn($sale, $items, $mode, $reason, $user, null);

            $delivery->update(['sale_return_id' => $return->id]);
        }

        $delivery->update([
            'returned_at' => now(),
            'status' => $delivery->status === DeliveryStatus::Failed ? DeliveryStatus::Returned : $delivery->status,
        ]);
    }

    /**
     * Save a signature drawn on screen (a PNG data URL).
     */
    private function storeSignature(Delivery $delivery, ?string $dataUrl): ?string
    {
        if ($dataUrl === null || ! preg_match('/^data:image\/png;base64,(?<data>[A-Za-z0-9+\/=]+)$/', $dataUrl, $matches)) {
            return null;
        }

        $path = "deliveries/{$delivery->id}/signature.png";
        Storage::disk(self::PROOF_DISK)->put($path, (string) base64_decode($matches['data'], true));

        return $path;
    }
}
