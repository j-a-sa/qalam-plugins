<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_ads', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('zone', 40)->index();
            $table->string('type', 10)->default('image');
            $table->string('image', 500)->nullable();
            $table->string('image_mobile', 500)->nullable();
            $table->string('alt', 200)->nullable();
            $table->string('link', 1000)->nullable();
            $table->text('html')->nullable();
            $table->boolean('new_tab')->default(true);
            $table->string('locale', 8)->nullable();
            $table->unsignedSmallInteger('weight')->default(1);
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('impressions')->default(0);
            $table->unsignedBigInteger('clicks')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_ads');
    }
};
