<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_member_plans', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 120)->unique();
            $table->string('price', 60)->nullable();
            $table->boolean('is_free')->default(true);
            $table->unsignedInteger('duration_days')->nullable();
            $table->string('summary', 300)->nullable();
            $table->json('features')->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('is_featured')->default(false);
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('qalam_members', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('email', 160)->unique();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('phone', 25)->nullable();
            $table->string('password');
            $table->foreignId('plan_id')->nullable()->constrained('qalam_member_plans')->nullOnDelete();
            $table->unsignedBigInteger('requested_plan_id')->nullable()->index();
            $table->json('free_plans_used')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->timestamp('expires_at')->nullable();
            $table->string('locale', 8)->nullable();
            $table->rememberToken();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_member_rules', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('post_id')->unique();
            $table->json('plan_ids')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_member_password_resets', function (Blueprint $table) {
            $table->string('email', 160)->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_member_password_resets');
        Schema::dropIfExists('qalam_member_rules');
        Schema::dropIfExists('qalam_members');
        Schema::dropIfExists('qalam_member_plans');
    }
};
