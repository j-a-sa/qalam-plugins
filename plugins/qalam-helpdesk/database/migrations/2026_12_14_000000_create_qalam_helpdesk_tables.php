<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_tickets', function (Blueprint $table) {
            $table->id();
            $table->string('reference', 16)->unique();
            $table->text('access_key');
            $table->string('subject', 200);
            $table->string('name', 150);
            $table->string('email', 190)->index();
            $table->string('category', 80)->nullable();
            $table->string('priority', 8)->default('normal');
            $table->string('status', 10)->default('open')->index();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->string('locale', 10)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('last_reply_at')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_ticket_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained('qalam_tickets')->cascadeOnDelete();
            $table->string('author', 10);
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->boolean('internal')->default(false);
            $table->string('file_path', 300)->nullable();
            $table->string('file_name', 160)->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_ticket_messages');
        Schema::dropIfExists('qalam_tickets');
    }
};
