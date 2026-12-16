<?php

namespace App\Http\Controllers;

use App\Enums\BusinessType;
use App\Models\DiningOrder;
use App\Services\RestaurantSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Switches the restaurant and bar features on or off for the business.
 */
class BusinessTypeController extends Controller
{
    public function __construct(private RestaurantSettings $settings) {}

    public function edit(): Response
    {
        return Inertia::render('settings/business-type', [
            'businessType' => $this->settings->businessType()->value,
            'serviceChargePercent' => $this->settings->serviceChargePercent(),
            'businessTypes' => BusinessType::options(),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'business_type' => ['required', Rule::enum(BusinessType::class)],
            'service_charge_percent' => ['required', 'numeric', 'min:0', 'max:100'],
        ]);

        $type = BusinessType::from($validated['business_type']);

        if ($type === BusinessType::Retail && DiningOrder::query()->open()->exists()) {
            throw ValidationException::withMessages(['business_type' => 'Some restaurant orders are still open. Settle or cancel them first.']);
        }

        $this->settings->update($type, $validated['service_charge_percent']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Business type saved.']);

        return back();
    }
}
