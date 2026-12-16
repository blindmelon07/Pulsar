<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * MySQL and MariaDB can give the first required timestamp column of a table an implicit ON UPDATE CURRENT_TIMESTAMP,
 * so any change to the row overwrote its date. A datetime column never gets that. Stored values stay as they are.
 */
return new class extends Migration
{
    private const COLUMNS = [
        'sales' => 'sold_at',
        'payments' => 'paid_at',
        'register_sessions' => 'opened_at',
        'date_change_requests' => 'current_sold_at',
    ];

    public function up(): void
    {
        if (! in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        foreach (self::COLUMNS as $table => $column) {
            Schema::table($table, fn (Blueprint $blueprint) => $blueprint->dateTime($column)->change());
        }
    }

    /**
     * Left empty on purpose: going back to timestamps would bring the overwritten dates back.
     */
    public function down(): void {}
};
