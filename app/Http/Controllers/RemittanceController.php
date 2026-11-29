<?php

namespace App\Http\Controllers;

use App\Models\Agent;
use App\Models\Remittance;
use App\Models\User;
use App\Services\RegisterSessionService;
use App\Services\RemittanceService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class RemittanceController extends Controller
{
    public function __construct(private RemittanceService $remittances) {}

    public function index(Request $request, RegisterSessionService $sessions): Response
    {
        /** @var User $user */
        $user = $request->user();

        return Inertia::render('remittances/index', [
            'agents' => Agent::query()->where('is_active', true)->with('user:id,name')->orderBy('code')->get()
                ->map(fn (Agent $agent): array => [
                    'id' => $agent->id,
                    'code' => $agent->code,
                    'name' => $agent->user->name,
                    'pending' => $this->remittances->pending($agent),
                ])
                ->filter(fn (array $agent): bool => $agent['pending']['payments_count'] > 0)
                ->values(),
            'remittances' => Remittance::query()
                ->with(['agent.user:id,name', 'receiver:id,name'])
                ->latest('id')
                ->paginate(25)
                ->through(fn (Remittance $remittance): array => [
                    'id' => $remittance->id,
                    'number' => $remittance->number,
                    'agent' => $remittance->agent->user->name,
                    'receiver' => $remittance->receiver->name,
                    'cash_expected' => $remittance->cash_expected,
                    'cash_received' => $remittance->cash_received,
                    'cheques_total' => $remittance->cheques_total,
                    'cheques_count' => $remittance->cheques_count,
                    'other_total' => $remittance->other_total,
                    'variance' => $remittance->variance,
                    'notes' => $remittance->notes,
                    'created_at' => $remittance->created_at?->toIso8601String(),
                ]),
            'hasOpenSession' => $sessions->currentFor($user) !== null,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'agent_id' => ['required', 'integer', Rule::exists('agents', 'id')],
            'cash_received' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'notes' => ['nullable', 'string', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $remittance = $this->remittances->receive(Agent::query()->findOrFail($request->integer('agent_id')), $request->string('cash_received')->value(), $validated['notes'] ?? null, $user);
        $variance = (float) $remittance->variance;

        Inertia::flash('toast', [
            'type' => $variance == 0.0 ? 'success' : 'error',
            'message' => $variance == 0.0 ? "Remittance {$remittance->number} received. Cash matches." : "Remittance {$remittance->number} received with a cash variance of ".number_format($variance, 2).'.',
        ]);

        return back();
    }
}
