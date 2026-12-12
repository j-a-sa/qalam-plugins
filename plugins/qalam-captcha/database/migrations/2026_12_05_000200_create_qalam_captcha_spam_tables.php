<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_captcha_spam_hashes', function (Blueprint $table) {
            $table->id();
            $table->char('hash', 64);
            $table->string('context', 40);
            $table->timestamp('created_at')->nullable()->index();
            $table->index(['hash', 'created_at']);
        });

        Schema::create('qalam_captcha_spam_log', function (Blueprint $table) {
            $table->id();
            $table->string('context', 40)->index();
            $table->string('action', 10);
            $table->string('reasons', 255)->nullable();
            $table->unsignedSmallInteger('score')->default(0);
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_captcha_spam_log');
        Schema::dropIfExists('qalam_captcha_spam_hashes');
    }
};
