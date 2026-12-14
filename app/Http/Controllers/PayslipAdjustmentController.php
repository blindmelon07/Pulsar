<?php

namespace App\Http\Controllers;

use App\Enums\PayslipAdjustmentKind;
use App\Models\Payslip;
use App\Models\PayslipAdjustment;
use App\Services\PayrollService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

/**
 * Manual earnings and deductions on a draft payslip.
 */
class PayslipAdjustmentController extends Controller
{
    public function __construct(private PayrollService $payroll) {}

    public function store(Request $request, Payslip $payslip): RedirectResponse
    {
        $validated = $request->validate([
            'kind' => ['required', Rule::enum(PayslipAdjustmentKind::class)],
            'description' => ['required', 'string', 'max:255'],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'is_taxable' => ['boolean'],
        ]);

        $this->payroll->addAdjustment($payslip, [
            'kind' => $validated['kind'],
            'description' => $validated['description'],
            'amount' => (string) $validated['amount'],
            'is_taxable' => (bool) ($validated['is_taxable'] ?? true),
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Adjustment added.']);

        return back();
    }

    public function destroy(PayslipAdjustment $adjustment): RedirectResponse
    {
        $this->payroll->removeAdjustment($adjustment);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Adjustment removed.']);

        return back();
    }
}
