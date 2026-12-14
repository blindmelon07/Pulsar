<?php

namespace App\Http\Middleware;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Http\Request;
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
        /** @var User|null $user */
        $user = $request->user();

        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'tenant' => tenancy()->initialized ? $this->tenantDetails() : null,
            'auth' => [
                'user' => $user?->only(['id', 'name', 'email']),
                'roles' => fn (): array => $user?->getRoleNames()->all() ?? [],
                'permissions' => fn (): array => $this->permissionsFor($user),
            ],
        ];
    }

    /**
     * @return array{id: string, name: string}
     */
    private function tenantDetails(): array
    {
        /** @var Tenant $tenant */
        $tenant = tenant();

        return ['id' => (string) $tenant->getTenantKey(), 'name' => (string) $tenant->getAttribute('name')];
    }

    /**
     * @return list<string>
     */
    private function permissionsFor(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        if ($user->hasRole(Role::Admin->value)) {
            return Permission::values();
        }

        return array_values($user->getAllPermissions()
            ->map(fn (PermissionModel $permission): string => $permission->name)
            ->all());
    }
}
