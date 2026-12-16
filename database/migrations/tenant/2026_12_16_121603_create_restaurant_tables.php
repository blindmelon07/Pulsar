<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Restaurant and bar mode: menu setup, recipes, modifiers, tables and orders (open tabs) with kitchen tickets.
     */
    public function up(): void
    {
        Schema::table('products', function (Blueprint $table) {
            $table->boolean('track_stock')->default(true);
            $table->boolean('show_on_menu')->default(true);
            $table->string('kitchen_station', 16)->nullable();
        });

        Schema::create('recipe_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();
            $table->foreignId('ingredient_id')->constrained('products')->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->timestamps();

            $table->unique(['product_id', 'ingredient_id']);
        });

        Schema::create('modifier_groups', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedTinyInteger('min_select')->default(0);
            $table->unsignedTinyInteger('max_select')->default(1);
            $table->timestamps();
        });

        Schema::create('modifier_options', function (Blueprint $table) {
            $table->id();
            $table->foreignId('modifier_group_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->decimal('price', 12, 2)->default(0);
            $table->foreignId('ingredient_id')->nullable()->constrained('products')->restrictOnDelete();
            $table->decimal('ingredient_quantity', 14, 3)->nullable();
            $table->unsignedSmallInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('modifier_group_product', function (Blueprint $table) {
            $table->foreignId('modifier_group_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->cascadeOnDelete();

            $table->primary(['modifier_group_id', 'product_id']);
        });

        Schema::create('dining_tables', function (Blueprint $table) {
            $table->id();
            $table->string('name', 50)->unique();
            $table->string('area', 50)->nullable();
            $table->unsignedSmallInteger('seats')->default(4);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('dining_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 32)->unique();
            $table->string('type', 16);
            $table->string('status', 16)->default('open');
            $table->foreignId('dining_table_id')->nullable()->constrained()->restrictOnDelete();
            $table->string('name', 100)->nullable();
            $table->unsignedSmallInteger('guests')->nullable();
            $table->decimal('service_charge_percent', 5, 2)->default(0);
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->dateTime('opened_at');
            $table->timestamp('closed_at')->nullable();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'dining_table_id']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->foreignId('dining_order_id')->nullable()->constrained()->nullOnDelete();
            $table->decimal('service_charge', 12, 2)->default(0);
        });

        Schema::create('dining_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('dining_order_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->foreignId('product_unit_id')->nullable()->constrained()->nullOnDelete();
            $table->string('unit_name', 32);
            $table->decimal('conversion_factor', 12, 3)->default(1);
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_price', 12, 2);
            $table->json('modifiers')->nullable();
            $table->string('notes')->nullable();
            $table->string('station', 16)->nullable();
            $table->string('status', 16)->default('new');
            $table->unsignedSmallInteger('round')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('sale_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('cancelled_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('cancel_reason')->nullable();
            $table->timestamps();

            $table->index(['status', 'station']);
        });

        Schema::table('sale_items', function (Blueprint $table) {
            $table->json('modifiers')->nullable();
            $table->string('notes')->nullable();
            // False when the product itself did not leave stock: made from a recipe, or not stock-tracked.
            $table->boolean('deducts_stock')->default(true);
        });

        Schema::create('sale_item_ingredients', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sale_item_id')->constrained()->cascadeOnDelete();
            $table->foreignId('product_id')->constrained()->restrictOnDelete();
            $table->decimal('quantity', 14, 3);
            $table->decimal('unit_cost', 12, 2)->default(0);
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('sale_item_ingredients');

        Schema::table('sale_items', function (Blueprint $table) {
            $table->dropColumn(['modifiers', 'notes', 'deducts_stock']);
        });

        Schema::dropIfExists('dining_order_items');

        Schema::table('sales', function (Blueprint $table) {
            $table->dropConstrainedForeignId('dining_order_id');
            $table->dropColumn('service_charge');
        });

        Schema::dropIfExists('dining_orders');
        Schema::dropIfExists('dining_tables');
        Schema::dropIfExists('modifier_group_product');
        Schema::dropIfExists('modifier_options');
        Schema::dropIfExists('modifier_groups');
        Schema::dropIfExists('recipe_items');

        Schema::table('products', function (Blueprint $table) {
            $table->dropColumn(['track_stock', 'show_on_menu', 'kitchen_station']);
        });
    }
};
