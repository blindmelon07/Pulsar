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
        Schema::create('date_change_requests', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_id')->constrained()->cascadeOnDelete();
            $table->foreignId('requested_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('current_sold_at');
            $table->date('requested_date');
            $table->string('reason');
            $table->string('status', 16)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_notes')->nullable();
            $table->timestamps();

            $table->index('status');
        });

        Schema::create('register_session_corrections', function (Blueprint $table) {
            $table->id();
            $table->foreignId('register_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->decimal('previous_counted_cash', 12, 2);
            $table->decimal('counted_cash', 12, 2);
            $table->json('previous_breakdown')->nullable();
            $table->json('cash_breakdown');
            $table->string('reason');
            $table->timestamps();
        });

        Schema::table('sale_returns', function (Blueprint $table) {
            $table->foreignId('exchange_sale_id')->nullable()->after('sale_id')->constrained('sales')->nullOnDelete();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('sale_returns', function (Blueprint $table) {
            $table->dropConstrainedForeignId('exchange_sale_id');
        });

        Schema::dropIfExists('register_session_corrections');
        Schema::dropIfExists('date_change_requests');
    }
};
