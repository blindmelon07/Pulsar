<?php

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Product;
use App\Models\User;
use Spatie\Permission\Models\Role as SpatieRole;

beforeEach(function () {
    $this->admin = userWithRole(Role::Admin);
});

it('logs who created, changed and deleted a record, with before and after values', function () {
    $this->actingAs($this->admin);
    $product = Product::factory()->create(['name' => 'Rice 25kg', 'price' => '1200.00']);
    $product->update(['price' => '1250.00']);
    $product->update(['price' => '1250.00']);
    $product->delete();

    $logs = AuditLog::query()->where('auditable_type', 'product')->where('auditable_id', $product->id)->orderBy('id')->get();

    expect($logs->pluck('event')->all())->toBe(['created', 'updated', 'deleted'])
        ->and($logs->pluck('user_id')->unique()->all())->toBe([$this->admin->id])
        ->and($logs[0]->new_values['name'])->toBe('Rice 25kg')
        ->and($logs[1]->old_values)->toBe(['price' => '1200.00'])
        ->and($logs[1]->new_values)->toBe(['price' => '1250.00'])
        ->and($logs[2]->old_values['price'])->toBe('1250.00')
        ->and($logs[1]->description)->toBe($product->sku);
});

it('never stores passwords in the log', function () {
    $user = User::factory()->create();
    $user->update(['password' => 'new-secret-password']);

    $history = AuditLog::query()->where('auditable_type', 'user')->where('auditable_id', $user->id);
    $update = (clone $history)->where('event', 'updated')->sole();
    $created = (clone $history)->where('event', 'created')->sole();

    expect($update->old_values)->toBe(['password' => '(hidden)'])
        ->and($update->new_values)->toBe(['password' => '(changed)'])
        ->and($created->new_values['password'])->toBe('(changed)')
        ->and($created->new_values)->not->toHaveKey('remember_token');
});

it('logs sign-ins and failed sign-ins', function () {
    $user = User::factory()->create(['email' => 'cashier@example.test', 'password' => 'password']);

    $this->post(route('login.store'), ['email' => 'cashier@example.test', 'password' => 'wrong-password']);
    $this->post(route('login.store'), ['email' => 'cashier@example.test', 'password' => 'password']);

    expect(AuditLog::query()->where('event', 'login_failed')->sole()->description)->toBe('Failed sign-in for cashier@example.test')
        ->and(AuditLog::query()->where('event', 'login')->sole()->user_id)->toBe($user->id);
});

it('logs role and permission changes made through the admin screens', function () {
    $cashier = userWithRole(Role::Cashier);

    $this->actingAs($this->admin)->put(route('users.update', $cashier), [
        'name' => $cashier->name, 'email' => $cashier->email, 'is_active' => true, 'roles' => ['manager'],
    ])->assertSessionHasNoErrors();

    $change = AuditLog::query()->where('event', 'roles_changed')->sole();
    expect($change->old_values)->toBe(['roles' => ['cashier']])
        ->and($change->new_values)->toBe(['roles' => ['manager']]);

    $role = SpatieRole::query()->where('name', 'warehouse')->firstOrFail();
    $this->actingAs($this->admin)->put(route('roles.update', $role), ['name' => 'warehouse', 'permissions' => ['stock.view']])->assertSessionHasNoErrors();

    $change = AuditLog::query()->where('event', 'permissions_changed')->sole();
    expect($change->auditable_type)->toBe('role')
        ->and($change->new_values['permissions'])->toBe(['stock.view'])
        ->and($change->old_values['permissions'])->toContain('stock.adjust');
});

it('shows the audit log to admins only, filtered to one record\'s history', function () {
    $this->actingAs($this->admin);
    $kept = Product::factory()->create();
    Product::factory()->create();

    $this->get(route('audit-log.index', ['type' => 'product', 'id' => $kept->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('audit-log/index')->has('logs.data', 1)->where('logs.data.0.description', $kept->sku));

    $this->actingAs(userWithRole(Role::Manager))->get(route('audit-log.index'))->assertForbidden();
});

it('prunes entries older than the retention period', function () {
    $old = AuditLog::query()->create(['event' => 'login']);
    $old->forceFill(['created_at' => now()->subDays(800)])->save();
    $recent = AuditLog::query()->create(['event' => 'login']);

    $this->artisan('model:prune', ['--model' => [AuditLog::class]])->assertSuccessful();

    expect(AuditLog::query()->whereKey($old->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->whereKey($recent->id)->exists())->toBeTrue();
});
