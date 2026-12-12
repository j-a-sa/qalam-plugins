<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_store_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->string('token', 48)->unique();
            $table->unsignedBigInteger('product_id')->nullable()->index();
            $table->unsignedBigInteger('variant_id')->nullable();
            $table->string('name', 200);
            $table->string('sku', 80)->nullable();
            $table->unsignedInteger('quantity')->default(1);
            $table->unsignedBigInteger('price');
            $table->string('interval', 20);
            $table->unsignedInteger('renewals_limit')->nullable();
            $table->unsignedInteger('renewals_count')->default(0);
            $table->string('status', 20)->default('active')->index();
            $table->boolean('cancel_at_period_end')->default(false);
            $table->timestamp('next_payment_at')->nullable()->index();
            $table->string('payment_method', 30);
            $table->string('customer_name', 120);
            $table->string('email', 160)->nullable();
            $table->string('phone', 25);
            $table->json('address');
            $table->string('locale', 8)->nullable();
            $table->unsignedBigInteger('original_order_id')->unique();
            $table->string('card_gateway', 30)->nullable();
            $table->text('card_token')->nullable();
            $table->json('notices')->nullable();
            $table->unsignedTinyInteger('charge_tries')->default(0);
            $table->timestamp('last_charge_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_store_subscriptions');
    }
};
