<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_store_products', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200);
            $table->string('slug', 200)->unique();
            $table->string('sku', 80)->nullable();
            $table->string('category', 80)->nullable()->index();
            $table->unsignedBigInteger('price');
            $table->unsignedBigInteger('compare_price')->nullable();
            $table->integer('stock')->nullable();
            $table->string('cover', 500)->nullable();
            $table->json('images')->nullable();
            $table->string('summary', 300)->nullable();
            $table->text('description')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->integer('sort')->default(0);
            $table->timestamps();
            $table->unsignedBigInteger('download_id')->nullable();
            $table->string('subscription_interval', 20)->nullable();
            $table->unsignedInteger('subscription_renewals')->nullable();
            $table->unsignedBigInteger('subscription_signup_fee')->default(0);
            $table->unsignedSmallInteger('subscription_trial_days')->default(0);
            $table->decimal('weight', 8, 3)->nullable();
        });

        Schema::create('qalam_store_orders', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->nullable()->unique();
            $table->string('token', 48)->unique();
            $table->string('status', 20)->default('pending')->index();
            $table->string('payment_method', 30);
            $table->string('payment_status', 20)->default('unpaid')->index();
            $table->string('payment_reference', 120)->nullable();
            $table->string('customer_name', 120);
            $table->string('email', 160)->nullable();
            $table->string('phone', 25);
            $table->json('address');
            $table->text('notes')->nullable();
            $table->unsignedBigInteger('subtotal');
            $table->unsignedBigInteger('shipping')->default(0);
            $table->unsignedBigInteger('fees')->default(0);
            $table->unsignedBigInteger('vat')->default(0);
            $table->unsignedBigInteger('total');
            $table->decimal('vat_rate', 5, 2)->default(0);
            $table->boolean('prices_include_vat')->default(true);
            $table->string('seller_name', 200)->nullable();
            $table->string('seller_vat', 20)->nullable();
            $table->string('locale', 8)->nullable();
            $table->string('admin_notes', 1000)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamps();
            $table->string('coupon_code', 40)->nullable();
            $table->unsignedBigInteger('discount')->default(0);
            $table->timestamp('coupon_returned_at')->nullable();
            $table->string('tracking_carrier', 60)->nullable();
            $table->string('tracking_number', 80)->nullable();
            $table->string('tracking_url', 500)->nullable();
            $table->unsignedBigInteger('subscription_id')->nullable();
            $table->unsignedInteger('renewal_period')->nullable();
            $table->json('subscription_terms')->nullable();
            $table->string('shipment_carrier', 20)->nullable()->index();
            $table->string('shipment_label', 500)->nullable();
            $table->string('shipment_status', 20)->nullable()->index();
            $table->string('shipment_status_text', 200)->nullable();
            $table->timestamp('shipment_created_at')->nullable();
            $table->timestamp('shipment_tracked_at')->nullable();
            $table->unique(['subscription_id', 'renewal_period']);
        });

        Schema::create('qalam_store_order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('qalam_store_orders')->cascadeOnDelete();
            $table->unsignedBigInteger('product_id')->nullable()->index();
            $table->string('name', 200);
            $table->string('sku', 80)->nullable();
            $table->unsignedBigInteger('unit_price');
            $table->unsignedInteger('quantity');
            $table->unsignedBigInteger('total');
            $table->unsignedBigInteger('discount')->default(0);
            $table->unsignedBigInteger('variant_id')->nullable()->index();
            $table->unsignedBigInteger('download_id')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_store_order_items');
        Schema::dropIfExists('qalam_store_orders');
        Schema::dropIfExists('qalam_store_products');
    }
};
