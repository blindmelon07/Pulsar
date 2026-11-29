<?php

namespace App\Http\Controllers;

use App\Enums\PaymentMethod;
use App\Enums\TripStatus;
use App\Http\Requests\CompleteDeliveryRequest;
use App\Http\Requests\FieldCollectionRequest;
use App\Http\Requests\PosSaleRequest;
use App\Models\Agent;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\DeliveryItem;
use App\Models\Sale;
use App\Models\Trip;
use App\Models\TripStop;
use App\Models\User;
use App\Services\CollectionService;
use App\Services\DeliveryService;
use App\Services\RemittanceService;
use App\Services\SaleService;
use App\Services\TripService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The mobile field app for agents: today's trips and stops, deliveries, collections and van sales.
 * Every action is limited to the signed-in user's agent profile and the trips they are crew on.
 */
class FieldController extends Controller
{
    public function home(Request $request, RemittanceService $remittances): Response
    {
        $agent = $this->agent($request);

        return Inertia::render('field/home', [
            'agent' => [
                'code' => $agent->code,
                'name' => $agent->user->name,
                'types' => $agent->typeLabels(),
                'has_van' => $agent->van_warehouse_id !== null,
            ],
            'trips' => Trip::query()
                ->crewedBy($agent)
                ->whereIn('status', [TripStatus::Planned, TripStatus::Picked, TripStatus::Loaded, TripStatus::InProgress])
                ->whereDate('trip_date', '<=', today())
                ->with(['route:id,code,name', 'vehicle:id,plate_number'])
                ->withCount(['stops', 'deliveries'])
                ->orderBy('trip_date')
                ->get()
                ->map(fn (Trip $trip): array => [
                    'id' => $trip->id,
                    'number' => $trip->number,
                    'trip_date' => $trip->trip_date->toDateString(),
                    'route' => $trip->route ? "{$trip->route->code} {$trip->route->name}" : null,
                    'vehicle' => $trip->vehicle?->plate_number,
                    'status' => $trip->status->value,
                    'status_label' => $trip->status->label(),
                    'stops_count' => (int) $trip->getAttribute('stops_count'),
                    'deliveries_count' => (int) $trip->getAttribute('deliveries_count'),
                ]),
            'pending' => $remittances->pending($agent),
        ]);
    }

    public function trip(Request $request, Trip $trip): Response
    {
        $agent = $this->agent($request);
        $this->ensureCrew($agent, $trip);
        $trip->load(['stops.customer:id,code,name,address,phone,latitude,longitude', 'deliveries.items', 'vehicle:id,plate_number']);
        $deliveriesByCustomer = $trip->deliveries->groupBy('customer_id');
        $balances = Sale::query()->outstanding()->whereIn('customer_id', $trip->stops->pluck('customer_id'))
            ->selectRaw('customer_id, SUM(balance) as balance')->groupBy('customer_id')->toBase()->pluck('balance', 'customer_id');

        return Inertia::render('field/trip', [
            'trip' => [
                'id' => $trip->id,
                'number' => $trip->number,
                'status' => $trip->status->value,
                'status_label' => $trip->status->label(),
                'vehicle' => $trip->vehicle?->plate_number,
                'is_on_road' => $trip->status === TripStatus::InProgress,
            ],
            'stops' => $trip->stops->map(fn (TripStop $stop): array => [
                'id' => $stop->id,
                'sequence' => $stop->sequence,
                'customer_id' => $stop->customer_id,
                'customer' => $stop->customer->name,
                'address' => $stop->customer->address,
                'phone' => $stop->customer->phone,
                'latitude' => $stop->customer->latitude,
                'longitude' => $stop->customer->longitude,
                'status' => $stop->status->value,
                'status_label' => $stop->status->label(),
                'checked_in_at' => $stop->checked_in_at?->toIso8601String(),
                'balance' => (float) ($balances[$stop->customer_id] ?? 0),
                'deliveries' => ($deliveriesByCustomer[$stop->customer_id] ?? collect())->map(fn (Delivery $delivery): array => [
                    'id' => $delivery->id,
                    'number' => $delivery->number,
                    'status' => $delivery->status->value,
                    'status_label' => $delivery->status->label(),
                    'is_open' => $delivery->status->isOpen(),
                    'items_count' => $delivery->items->count(),
                ])->values(),
            ]),
        ]);
    }

    public function checkIn(Request $request, TripStop $stop, TripService $trips): RedirectResponse
    {
        $this->ensureCrew($this->agent($request), $stop->trip);
        $validated = $request->validate([
            'latitude' => ['nullable', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'numeric', 'between:-180,180'],
            'skip_reason' => ['nullable', 'string', 'max:255'],
        ]);

        if (! empty($validated['skip_reason'])) {
            $trips->skip($stop, $validated['skip_reason']);
            Inertia::flash('toast', ['type' => 'success', 'message' => 'Stop skipped.']);
        } else {
            $trips->checkIn($stop, isset($validated['latitude']) ? (string) $validated['latitude'] : null, isset($validated['longitude']) ? (string) $validated['longitude'] : null);
            Inertia::flash('toast', ['type' => 'success', 'message' => "Checked in at {$stop->customer->name}."]);
        }

        return back();
    }

    public function delivery(Request $request, Delivery $delivery): Response
    {
        $agent = $this->agent($request);
        abort_if($delivery->trip === null, 404);
        $this->ensureCrew($agent, $delivery->trip);
        $delivery->load(['customer:id,name,address,phone', 'sale:id,number,balance', 'items.saleItem.product:id,name']);

        return Inertia::render('field/delivery', [
            'delivery' => [
                'id' => $delivery->id,
                'number' => $delivery->number,
                'trip_id' => $delivery->trip_id,
                'status' => $delivery->status->value,
                'status_label' => $delivery->status->label(),
                'can_complete' => $delivery->status->isOpen() && $delivery->trip->status === TripStatus::InProgress,
                'customer' => $delivery->customer->only(['name', 'address', 'phone']),
                'sale' => $delivery->sale->only(['number', 'balance']),
            ],
            'items' => $delivery->items->map(fn (DeliveryItem $item): array => [
                'id' => $item->id,
                'name' => $item->saleItem->product->name,
                'unit' => $item->saleItem->unit_name,
                'quantity' => (float) $item->quantity,
            ]),
        ]);
    }

    public function completeDelivery(CompleteDeliveryRequest $request, Delivery $delivery, DeliveryService $deliveries): RedirectResponse
    {
        $agent = $this->agent($request);
        abort_if($delivery->trip === null, 404);
        $this->ensureCrew($agent, $delivery->trip);

        /** @var User $user */
        $user = $request->user();
        $deliveries->complete($delivery, $request->completionData(), $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "{$delivery->number}: {$delivery->status->label()}."]);

        return redirect()->route('field.trips.show', $delivery->trip_id);
    }

    public function collect(Request $request, Customer $customer, CollectionService $collections): Response
    {
        $agent = $this->agent($request);

        return Inertia::render('field/collect', [
            'customer' => $customer->only(['id', 'code', 'name', 'address']),
            'invoices' => $collections->openInvoices($customer)->map(fn (Sale $sale): array => [
                'id' => $sale->id,
                'number' => $sale->number,
                'sold_at' => $sale->sold_at->toDateString(),
                'due_date' => $sale->due_date?->toDateString(),
                'is_overdue' => $sale->due_date !== null && $sale->due_date->isPast(),
                'balance' => $sale->balance,
            ]),
            'methods' => array_values(array_filter(PaymentMethod::options(), fn (array $option): bool => $option['value'] !== PaymentMethod::Card->value)),
            'returnTo' => $request->string('trip')->value() !== '' ? route('field.trips.show', $request->integer('trip')) : route('field.home'),
            'agentCode' => $agent->code,
        ]);
    }

    public function storeCollection(FieldCollectionRequest $request, Customer $customer, CollectionService $collections): RedirectResponse
    {
        $payments = $collections->collect($this->agent($request), $customer, $request->collectionData());
        $total = array_sum(array_map(fn ($payment): float => (float) $payment->amount, $payments));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Collected '.number_format($total, 2)." from {$customer->name}."]);

        return $request->filled('return_to') && str_starts_with($request->string('return_to')->value(), url('/'))
            ? redirect()->to($request->string('return_to')->value())
            : redirect()->route('field.home');
    }

    public function vanSale(Request $request): Response|RedirectResponse
    {
        $agent = $this->agent($request);

        if ($agent->vanWarehouse === null) {
            Inertia::flash('toast', ['type' => 'error', 'message' => 'You have no van assigned. Ask a manager to set your van on your agent profile.']);

            return redirect()->route('field.home');
        }

        return Inertia::render('field/van-sale', [
            'van' => ['id' => $agent->vanWarehouse->id, 'name' => $agent->vanWarehouse->name],
            'paymentMethods' => array_values(array_filter(PaymentMethod::options(), fn (array $option): bool => in_array($option['value'], [PaymentMethod::Cash->value, PaymentMethod::GCash->value], true))),
        ]);
    }

    public function storeVanSale(PosSaleRequest $request, SaleService $sales): RedirectResponse
    {
        $agent = $this->agent($request);
        abort_if($agent->vanWarehouse === null, 422, 'No van assigned.');

        /** @var User $user */
        $user = $request->user();
        $sale = $sales->create([...$request->saleData(), 'agent_id' => $agent->id], $user, $agent->vanWarehouse);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Van sale {$sale->number} completed. Change: ".number_format((float) $sale->change_given, 2)]);
        Inertia::flash('completedSale', ['id' => $sale->id, 'number' => $sale->number, 'total' => $sale->amount_due, 'change' => $sale->change_given, 'balance' => $sale->balance]);

        return back();
    }

    private function agent(Request $request): Agent
    {
        /** @var User $user */
        $user = $request->user();
        $agent = Agent::query()->where('user_id', $user->id)->where('is_active', true)->with(['user:id,name', 'vanWarehouse:id,name'])->first();

        abort_if($agent === null, 403, 'Your account is not set up as an active field agent.');

        return $agent;
    }

    private function ensureCrew(Agent $agent, Trip $trip): void
    {
        abort_unless($trip->isCrew($agent), 403, 'You are not on this trip.');
    }
}
