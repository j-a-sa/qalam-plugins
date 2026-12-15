<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_kb_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('slug', 140)->unique();
            $table->string('description', 300)->nullable();
            $table->string('locale', 10)->nullable()->index();
            $table->integer('sort')->default(0);
            $table->timestamps();
        });

        Schema::create('qalam_kb_articles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('category_id')->nullable()->constrained('qalam_kb_categories')->nullOnDelete();
            $table->string('title', 200);
            $table->string('slug', 220)->unique();
            $table->string('summary', 300)->nullable();
            $table->json('body')->nullable();
            $table->longText('search_text')->nullable();
            $table->string('locale', 10)->nullable()->index();
            $table->boolean('is_published')->default(true)->index();
            $table->timestamp('published_at')->nullable();
            $table->integer('sort')->default(0);
            $table->unsignedInteger('views')->default(0);
            $table->unsignedInteger('helpful_yes')->default(0);
            $table->unsignedInteger('helpful_no')->default(0);
            $table->timestamps();
        });

        Schema::create('qalam_kb_feedback', function (Blueprint $table) {
            $table->id();
            $table->foreignId('article_id')->constrained('qalam_kb_articles')->cascadeOnDelete();
            $table->boolean('helpful');
            $table->string('comment', 1000)->nullable();
            $table->string('locale', 10)->nullable();
            $table->string('fingerprint', 64)->index();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_kb_feedback');
        Schema::dropIfExists('qalam_kb_articles');
        Schema::dropIfExists('qalam_kb_categories');
    }
};
