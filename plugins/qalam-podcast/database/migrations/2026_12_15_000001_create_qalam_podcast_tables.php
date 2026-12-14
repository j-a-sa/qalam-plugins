<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_podcast_episodes', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('slug', 200)->unique();
            $table->string('summary', 500)->nullable();
            $table->longText('notes')->nullable();
            $table->string('audio_path', 300)->nullable();
            $table->string('audio_url', 1000)->nullable();
            $table->string('audio_type', 40)->default('audio/mpeg');
            $table->unsignedBigInteger('audio_bytes')->default(0);
            $table->unsignedInteger('duration')->default(0);
            $table->unsignedSmallInteger('season')->nullable();
            $table->unsignedSmallInteger('number')->nullable();
            $table->string('episode_type', 8)->default('full');
            $table->boolean('explicit')->default(false);
            $table->string('image', 300)->nullable();
            $table->string('guid', 64)->unique();
            $table->boolean('is_published')->default(true);
            $table->timestamp('published_at')->nullable()->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_podcast_episodes');
    }
};
