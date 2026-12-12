<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_chat_conversations', function (Blueprint $table) {
            $table->id();
            $table->string('token', 48)->unique();
            $table->string('status', 12)->default('bot')->index();
            $table->string('name', 120)->nullable();
            $table->string('contact', 160)->nullable();
            $table->string('locale', 8)->nullable();
            $table->string('page', 500)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('last_message_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('qalam_chat_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('conversation_id')->constrained('qalam_chat_conversations')->cascadeOnDelete();
            $table->string('role', 10);
            $table->text('body');
            $table->json('sources')->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_chat_messages');
        Schema::dropIfExists('qalam_chat_conversations');
    }
};
