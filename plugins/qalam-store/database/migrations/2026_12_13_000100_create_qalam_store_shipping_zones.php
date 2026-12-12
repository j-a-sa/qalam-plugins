<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_store_shipping_zones', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->json('cities');
            $table->unsignedBigInteger('fee')->default(0);
            $table->unsignedBigInteger('free_over')->nullable();
            $table->string('delivery', 80)->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->string('rate_carrier', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_store_shipping_zones');
    }
};
