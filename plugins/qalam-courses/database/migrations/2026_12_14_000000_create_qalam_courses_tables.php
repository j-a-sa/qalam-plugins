<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_courses', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('slug', 200)->unique();
            $table->string('summary', 500)->nullable();
            $table->longText('description')->nullable();
            $table->string('image', 500)->nullable();
            $table->string('level', 16)->nullable();
            $table->json('plan_ids')->nullable();
            $table->boolean('certificate')->default(true);
            $table->boolean('is_active')->default(true);
            $table->integer('sort')->default(0);
            $table->unsignedInteger('lessons_count')->default(0);
            $table->unsignedInteger('enrollments_count')->default(0);
            $table->timestamps();
        });

        Schema::create('qalam_course_lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('qalam_courses')->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('slug', 200);
            $table->longText('body')->nullable();
            $table->string('video_url', 500)->nullable();
            $table->unsignedSmallInteger('minutes')->nullable();
            $table->boolean('is_preview')->default(false);
            $table->json('quiz')->nullable();
            $table->unsignedTinyInteger('pass_mark')->default(70);
            $table->integer('sort')->default(0);
            $table->timestamps();
            $table->unique(['course_id', 'slug']);
        });

        Schema::create('qalam_course_enrollments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('course_id')->constrained('qalam_courses')->cascadeOnDelete();
            $table->foreignId('member_id')->constrained('qalam_members')->cascadeOnDelete();
            $table->json('completed')->nullable();
            $table->json('scores')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->string('certificate_code', 16)->nullable()->unique();
            $table->timestamps();
            $table->unique(['course_id', 'member_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_course_enrollments');
        Schema::dropIfExists('qalam_course_lessons');
        Schema::dropIfExists('qalam_courses');
    }
};
