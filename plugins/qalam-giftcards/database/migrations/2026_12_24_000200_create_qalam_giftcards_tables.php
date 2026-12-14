<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_giftcards_cards', function (Blueprint $table) {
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

        Schema::create('qalam_giftcards_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('card_id')->constrained('qalam_giftcards_cards')->cascadeOnDelete();
            $table->unsignedBigInteger('order_id')->nullable()->index();
            $table->string('type', 20);
            $table->bigInteger('amount');
            $table->unsignedBigInteger('balance_after');
            $table->string('note', 300)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('qalam_giftcards_products', function (Blueprint $table) {
            $table->unsignedBigInteger('product_id')->primary();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_giftcards_products');
        Schema::dropIfExists('qalam_giftcards_entries');
        Schema::dropIfExists('qalam_giftcards_cards');
    }
};
