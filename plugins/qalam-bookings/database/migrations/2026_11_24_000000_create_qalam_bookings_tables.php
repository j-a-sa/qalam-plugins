<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_booking_services', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('slug', 160)->unique();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('duration')->default(30);
            $table->unsignedSmallInteger('buffer')->default(0);
            $table->unsignedSmallInteger('capacity')->default(1);
            $table->string('price', 60)->nullable();
            $table->unsignedBigInteger('price_amount')->nullable();
            $table->string('location', 200)->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('qalam_booking_events', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('slug', 200)->unique();
            $table->text('description')->nullable();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at')->nullable();
            $table->string('location', 200)->nullable();
            $table->unsignedInteger('capacity')->nullable();
            $table->string('price', 60)->nullable();
            $table->unsignedBigInteger('price_amount')->nullable();
            $table->string('cover', 500)->nullable();
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('qalam_bookings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('service_id')->nullable()->constrained('qalam_booking_services')->nullOnDelete();
            $table->foreignId('event_id')->nullable()->constrained('qalam_booking_events')->nullOnDelete();
            $table->string('title', 200);
            $table->dateTime('starts_at')->index();
            $table->dateTime('ends_at');
            $table->unsignedSmallInteger('seats')->default(1);
            $table->string('name', 120);
            $table->string('phone', 25);
            $table->string('email', 160)->nullable();
            $table->text('notes')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->string('token', 48)->unique();
            $table->string('locale', 8)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_bookings');
        Schema::dropIfExists('qalam_booking_events');
        Schema::dropIfExists('qalam_booking_services');
    }
};
