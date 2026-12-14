<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_push_subscriptions', function (Blueprint $table) {
            $table->id();
            $table->text('endpoint');
            $table->char('endpoint_hash', 64)->unique();
            $table->string('p256dh', 120);
            $table->string('auth', 40);
            $table->string('locale', 8)->nullable()->index();
            $table->unsignedTinyInteger('failures')->default(0);
            $table->timestamps();
        });

        Schema::create('qalam_push_messages', function (Blueprint $table) {
            $table->id();
            $table->string('title', 120);
            $table->string('body', 300)->nullable();
            $table->string('url', 500)->nullable();
            $table->string('locale', 8)->nullable();
            $table->unsignedBigInteger('post_id')->nullable()->unique();
            $table->string('status', 10)->default('queued')->index();
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_push_messages');
        Schema::dropIfExists('qalam_push_subscriptions');
    }
};
