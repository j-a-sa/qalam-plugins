<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_inv_warehouses', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('code', 20)->nullable()->unique();
            $table->unsignedBigInteger('branch_id')->nullable()->index();
            $table->boolean('is_online')->default(false);
            $table->string('address', 300)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('qalam_inv_suppliers', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200);
            $table->string('contact_name', 160)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('vat', 20)->nullable();
            $table->string('city', 80)->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_inv_items', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200);
            $table->string('sku', 80)->nullable()->unique();
            $table->string('unit', 40)->nullable();
            $table->decimal('cost', 14, 2)->default(0);
            $table->unsignedInteger('reorder_level')->default(0);
            $table->foreignId('supplier_id')->nullable()->constrained('qalam_inv_suppliers')->nullOnDelete();
            $table->unsignedBigInteger('store_product_id')->nullable()->index();
            $table->unsignedBigInteger('store_variant_id')->nullable()->index();
            $table->boolean('is_active')->default(true);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_inv_stock', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('qalam_inv_items')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('qalam_inv_warehouses')->cascadeOnDelete();
            $table->integer('quantity')->default(0);
            $table->timestamps();
            $table->unique(['item_id', 'warehouse_id']);
        });

        Schema::create('qalam_inv_purchase_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->foreignId('supplier_id')->constrained('qalam_inv_suppliers')->restrictOnDelete();
            $table->foreignId('warehouse_id')->constrained('qalam_inv_warehouses')->restrictOnDelete();
            $table->string('status', 12)->default('draft')->index();
            $table->date('order_date');
            $table->date('expected_date')->nullable();
            $table->decimal('total', 14, 2)->default(0);
            $table->text('notes')->nullable();
            $table->timestamp('ordered_at')->nullable();
            $table->timestamp('received_at')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('qalam_inv_po_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_order_id')->constrained('qalam_inv_purchase_orders')->cascadeOnDelete();
            $table->foreignId('item_id')->constrained('qalam_inv_items')->restrictOnDelete();
            $table->unsignedInteger('quantity');
            $table->unsignedInteger('received')->default(0);
            $table->decimal('unit_cost', 14, 2)->default(0);
            $table->unsignedInteger('sort')->default(0);
        });

        Schema::create('qalam_inv_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('qalam_inv_items')->cascadeOnDelete();
            $table->foreignId('warehouse_id')->constrained('qalam_inv_warehouses')->cascadeOnDelete();
            $table->integer('change');
            $table->integer('balance');
            $table->string('kind', 16)->index();
            $table->string('reference', 60)->nullable();
            $table->unsignedBigInteger('purchase_order_id')->nullable()->index();
            $table->string('note', 300)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        foreach (['qalam_inv_movements', 'qalam_inv_po_items', 'qalam_inv_purchase_orders', 'qalam_inv_stock', 'qalam_inv_items', 'qalam_inv_suppliers', 'qalam_inv_warehouses'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
