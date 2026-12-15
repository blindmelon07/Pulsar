<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A sign-up waiting for its email to be confirmed (central database). Nothing else, and no database, exists for
 * the business until the emailed link is opened. Only a hash of the link token is stored; the password is hashed.
 *
 * @property int $id
 * @property string $token_hash sha256 of the emailed token
 * @property string $company_name
 * @property string $subdomain
 * @property string $name
 * @property string $email
 * @property string $password already hashed
 * @property CarbonImmutable $expires_at
 */
#[Fillable(['token_hash', 'company_name', 'subdomain', 'name', 'email', 'password', 'expires_at'])]
#[Hidden(['token_hash', 'password'])]
class PendingSignUp extends Model
{
    use CentralConnection, Prunable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['expires_at' => 'immutable_datetime'];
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
        return static::query()->where('expires_at', '<', now()->subDay());
    }
}
