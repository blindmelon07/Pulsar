<?php

namespace App\Services;

use App\Models\Tenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Checks a database made in the hosting control panel (manual database mode) before a business is put in it: the
 * app must be able to sign in with the given user and password, and the database must still be empty so another
 * business's data is never mixed in or overwritten.
 */
class ExistingTenantDatabase
{
    private const CHECK_CONNECTION = 'pulsar_database_check';

    /**
     * @param  array{name: string, username: string, password: string}  $database
     *
     * @throws ValidationException when it cannot be reached or already holds tables
     */
    public function ensureUsable(array $database): void
    {
        $probe = new Tenant;
        $probe->setInternal('db_name', $database['name']);
        $probe->setInternal('db_username', $database['username']);
        $probe->setInternal('db_password', $database['password']);

        config(['database.connections.'.self::CHECK_CONNECTION => $probe->database()->connection()]);

        try {
            $schema = DB::connection(self::CHECK_CONNECTION)->getSchemaBuilder();
            $tables = $schema->getTables($schema->getCurrentSchemaName());
        } catch (Throwable $exception) {
            throw ValidationException::withMessages([
                'db_name' => 'Could not connect to that database with this user and password: '.$this->firstLine($exception->getMessage()),
            ]);
        } finally {
            DB::purge(self::CHECK_CONNECTION);
            config(['database.connections.'.self::CHECK_CONNECTION => null]);
        }

        if ($tables !== []) {
            throw ValidationException::withMessages([
                'db_name' => 'That database already has tables. Use a new, empty database for each business.',
            ]);
        }
    }

    private function firstLine(string $message): string
    {
        return strtok($message, "\n") ?: $message;
    }
}
