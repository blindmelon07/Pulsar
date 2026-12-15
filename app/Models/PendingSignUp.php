<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A sign-up waiting for its email to be confirmed (central database). Nothing else, and no database, exists for
 * the business until the emailed link is opened. Only a hash of the link token is stored; the password is hashed.
 *
 * When business databases are made by hand (config('pulsar.tenant_databases') = manual, e.g. shared hosting),
 * opening the link only sets confirmed_at; the request then waits for a super admin to create the database and
 * approve it. Confirmed requests keep their address and are never pruned.
 *
 * @property int $id
 * @property string $token_hash sha256 of the emailed token
 * @property string $company_name
 * @property string $subdomain
 * @property string $name
 * @property string $email
 * @property string $password already hashed
 * @property CarbonImmutable $expires_at
 * @property CarbonImmutable|null $confirmed_at
 * @property CarbonImmutable $created_at
 */
#[Fillable(['token_hash', 'company_name', 'subdomain', 'name', 'email', 'password', 'expires_at', 'confirmed_at'])]
#[Hidden(['token_hash', 'password'])]
class PendingSignUp extends Model
{
    use CentralConnection, Prunable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime', 'confirmed_at' => 'immutable_datetime'];
    }

    /**
     * Requests that still hold their address: unexpired, or confirmed and waiting for approval.
     *
     * @param  Builder<static>  $query
     */
    #[Scope]
    protected function holdingAddress(Builder $query): void
    {
        $query->where(fn (Builder $query) => $query->where('expires_at', '>', now())->orWhereNotNull('confirmed_at'));
    }

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * @return Builder<static>
     */
    public function prunable(): Builder
    {
        return static::query()->whereNull('confirmed_at')->where('expires_at', '<', now()->subDay());
    }
}
