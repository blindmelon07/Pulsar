<?php

namespace App\Http\Controllers;

use App\Enums\WarehouseType;
use App\Models\Agent;
use App\Models\AgentTarget;
use App\Models\Territory;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\AgentPerformance;
use App\Services\RemittanceService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Field agents, their targets and their monthly performance (sales, collections, commission, delivery KPI).
 */
class AgentController extends Controller
{
    public function index(Request $request, AgentPerformance $performance, RemittanceService $remittances): Response
    {
        $month = $this->month($request);

        $agents = Agent::query()
            ->with(['user:id,name,email', 'territory:id,name', 'vanWarehouse:id,name'])
            ->orderByDesc('is_active')
            ->orderBy('code')
            ->get()
            ->map(fn (Agent $agent): array => [
                'id' => $agent->id,
                'code' => $agent->code,
                'name' => $agent->user->name,
                'email' => $agent->user->email,
                'phone' => $agent->phone,
                'types' => $agent->typeLabels(),
                'is_driver' => $agent->is_driver,
                'territory' => $agent->territory?->name,
                'van' => $agent->vanWarehouse?->name,
                'commission_rate' => $agent->commission_rate,
                'is_active' => $agent->is_active,
                'performance' => $performance->forMonth($agent, $month),
                'driver' => $agent->is_driver ? $performance->driverMonth($agent, $month) : null,
                'unremitted_cash' => $remittances->pending($agent)['cash'],
            ]);

        return Inertia::render('agents/index', [
            'agents' => $agents,
            'month' => $month->format('Y-m'),
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('agents/form', ['agent' => null, ...$this->formOptions(null)]);
    }

    public function store(Request $request): RedirectResponse
    {
        Agent::query()->create($this->validated($request, null));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Agent added.']);

        return redirect()->route('agents.index');
    }

    public function edit(Agent $agent): Response
    {
        $agent->load(['targets' => fn ($query) => $query->latest('month')->limit(12)]);

        return Inertia::render('agents/form', [
            'agent' => [
                ...$agent->only(['id', 'user_id', 'code', 'is_sales_agent', 'is_driver', 'is_collector', 'territory_id', 'van_warehouse_id', 'phone', 'license_number', 'commission_rate', 'is_active']),
                'targets' => $agent->targets->map(fn (AgentTarget $target): array => [
                    'month' => $target->month->format('Y-m'),
                    'sales_target' => $target->sales_target,
                    'collection_target' => $target->collection_target,
                ]),
            ],
            ...$this->formOptions($agent),
        ]);
    }

    public function update(Request $request, Agent $agent): RedirectResponse
    {
        $agent->update($this->validated($request, $agent));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Agent updated.']);

        return redirect()->route('agents.index');
    }

    public function storeTarget(Request $request, Agent $agent): RedirectResponse
    {
        $validated = $request->validate([
            'month' => ['required', 'date_format:Y-m'],
            'sales_target' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'collection_target' => ['required', 'numeric', 'min:0', 'max:999999999'],
        ]);

        AgentTarget::query()->updateOrCreate(
            ['agent_id' => $agent->id, 'month' => CarbonImmutable::createFromFormat('Y-m', $validated['month'])?->startOfMonth()->toDateString()],
            ['sales_target' => $validated['sales_target'], 'collection_target' => $validated['collection_target']],
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Target saved.']);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Agent $agent): array
    {
        return $request->validate([
            'user_id' => ['required', 'integer', Rule::exists('users', 'id'), Rule::unique('agents')->ignore($agent)],
            'code' => ['required', 'string', 'max:32', Rule::unique('agents')->ignore($agent)],
            'is_sales_agent' => ['boolean'],
            'is_driver' => ['boolean'],
            'is_collector' => ['boolean'],
            'territory_id' => ['nullable', 'integer', Rule::exists('territories', 'id')],
            'van_warehouse_id' => ['nullable', 'integer', Rule::exists('warehouses', 'id')->where('type', WarehouseType::Van->value)],
            'phone' => ['nullable', 'string', 'max:32'],
            'license_number' => ['nullable', 'string', 'max:32'],
            'commission_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'is_active' => ['boolean'],
        ], ['user_id.unique' => 'This user is already set up as an agent.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(?Agent $agent): array
    {
        return [
            'users' => User::query()
                ->where('is_active', true)
                ->where(fn ($query) => $query->whereDoesntHave('agent')->when($agent, fn ($query) => $query->orWhere('id', $agent?->user_id)))
                ->orderBy('name')
                ->get(['id', 'name', 'email']),
            'territories' => Territory::query()->orderBy('name')->get(['id', 'name']),
            'vans' => Warehouse::query()->where('type', WarehouseType::Van)->orderBy('name')->get(['id', 'name']),
        ];
    }

    private function month(Request $request): CarbonImmutable
    {
        $value = $request->string('month')->value();

        return preg_match('/^\d{4}-\d{2}$/', $value) === 1
            ? CarbonImmutable::createFromFormat('Y-m-d', "{$value}-01")?->startOfMonth() ?? CarbonImmutable::now()->startOfMonth()
            : CarbonImmutable::now()->startOfMonth();
    }
}
