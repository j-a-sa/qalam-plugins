<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('qalam_payments_attempts')) {
            Schema::create('qalam_payments_attempts', function (Blueprint $table) {
                $table->id();
                $table->uuid('uuid')->unique();
                $table->unsignedBigInteger('order_id')->index();
                $table->string('gateway', 20);
                $table->string('brand', 20)->nullable();
                $table->string('remote_id', 120)->nullable();
                $table->string('payment_id', 120)->nullable();
                $table->unsignedBigInteger('amount');
                $table->string('currency', 3);
                $table->string('status', 20)->default('created');
                $table->text('url')->nullable();
                $table->timestamps();
                $table->index(['gateway', 'remote_id']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_payments_attempts');
    }
};
