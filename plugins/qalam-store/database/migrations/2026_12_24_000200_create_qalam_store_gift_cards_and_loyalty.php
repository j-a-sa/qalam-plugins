<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qalam_store_products', function (Blueprint $table) {
            $table->boolean('is_gift_card')->default(false);
        });

        Schema::table('qalam_store_order_items', function (Blueprint $table) {
            $table->string('tax_category', 1)->default('S');
        });

        Schema::create('qalam_store_giftcards', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 10)->default('gift');
            $table->text('code');
            $table->string('code_hash', 64)->unique();
            $table->string('last4', 4);
            $table->string('email', 160)->nullable()->index();
            $table->string('recipient_name', 120)->nullable();
            $table->string('sender_name', 120)->nullable();
            $table->string('message', 500)->nullable();
            $table->unsignedBigInteger('initial')->default(0);
            $table->unsignedBigInteger('balance')->default(0);
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->unsignedBigInteger('order_item_id')->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_store_giftcard_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('card_id')->constrained('qalam_store_giftcards')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->string('type', 20);
            $table->bigInteger('amount');
            $table->unsignedBigInteger('balance_after');
            $table->string('note', 300)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('qalam_store_loyalty_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id')->unique();
            $table->bigInteger('points')->default(0);
            $table->string('referral_code', 12)->unique();
            $table->unsignedBigInteger('referred_by')->nullable()->index();
            $table->timestamp('referral_rewarded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_store_loyalty_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('order_id')->primary();
            $table->unsignedBigInteger('member_id')->index();
            $table->unsignedBigInteger('points_used')->default(0);
            $table->unsignedBigInteger('points_earned')->default(0);
            $table->timestamp('used_returned_at')->nullable();
            $table->timestamp('earned_reversed_at')->nullable();
        });

        Schema::create('qalam_store_loyalty_entries', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id')->index();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->string('type', 20);
            $table->bigInteger('points');
            $table->bigInteger('balance_after');
            $table->string('note', 300)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_store_loyalty_entries');
        Schema::dropIfExists('qalam_store_loyalty_orders');
        Schema::dropIfExists('qalam_store_loyalty_accounts');
        Schema::dropIfExists('qalam_store_giftcard_entries');
        Schema::dropIfExists('qalam_store_giftcards');

        Schema::table('qalam_store_order_items', function (Blueprint $table) {
            $table->dropColumn('tax_category');
        });

        Schema::table('qalam_store_products', function (Blueprint $table) {
            $table->dropColumn('is_gift_card');
        });
    }
};
