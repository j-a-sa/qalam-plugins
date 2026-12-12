<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_comments', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('post_id')->index();
            $table->foreignId('parent_id')->nullable()->constrained('qalam_comments')->cascadeOnDelete();
            $table->string('name', 80);
            $table->string('email', 160)->nullable()->index();
            $table->text('body');
            $table->string('status', 12)->default('pending')->index();
            $table->string('spam_reasons', 255)->nullable();
            $table->boolean('is_staff')->default(false);
            $table->string('ip_hash', 64)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_comments');
    }
};
