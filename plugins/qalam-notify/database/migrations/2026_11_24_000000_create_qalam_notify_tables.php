<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_notify_automations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('trigger', 60)->index();
            $table->string('channel', 12);
            $table->string('recipient', 12)->default('customer');
            $table->string('custom_to', 300)->nullable();
            $table->string('subject', 200)->nullable();
            $table->text('message')->nullable();
            $table->string('template', 120)->nullable();
            $table->string('template_language', 12)->nullable();
            $table->string('template_params', 500)->nullable();
            $table->string('form_slug', 120)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('sent')->default(0);
            $table->timestamps();
        });

        Schema::create('qalam_notify_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('automation_id')->nullable()->constrained('qalam_notify_automations')->nullOnDelete();
            $table->string('channel', 12);
            $table->string('to', 160);
            $table->text('body')->nullable();
            $table->boolean('ok')->default(true);
            $table->string('error', 500)->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_notify_log');
        Schema::dropIfExists('qalam_notify_automations');
    }
};
