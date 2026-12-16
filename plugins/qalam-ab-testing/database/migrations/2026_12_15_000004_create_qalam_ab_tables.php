<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_ab_tests', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('page_path', 300);
            $table->string('variant_path', 300);
            $table->unsignedTinyInteger('split')->default(50);
            $table->string('goal_type', 10)->default('page');
            $table->string('goal_path', 300)->nullable();
            $table->string('status', 10)->default('draft')->index();
            $table->string('winner', 1)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('ended_at')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_ab_visitors', function (Blueprint $table) {
            $table->id();
            $table->foreignId('test_id')->constrained('qalam_ab_tests')->cascadeOnDelete();
            $table->char('visitor', 64);
            $table->char('variant', 1);
            $table->timestamp('created_at')->nullable();
            $table->timestamp('converted_at')->nullable();
            $table->unique(['test_id', 'visitor']);
            $table->index(['test_id', 'variant']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_ab_visitors');
        Schema::dropIfExists('qalam_ab_tests');
    }
};
