<?php

namespace App\Console\Commands;

use App\Models\SuperAdmin;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

#[Signature('pulsar:super-admin {email : Sign-in email} {--name=Super Admin : Display name}')]
#[Description('Create a super admin for the /admin panel on the central domain, or reset its password, and print a new random password')]
class CreateSuperAdmin extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $email = strtolower((string) $this->argument('email'));

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            $this->error('Please give a valid email address.');

            return self::FAILURE;
        }

        $password = Str::password(16, symbols: false);
        $superAdmin = SuperAdmin::query()->updateOrCreate(
            ['email' => $email],
            ['name' => (string) $this->option('name'), 'password' => $password],
        );

        $this->info(($superAdmin->wasRecentlyCreated ? 'Created' : 'Reset the password of')." super admin {$email}.");
        $this->line("Password: {$password}");

        return self::SUCCESS;
    }
}
