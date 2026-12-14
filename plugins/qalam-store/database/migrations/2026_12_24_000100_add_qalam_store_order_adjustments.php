<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qalam_store_orders', function (Blueprint $table) {
            $table->json('adjustments')->nullable();
            $table->unsignedBigInteger('prepaid')->default(0);
        });
    }

    public function down(): void
    {
        Schema::table('qalam_store_orders', function (Blueprint $table) {
            $table->dropColumn(['adjustments', 'prepaid']);
        });
    }
};
