<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_forms_forms', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug', 80)->unique();
            $table->json('fields');
            $table->string('notify_email')->nullable();
            $table->json('submit_labels')->nullable();
            $table->json('success_messages')->nullable();
            $table->string('redirect_url')->nullable();
            $table->boolean('store_submissions')->default(true);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
            $table->string('webhook_url', 500)->nullable();
            $table->string('webhook_secret', 64)->nullable();
            $table->json('payment')->nullable();
        });

        Schema::create('qalam_forms_submissions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('form_id')->constrained('qalam_forms_forms')->cascadeOnDelete();
            $table->json('data');
            $table->string('page_url', 500)->nullable();
            $table->char('ip_hash', 64)->nullable();
            $table->string('user_agent', 255)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
            $table->string('payment_status', 20)->nullable()->index();
            $table->unsignedBigInteger('amount')->nullable();
            $table->string('currency', 3)->nullable();
            $table->string('payment_reference', 120)->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->string('token', 64)->nullable();
            $table->string('locale', 10)->nullable();
            $table->index(['form_id', 'created_at']);
        });

        Schema::create('qalam_forms_payments', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->foreignId('submission_id')->constrained('qalam_forms_submissions')->cascadeOnDelete();
            $table->string('gateway', 20);
            $table->string('brand', 20)->nullable();
            $table->string('remote_id', 120)->nullable();
            $table->string('payment_id', 120)->nullable();
            $table->unsignedBigInteger('amount');
            $table->string('currency', 3);
            $table->string('status', 20)->default('created');
            $table->text('url')->nullable();
            $table->timestamps();
            $table->index(['gateway', 'remote_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_forms_payments');
        Schema::dropIfExists('qalam_forms_submissions');
        Schema::dropIfExists('qalam_forms_forms');
    }
};
