<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Employee cash advances and loans repaid through payroll, employer contribution shares on payslips,
     * and monthly government remittances.
     */
    public function up(): void
    {
        Schema::create('employee_loans', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('employee_id')->constrained()->restrictOnDelete();
            $table->string('type', 16);
            $table->decimal('principal', 12, 2);
            $table->decimal('deduction_per_period', 12, 2);
            $table->date('granted_on');
            $table->date('starts_on');
            $table->string('status', 16)->default('active');
            $table->string('reference', 64)->nullable();
            $table->string('notes')->nullable();
            $table->foreignId('register_cash_movement_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->index(['employee_id', 'status']);
        });

        Schema::create('employee_loan_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_loan_id')->constrained()->cascadeOnDelete();
            $table->foreignId('payslip_id')->nullable()->constrained()->cascadeOnDelete();
            $table->decimal('amount', 12, 2);
            $table->date('paid_on');
            $table->string('notes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamps();
        });

        Schema::table('payslips', function (Blueprint $table) {
            $table->decimal('loan_deductions', 12, 2)->default(0)->after('other_deductions');
            $table->decimal('sss_employer', 12, 2)->default(0)->after('net_pay');
            $table->decimal('sss_ec', 12, 2)->default(0)->after('sss_employer');
            $table->decimal('philhealth_employer', 12, 2)->default(0)->after('sss_ec');
            $table->decimal('pagibig_employer', 12, 2)->default(0)->after('philhealth_employer');
        });

        Schema::create('government_remittances', function (Blueprint $table) {
            $table->id();
            $table->date('month');
            $table->string('agency', 16);
            $table->decimal('employee_share', 12, 2);
            $table->decimal('employer_share', 12, 2);
            $table->decimal('loans', 12, 2)->default(0);
            $table->decimal('total', 12, 2);
            $table->date('paid_on');
            $table->string('reference', 64)->nullable();
            $table->foreignId('expense_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->unique(['month', 'agency']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('government_remittances');

        Schema::table('payslips', function (Blueprint $table) {
            $table->dropColumn(['loan_deductions', 'sss_employer', 'sss_ec', 'philhealth_employer', 'pagibig_employer']);
        });

        Schema::dropIfExists('employee_loan_payments');
        Schema::dropIfExists('employee_loans');
    }
};
