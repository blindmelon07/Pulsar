<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->string('kind', 24)->default('regular')->after('number');
        });

        Schema::table('payslips', function (Blueprint $table) {
            $table->decimal('year_basic_pay', 14, 2)->nullable()->after('pagibig_employer');
            $table->decimal('thirteenth_month_paid_before', 14, 2)->nullable()->after('year_basic_pay');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payslips', function (Blueprint $table) {
            $table->dropColumn(['year_basic_pay', 'thirteenth_month_paid_before']);
        });

        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropColumn('kind');
        });
    }
};
