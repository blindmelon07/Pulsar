<?php

namespace App\Services\Reports;

use Illuminate\Support\Facades\DB;

/**
 * Date-bucket SQL expressions that work on both MySQL (production) and SQLite (tests).
 */
final class SqlDate
{
    /**
     * @param  literal-string  $column
     * @return literal-string
     */
    public static function day(string $column): string
    {
        return "DATE({$column})";
    }

    /**
     * @param  literal-string  $column
     * @return literal-string
     */
    public static function month(string $column): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', {$column})"
            : "DATE_FORMAT({$column}, '%Y-%m')";
    }
}
