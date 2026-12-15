<?php

namespace App\Models;

use App\Models\Concerns\TwoFactorAuthenticatable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Stancl\Tenancy\Database\Concerns\CentralConnection;

/**
 * A platform operator (central database) who signs in at /admin on the central domain to manage businesses and
 * their subscriptions. Created with `php artisan pulsar:super-admin`.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class SuperAdmin extends Authenticatable
{
    use CentralConnection, TwoFactorAuthenticatable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['password' => 'hashed'];
    }
}
