<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_store_variants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('product_id')->constrained('qalam_store_products')->cascadeOnDelete();
            $table->string('name', 120);
            $table->string('sku', 80)->nullable();
            $table->unsignedBigInteger('price')->nullable();
            $table->integer('stock')->nullable();
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->index(['product_id', 'sort']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_store_variants');
    }
};
