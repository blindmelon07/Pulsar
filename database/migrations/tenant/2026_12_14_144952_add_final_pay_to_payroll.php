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
            $table->foreignId('employee_id')->nullable()->after('kind')->constrained()->restrictOnDelete();
        });

        Schema::table('payslips', function (Blueprint $table) {
            $table->decimal('thirteenth_month_pay', 14, 2)->default(0)->after('other_earnings');
            $table->decimal('leave_conversion_days', 6, 2)->default(0)->after('thirteenth_month_pay');
            $table->decimal('leave_conversion_pay', 14, 2)->default(0)->after('leave_conversion_days');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payslips', function (Blueprint $table) {
            $table->dropColumn(['thirteenth_month_pay', 'leave_conversion_days', 'leave_conversion_pay']);
        });

        Schema::table('payroll_runs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('employee_id');
        });
    }
};
