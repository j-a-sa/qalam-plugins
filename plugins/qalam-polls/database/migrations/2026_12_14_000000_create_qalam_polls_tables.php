<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_polls', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->string('slug', 200)->unique();
            $table->string('kind', 10)->default('poll');
            $table->text('intro')->nullable();
            $table->json('questions');
            $table->string('results', 10)->default('after');
            $table->string('limit', 10)->default('browser');
            $table->text('thanks')->nullable();
            $table->timestamp('closes_at')->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('responses_count')->default(0);
            $table->timestamps();
        });

        Schema::create('qalam_poll_responses', function (Blueprint $table) {
            $table->id();
            $table->foreignId('poll_id')->constrained('qalam_polls')->cascadeOnDelete();
            $table->json('answers');
            $table->unsignedSmallInteger('score')->nullable();
            $table->string('voter', 64)->index();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_poll_responses');
        Schema::dropIfExists('qalam_polls');
    }
};
