<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('slug', 200)->unique();
            $table->string('department', 80)->nullable()->index();
            $table->string('location', 120)->nullable();
            $table->string('type', 12)->default('full_time');
            $table->string('workplace', 8)->default('onsite');
            $table->text('summary')->nullable();
            $table->longText('description')->nullable();
            $table->string('salary', 120)->nullable();
            $table->timestamp('closes_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('sort')->default(0);
            $table->unsignedInteger('applications_count')->default(0);
            $table->timestamps();
        });

        Schema::create('qalam_job_applications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('job_id')->constrained('qalam_jobs')->cascadeOnDelete();
            $table->string('name', 150);
            $table->string('email', 190)->index();
            $table->string('phone', 30)->nullable();
            $table->string('link', 300)->nullable();
            $table->text('cover')->nullable();
            $table->string('cv_path', 300)->nullable();
            $table->string('cv_name', 160)->nullable();
            $table->string('status', 12)->default('new')->index();
            $table->text('notes')->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->string('locale', 10)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_job_applications');
        Schema::dropIfExists('qalam_jobs');
    }
};
