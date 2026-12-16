<?php

namespace App\Http\Middleware;

use App\Enums\Module;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\RestaurantSettings;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Middleware;
use Spatie\Permission\Models\Permission as PermissionModel;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $inTenant = tenancy()->initialized;
        $user = $inTenant ? $request->user('web') : null;
        $tenant = $inTenant ? tenant() : null;

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'tenant' => $tenant instanceof Tenant ? ['id' => $tenant->id, 'name' => $tenant->name] : null,
            'subscription' => $tenant instanceof Tenant ? fn (): array => $tenant->subscriptionSummary() : null,
            'modules' => $tenant instanceof Tenant
                ? fn (): array => array_map(fn (Module $module): string => $module->value, $tenant->currentPlan()->modules())
                : [],
            'restaurant' => $tenant instanceof Tenant && $user instanceof User ? fn (): bool => app(RestaurantSettings::class)->isRestaurant() : false,
            'superAdmin' => $inTenant ? null : fn (): ?array => Auth::guard('super_admin')->user()?->only(['id', 'name', 'email']),
            'auth' => [
                'user' => $user instanceof User ? $user->only(['id', 'name', 'email']) : null,
                'roles' => fn (): array => $user instanceof User ? $user->getRoleNames()->all() : [],
                'permissions' => fn (): array => $user instanceof User && $tenant instanceof Tenant ? $this->permissionsFor($user, $tenant) : [],
            ],
        ];
    }

    /**
     * The user's permissions, minus those of modules outside the business's plan (so their menus disappear).
     *
     * @return list<string>
     */
    private function permissionsFor(User $user, Tenant $tenant): array
    {
        $permissions = $user->hasRole(Role::Admin->value)
            ? Permission::values()
            : $user->getAllPermissions()->map(fn (PermissionModel $permission): string => $permission->name)->all();

        return array_values(array_filter($permissions, function (string $permission) use ($tenant): bool {
            $module = Module::forPermission($permission);

            return $module === null || $tenant->hasModule($module);
        }));
    }
}
