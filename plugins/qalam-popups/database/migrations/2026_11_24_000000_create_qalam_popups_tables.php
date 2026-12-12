<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_popups', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('layout', 12)->default('modal');
            $table->string('image', 500)->nullable();
            $table->string('goal', 12)->default('email');
            $table->string('link', 1000)->nullable();
            $table->string('coupon', 60)->nullable();
            $table->json('texts')->nullable();
            $table->string('trigger', 12)->default('delay');
            $table->unsignedSmallInteger('trigger_value')->default(5);
            $table->unsignedSmallInteger('frequency_days')->default(7);
            $table->text('include_paths')->nullable();
            $table->text('exclude_paths')->nullable();
            $table->json('devices')->nullable();
            $table->string('locale', 8)->nullable();
            $table->string('color', 9)->nullable();
            $table->timestamp('starts_at')->nullable();
            $table->timestamp('ends_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedBigInteger('views')->default(0);
            $table->unsignedBigInteger('conversions')->default(0);
            $table->timestamps();
        });

        Schema::create('qalam_popup_leads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('popup_id')->nullable()->constrained('qalam_popups')->nullOnDelete();
            $table->string('email', 160)->index();
            $table->string('name', 120)->nullable();
            $table->string('page', 500)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_popup_leads');
        Schema::dropIfExists('qalam_popups');
    }
};
