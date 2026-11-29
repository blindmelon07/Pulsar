<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Phase 4: fleet, agents, territories, routes, trips, deliveries, transfers, cycle counts,
     * field collections (on payments), cheques, remittances and agent targets.
     */
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('plate_number', 16)->unique();
            $table->string('name');
            $table->string('type', 16)->default('van');
            $table->unsignedInteger('capacity_kg')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('territories', function (Blueprint $table) {
            $table->id();
            $table->string('name')->unique();
            $table->string('description')->nullable();
            $table->timestamps();
        });

        Schema::create('areas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('territory_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->timestamps();

            $table->unique(['territory_id', 'name']);
        });

        Schema::table('customers', function (Blueprint $table) {
            $table->foreignId('area_id')->nullable()->after('address')->constrained()->nullOnDelete();
        });

        Schema::create('agents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->restrictOnDelete();
            $table->string('code', 32)->unique();
            $table->boolean('is_sales_agent')->default(false);
            $table->boolean('is_driver')->default(false);
            $table->boolean('is_collector')->default(false);
            $table->foreignId('territory_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('van_warehouse_id')->nullable()->constrained('warehouses')->nullOnDelete();
            $table->string('phone', 32)->nullable();
            $table->string('license_number', 32)->nullable();
            $table->decimal('commission_rate', 5, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('agent_targets', function (Blueprint $table) {
            $table->id();
            $table->foreignId('agent_id')->constrained()->cascadeOnDelete();
            $table->date('month');
            $table->decimal('sales_target', 12, 2)->default(0);
            $table->decimal('collection_target', 12, 2)->default(0);
            $table->timestamps();

            $table->unique(['agent_id', 'month']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('agent_id')->nullable()->after('user_id')->constrained()->nullOnDelete();
        });

        Schema::create('routes', function (Blueprint $table) {
            $table->id();
            $table->string('code', 32)->unique();
            $table->string('name');
            $table->foreignId('territory_id')->nullable()->constrained()->nullOnDelete();
            $table->json('visit_days');
            $table->text('notes')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('route_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('route_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('sequence');
            $table->timestamps();

            $table->unique(['route_id', 'customer_id']);
        });

        Schema::create('trips', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('route_id')->nullable()->constrained()->nullOnDelete();
            $table->date('trip_date');
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->foreignId('helper_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->foreignId('sales_agent_id')->nullable()->constrained('agents')->nullOnDelete();
            $table->string('status', 16)->default('planned');
            $table->timestamp('picked_at')->nullable();
            $table->timestamp('loaded_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->index(['trip_date', 'status']);
        });

        Schema::create('trip_stops', function (Blueprint $table) {
            $table->id();
            $table->foreignId('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->unsignedInteger('sequence');
            $table->string('status', 16)->default('pending');
            $table->timestamp('checked_in_at')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->unique(['trip_id', 'customer_id']);
        });

        Schema::create('deliveries', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('sale_id')->constrained()->restrictOnDelete();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $table->string('status', 24)->default('pending');
            $table->string('received_by')->nullable();
            $table->string('signature_path')->nullable();
            $table->string('photo_path')->nullable();
            $table->decimal('latitude', 10, 7)->nullable();
            $table->decimal('longitude', 10, 7)->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->string('failure_reason')->nullable();
            $table->foreignId('sale_return_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('returned_at')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamps();

            $table->index(['status', 'trip_id']);
        });

        Schema::create('delivery_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('delivery_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sale_item_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('delivered_quantity', 14, 3)->nullable();
            $table->timestamps();
        });

        Schema::create('stock_transfers', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('from_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->foreignId('to_warehouse_id')->constrained('warehouses')->restrictOnDelete();
            $table->string('status', 16)->default('draft');
            $table->foreignId('trip_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('dispatched_at')->nullable();
            $table->foreignId('dispatched_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('received_by')->nullable()->constrained('users')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_transfer_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_transfer_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('received_quantity', 14, 3)->nullable();
            $table->timestamps();
        });

        Schema::create('stock_counts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('warehouse_id')->constrained()->restrictOnDelete();
            $table->string('status', 16)->default('counting');
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->timestamp('submitted_at')->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('review_notes')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('stock_count_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('stock_count_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('system_quantity', 14, 3);
            $table->decimal('counted_quantity', 14, 3)->nullable();
            $table->timestamps();

            $table->unique(['stock_count_id', 'product_id']);
        });

        Schema::create('remittances', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->foreignId('agent_id')->constrained()->restrictOnDelete();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('register_cash_movement_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('cash_expected', 12, 2)->default(0);
            $table->decimal('cash_received', 12, 2)->default(0);
            $table->decimal('cheques_total', 12, 2)->default(0);
            $table->unsignedInteger('cheques_count')->default(0);
            $table->decimal('other_total', 12, 2)->default(0);
            $table->decimal('variance', 12, 2)->default(0);
            $table->string('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('cheques', function (Blueprint $table) {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->foreignId('received_by')->constrained('users')->restrictOnDelete();
            $table->string('bank', 64);
            $table->string('cheque_number', 32);
            $table->date('cheque_date');
            $table->decimal('amount', 12, 2);
            $table->string('status', 16)->default('pending');
            $table->timestamp('deposited_at')->nullable();
            $table->timestamp('cleared_at')->nullable();
            $table->timestamp('bounced_at')->nullable();
            $table->string('notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'cheque_date']);
        });

        Schema::table('payments', function (Blueprint $table) {
            $table->string('or_number', 32)->nullable()->after('reference');
            $table->foreignId('cheque_id')->nullable()->after('or_number')->constrained()->nullOnDelete();
            $table->foreignId('remittance_id')->nullable()->after('register_session_id')->constrained()->nullOnDelete();
            $table->decimal('latitude', 10, 7)->nullable()->after('notes');
            $table->decimal('longitude', 10, 7)->nullable()->after('latitude');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('remittance_id');
            $table->dropConstrainedForeignId('cheque_id');
            $table->dropColumn(['or_number', 'latitude', 'longitude']);
        });
        Schema::dropIfExists('cheques');
        Schema::dropIfExists('remittances');
        Schema::dropIfExists('stock_count_items');
        Schema::dropIfExists('stock_counts');
        Schema::dropIfExists('stock_transfer_items');
        Schema::dropIfExists('stock_transfers');
        Schema::dropIfExists('delivery_items');
        Schema::dropIfExists('deliveries');
        Schema::dropIfExists('trip_stops');
        Schema::dropIfExists('trips');
        Schema::dropIfExists('route_stops');
        Schema::dropIfExists('routes');
        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('agent_id');
        });
        Schema::dropIfExists('agent_targets');
        Schema::dropIfExists('agents');
        Schema::table('customers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('area_id');
        });
        Schema::dropIfExists('areas');
        Schema::dropIfExists('territories');
        Schema::dropIfExists('vehicles');
    }
};
