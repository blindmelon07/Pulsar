<?php

namespace App\Http\Controllers;

use App\Enums\CashMovementType;
use App\Http\Requests\CloseSessionRequest;
use App\Models\CashRegister;
use App\Models\RegisterCashMovement;
use App\Models\RegisterSession;
use App\Models\RegisterSessionCorrection;
use App\Models\User;
use App\Services\RegisterSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Opening, reviewing and closing register sessions, plus drawer cash in/out.
 * Cashiers see and manage only their own sessions; registers.manage sees all.
 */
class RegisterSessionController extends Controller
{
    public function __construct(private RegisterSessionService $sessions) {}

    public function index(Request $request): Response
    {
        /** @var User $user */
        $user = $request->user();
        $canSeeAll = $user->can('registers.manage');

        $sessions = RegisterSession::query()
            ->with(['register:id,name', 'opener:id,name'])
            ->withCount('sales')
            ->when(! $canSeeAll, fn ($query) => $query->where('opened_by', $user->id))
            ->latest('opened_at')
            ->paginate(25)
            ->through(fn (RegisterSession $session): array => [
                'id' => $session->id,
                'register' => $session->register->name,
                'cashier' => $session->opener->name,
                'opened_at' => $session->opened_at->toIso8601String(),
                'closed_at' => $session->closed_at?->toIso8601String(),
                'sales_count' => (int) $session->getAttribute('sales_count'),
                'expected_cash' => $session->expected_cash,
                'counted_cash' => $session->counted_cash,
                'variance' => $session->variance,
            ]);

        return Inertia::render('register-sessions/index', ['sessions' => $sessions]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'cash_register_id' => ['required', 'integer', Rule::exists('cash_registers', 'id')],
            'opening_float' => ['required', 'numeric', 'min:0', 'max:9999999'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $this->sessions->open(CashRegister::query()->findOrFail($request->integer('cash_register_id')), $user, $validated['opening_float']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Register opened. Ready to sell.']);

        return redirect()->route('pos.index');
    }

    public function show(Request $request, RegisterSession $session): Response
    {
        $this->authorizeSession($request, $session);
        $session->load(['register:id,name', 'opener:id,name', 'closer:id,name']);

        return Inertia::render('register-sessions/show', [
            'session' => [
                'id' => $session->id,
                'register' => $session->register->name,
                'cashier' => $session->opener->name,
                'closed_by' => $session->closer?->name,
                'opened_at' => $session->opened_at->toIso8601String(),
                'closed_at' => $session->closed_at?->toIso8601String(),
                'is_open' => $session->isOpen(),
                'expected_cash' => $session->expected_cash,
                'counted_cash' => $session->counted_cash,
                'variance' => $session->variance,
                'cash_breakdown' => $session->cash_breakdown,
                'closing_notes' => $session->closing_notes,
            ],
            'summary' => $this->sessions->summary($session),
            'movements' => $session->cashMovements()->with('user:id,name')->latest('id')->get()->map(fn (RegisterCashMovement $movement): array => [
                'id' => $movement->id,
                'type' => $movement->type->value,
                'type_label' => $movement->type->label(),
                'amount' => $movement->amount,
                'reason' => $movement->reason,
                'user' => $movement->user->name,
                'created_at' => $movement->created_at?->toIso8601String(),
            ]),
            'corrections' => $session->corrections()->with('user:id,name')->latest('id')->get()->map(fn (RegisterSessionCorrection $correction): array => [
                'id' => $correction->id,
                'previous_counted_cash' => $correction->previous_counted_cash,
                'counted_cash' => $correction->counted_cash,
                'reason' => $correction->reason,
                'user' => $correction->user->name,
                'created_at' => $correction->created_at?->toIso8601String(),
            ]),
            'canCorrect' => ! $session->isOpen() && $request->user()?->can('registers.manage') === true,
            'denominations' => config('pulsar.denominations'),
            'movementTypes' => CashMovementType::options(),
        ]);
    }

    public function close(CloseSessionRequest $request, RegisterSession $session): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        /** @var array<string, int|string> $breakdown */
        $breakdown = $request->validated('breakdown');
        $this->sessions->close($session, $user, $breakdown, $request->validated('closing_notes'));

        $variance = (float) $session->variance;
        Inertia::flash('toast', [
            'type' => $variance == 0.0 ? 'success' : 'error',
            'message' => $variance == 0.0 ? 'Register closed. Cash count matches.' : 'Register closed with a variance of '.number_format($variance, 2).'.',
        ]);

        return redirect()->route('register-sessions.show', $session);
    }

    /**
     * Recount a closed session's cash; the variance is worked out again against the expected cash.
     */
    public function correct(Request $request, RegisterSession $session): RedirectResponse
    {
        $validated = $request->validate([
            'breakdown' => ['present', 'array'],
            'breakdown.*' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();
        /** @var array<string, int|string> $breakdown */
        $breakdown = $validated['breakdown'];
        $this->sessions->correct($session, $user, $breakdown, $validated['reason']);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cash count corrected. New variance: '.number_format((float) $session->variance, 2).'.']);

        return back();
    }

    public function storeMovement(Request $request, RegisterSession $session): RedirectResponse
    {
        $this->authorizeSession($request, $session);

        $validated = $request->validate([
            'type' => ['required', Rule::enum(CashMovementType::class)],
            'amount' => ['required', 'numeric', 'gt:0', 'max:9999999'],
            'reason' => ['required', 'string', 'max:255'],
        ]);

        /** @var User $user */
        $user = $request->user();
        $this->sessions->addCashMovement($session, CashMovementType::from($validated['type']), $validated['amount'], $validated['reason'], $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Cash movement recorded.']);

        return back();
    }

    private function authorizeSession(Request $request, RegisterSession $session): void
    {
        /** @var User $user */
        $user = $request->user();

        abort_unless($session->opened_by === $user->id || $user->can('registers.manage'), 403);
    }
}
