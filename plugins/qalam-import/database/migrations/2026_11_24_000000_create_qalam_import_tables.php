<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_import_runs', function (Blueprint $table) {
            $table->id();
            $table->string('source', 30);
            $table->string('origin', 500)->nullable();
            $table->string('status', 20)->default('running');
            $table->json('counts')->nullable();
            $table->text('log')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_import_media', function (Blueprint $table) {
            $table->id();
            $table->foreignId('run_id')->constrained('qalam_import_runs')->cascadeOnDelete();
            $table->unsignedBigInteger('post_id')->index();
            $table->string('url', 1000);
            $table->boolean('featured')->default(false);
            $table->unsignedBigInteger('media_id')->nullable();
            $table->string('status', 12)->default('pending')->index();
            $table->string('error', 255)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_import_media');
        Schema::dropIfExists('qalam_import_runs');
    }
};
