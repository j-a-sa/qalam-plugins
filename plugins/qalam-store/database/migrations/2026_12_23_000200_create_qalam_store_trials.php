<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The free trials taken, by product and by the hashed, normalised email and phone that took them. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_store_trials', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('product_id');
            $table->unsignedBigInteger('order_id')->index();
            $table->string('kind', 10);
            $table->char('hash', 64);
            $table->timestamps();
            $table->index(['product_id', 'kind', 'hash']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_store_trials');
    }
};
