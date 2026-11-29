<?php

namespace App\Http\Controllers;

use App\Enums\DeliveryStatus;
use App\Enums\TripStatus;
use App\Http\Requests\CompleteDeliveryRequest;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Sale;
use App\Models\User;
use App\Services\DeliveryService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DeliveryController extends Controller
{
    public function __construct(private DeliveryService $deliveries) {}

    public function index(Request $request): Response
    {
        $validated = $request->validate([
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::enum(DeliveryStatus::class)],
        ]);

        return Inertia::render('deliveries/index', [
            'deliveries' => Delivery::query()
                ->with(['customer:id,name', 'sale:id,number', 'trip:id,number'])
                ->when($validated['search'] ?? null, fn ($query, string $search) => $query->where(
                    fn ($query) => $query->where('number', 'like', "%{$search}%")
                        ->orWhereHas('sale', fn ($query) => $query->where('number', 'like', "%{$search}%"))
                        ->orWhereHas('customer', fn ($query) => $query->where('name', 'like', "%{$search}%")),
                ))
                ->when($validated['status'] ?? null, fn ($query, string $status) => $query->where('status', $status))
                ->latest('id')
                ->paginate(25)
                ->withQueryString()
                ->through(fn (Delivery $delivery): array => [
                    'id' => $delivery->id,
                    'number' => $delivery->number,
                    'customer' => $delivery->customer->name,
                    'sale_id' => $delivery->sale_id,
                    'sale' => $delivery->sale->number,
                    'trip_id' => $delivery->trip_id,
                    'trip' => $delivery->trip?->number,
                    'status' => $delivery->status->value,
                    'status_label' => $delivery->status->label(),
                    'delivered_at' => $delivery->delivered_at?->toIso8601String(),
                    'created_at' => $delivery->created_at?->toIso8601String(),
                ]),
            'filters' => ['search' => $validated['search'] ?? '', 'status' => $validated['status'] ?? null],
            'statuses' => DeliveryStatus::options(),
        ]);
    }

    public function store(Request $request, Sale $sale): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $delivery = $this->deliveries->createFromSale($sale, $user, $request->filled('notes') ? $request->string('notes')->value() : null);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Delivery {$delivery->number} created. Add it to a trip."]);

        return redirect()->route('deliveries.show', $delivery);
    }

    public function show(Delivery $delivery): Response
    {
        $delivery->load(['customer:id,code,name,address,phone', 'sale:id,number,amount_due,balance', 'trip:id,number,status', 'saleReturn:id,number,total', 'items.saleItem.product:id,sku,name']);

        return Inertia::render('deliveries/show', [
            'delivery' => [
                'id' => $delivery->id,
                'number' => $delivery->number,
                'status' => $delivery->status->value,
                'status_label' => $delivery->status->label(),
                'is_open' => $delivery->status->isOpen(),
                'can_complete' => $delivery->status->isOpen() && ($delivery->trip === null || $delivery->trip->status === TripStatus::InProgress),
                'customer' => $delivery->customer->only(['id', 'code', 'name', 'address', 'phone']),
                'sale' => $delivery->sale->only(['id', 'number', 'amount_due', 'balance']),
                'trip' => $delivery->trip?->only(['id', 'number']),
                'received_by' => $delivery->received_by,
                'has_signature' => $delivery->signature_path !== null,
                'has_photo' => $delivery->photo_path !== null,
                'latitude' => $delivery->latitude,
                'longitude' => $delivery->longitude,
                'delivered_at' => $delivery->delivered_at?->toIso8601String(),
                'failure_reason' => $delivery->failure_reason,
                'sale_return' => $delivery->saleReturn?->only(['id', 'number', 'total']),
                'returned_at' => $delivery->returned_at?->toIso8601String(),
                'notes' => $delivery->notes,
            ],
            'items' => $delivery->items->map(fn (DeliveryItem $item): array => [
                'id' => $item->id,
                'sku' => $item->saleItem->product->sku,
                'name' => $item->saleItem->product->name,
                'unit' => $item->saleItem->unit_name,
                'quantity' => (float) $item->quantity,
                'delivered_quantity' => $item->delivered_quantity !== null ? (float) $item->delivered_quantity : null,
            ]),
        ]);
    }

    public function complete(CompleteDeliveryRequest $request, Delivery $delivery): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $this->deliveries->complete($delivery, $request->completionData(), $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Delivery {$delivery->number}: {$delivery->status->label()}."]);

        return back();
    }

    /**
     * Stream the signature or photo taken as proof of delivery.
     */
    public function proof(Delivery $delivery, string $type): StreamedResponse
    {
        $path = match ($type) {
            'signature' => $delivery->signature_path,
            'photo' => $delivery->photo_path,
            default => null,
        };

        abort_if($path === null || ! Storage::disk(DeliveryService::PROOF_DISK)->exists($path), 404);

        return Storage::disk(DeliveryService::PROOF_DISK)->response($path);
    }
}
