<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_loyalty_accounts', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('member_id')->unique();
            $table->bigInteger('points')->default(0);
            $table->string('referral_code', 12)->unique();
            $table->unsignedBigInteger('referred_by')->nullable()->index();
            $table->timestamp('referral_rewarded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_loyalty_orders', function (Blueprint $table) {
            $table->unsignedBigInteger('order_id')->primary();
            $table->unsignedBigInteger('member_id')->index();
            $table->unsignedBigInteger('points_used')->default(0);
            $table->unsignedBigInteger('points_earned')->default(0);
            $table->timestamp('used_returned_at')->nullable();
            $table->timestamp('earned_reversed_at')->nullable();
        });

        Schema::create('qalam_loyalty_entries', function (Blueprint $table) {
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
        Schema::dropIfExists('qalam_loyalty_entries');
        Schema::dropIfExists('qalam_loyalty_orders');
        Schema::dropIfExists('qalam_loyalty_accounts');
    }
};
