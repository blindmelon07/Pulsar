<?php

namespace App\Http\Controllers;

use App\Models\Customer;
use App\Models\Supplier;
use App\Services\CompanySettings;
use App\Services\StatementService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Statements of account (SOA) for customers and suppliers, for any date range. Defaults to the current month.
 */
class StatementController extends Controller
{
    public function __construct(private StatementService $statements) {}

    public function customer(Request $request, Customer $customer): Response
    {
        [$from, $to] = $this->period($request);

        return Inertia::render('statements/show', [
            'party' => [
                'kind' => 'customer',
                'id' => $customer->id,
                'code' => $customer->code,
                'name' => $customer->name,
                'address' => $customer->address,
                'phone' => $customer->phone,
                'payment_terms_days' => $customer->payment_terms_days,
                'credit_limit' => $customer->credit_limit,
            ],
            'statement' => $this->statements->forCustomer($customer, $from, $to),
            'aging' => $this->statements->customerAging($customer, $to),
            'company' => app(CompanySettings::class)->all(),
        ]);
    }

    public function supplier(Request $request, Supplier $supplier): Response
    {
        [$from, $to] = $this->period($request);

        return Inertia::render('statements/show', [
            'party' => [
                'kind' => 'supplier',
                'id' => $supplier->id,
                'code' => $supplier->code,
                'name' => $supplier->name,
                'address' => $supplier->address,
                'phone' => $supplier->phone,
                'payment_terms_days' => $supplier->payment_terms_days,
                'credit_limit' => null,
            ],
            'statement' => $this->statements->forSupplier($supplier, $from, $to),
            'aging' => null,
            'company' => app(CompanySettings::class)->all(),
        ]);
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function period(Request $request): array
    {
        $validated = $request->validate([
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
        ]);

        return [
            isset($validated['from']) ? CarbonImmutable::parse($validated['from']) : CarbonImmutable::now()->startOfMonth(),
            isset($validated['to']) ? CarbonImmutable::parse($validated['to']) : CarbonImmutable::now(),
        ];
    }
}
