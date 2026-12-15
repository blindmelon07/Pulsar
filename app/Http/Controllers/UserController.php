<?php

namespace App\Http\Controllers;

use App\Http\Requests\UserRequest;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\PlanLimits;
use App\Services\TwoFactorAuthentication;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\Permission\Models\Role;

class UserController extends Controller
{
    public function index(Request $request): Response
    {
        $search = $request->string('search')->trim()->value();

        return Inertia::render('users/index', [
            'users' => User::query()
                ->with('roles:id,name')
                ->when($search, fn ($query) => $query->where(
                    fn ($query) => $query->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"),
                ))
                ->orderBy('name')
                ->paginate(20)
                ->withQueryString()
                ->through(fn (User $user): array => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'is_active' => $user->is_active,
                    'two_factor_enabled' => $user->hasTwoFactorEnabled(),
                    'roles' => $user->roles->pluck('name'),
                ]),
            'filters' => ['search' => $search],
        ]);
    }

    public function create(): Response
    {
        return Inertia::render('users/form', [
            'user' => null,
            'roles' => Role::query()->orderBy('name')->pluck('name'),
        ]);
    }

    public function store(UserRequest $request, AuditLogger $audit, PlanLimits $limits): RedirectResponse
    {
        if ($request->boolean('is_active', true) && $limits->reached(PlanLimits::USERS)) {
            return $this->refuseOverLimit($limits);
        }

        $user = User::query()->create(Arr::except($request->validated(), 'roles'));
        $user->syncRoles($request->validated('roles', []));
        $audit->record('roles_changed', $user, $user->email, ['roles' => []], ['roles' => $user->getRoleNames()->sort()->values()->all()]);

        Inertia::flash('toast', ['type' => 'success', 'message' => "User {$user->name} created."]);

        return redirect()->route('users.index');
    }

    public function edit(User $user): Response
    {
        return Inertia::render('users/form', [
            'user' => [
                ...$user->only(['id', 'name', 'email', 'is_active']),
                'two_factor_enabled' => $user->hasTwoFactorEnabled(),
                'roles' => $user->getRoleNames(),
            ],
            'roles' => Role::query()->orderBy('name')->pluck('name'),
        ]);
    }

    public function update(UserRequest $request, User $user, AuditLogger $audit, PlanLimits $limits): RedirectResponse
    {
        if (! $user->is_active && $request->boolean('is_active') && $limits->reached(PlanLimits::USERS)) {
            return $this->refuseOverLimit($limits);
        }

        $isSelf = $request->user()?->is($user) ?? false;

        if ($isSelf && ! $request->boolean('is_active')) {
            throw ValidationException::withMessages(['is_active' => 'You cannot deactivate your own account.']);
        }

        $attributes = Arr::except($request->validated(), ['roles', 'password']);

        if ($request->filled('password')) {
            $attributes['password'] = $request->validated('password');
        }

        $rolesBefore = $user->getRoleNames()->sort()->values()->all();
        $user->update($attributes);
        $user->syncRoles($request->validated('roles', []));
        $rolesAfter = $user->refresh()->getRoleNames()->sort()->values()->all();

        if ($rolesBefore !== $rolesAfter) {
            $audit->record('roles_changed', $user, $user->email, ['roles' => $rolesBefore], ['roles' => $rolesAfter]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => 'User updated.']);

        return redirect()->route('users.index');
    }

    /**
     * Turn off another user's two-factor sign-in, e.g. after they lost their phone and recovery codes.
     */
    public function disableTwoFactor(User $user, TwoFactorAuthentication $twoFactor, AuditLogger $audit): RedirectResponse
    {
        $twoFactor->disable($user);
        $audit->record('two_factor_reset', $user, $user->email);

        Inertia::flash('toast', ['type' => 'success', 'message' => "Two-factor sign-in turned off for {$user->name}. They can turn it on again from their Security page."]);

        return back();
    }

    private function refuseOverLimit(PlanLimits $limits): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'error', 'message' => $limits->reachedMessage(PlanLimits::USERS)]);

        return back();
    }
}
