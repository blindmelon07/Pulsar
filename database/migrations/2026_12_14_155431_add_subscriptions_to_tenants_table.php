<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('plan')->nullable()->after('owner_email');
            $table->timestamp('trial_ends_at')->nullable()->after('plan');
            $table->timestamp('paid_until')->nullable()->after('trial_ends_at');
            $table->timestamp('suspended_at')->nullable()->after('paid_until');
            $table->string('suspension_reason')->nullable()->after('suspended_at');
        });

        DB::table('tenants')->update(['trial_ends_at' => now()->addDays((int) config('pulsar.billing.trial_days'))]);

        Schema::create('subscription_payments', function (Blueprint $table) {
            $table->id();
            $table->string('tenant_id');
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnUpdate()->cascadeOnDelete();
            $table->string('plan');
            $table->unsignedTinyInteger('months');
            $table->unsignedBigInteger('amount');
            $table->string('status')->default('pending');
            $table->string('method');
            $table->string('checkout_session_id')->nullable()->unique();
            $table->string('reference')->nullable();
            $table->string('notes')->nullable();
            $table->timestamp('period_start')->nullable();
            $table->timestamp('period_end')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->foreignId('recorded_by')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscription_payments');

        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['plan', 'trial_ends_at', 'paid_until', 'suspended_at', 'suspension_reason']);
        });
    }
};
