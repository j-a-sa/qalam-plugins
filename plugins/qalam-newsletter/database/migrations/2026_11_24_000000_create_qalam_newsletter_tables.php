<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_newsletter_subscribers', function (Blueprint $table) {
            $table->id();
            $table->string('email', 160)->unique();
            $table->string('name', 120)->nullable();
            $table->string('locale', 8)->nullable();
            $table->string('status', 16)->default('pending')->index();
            $table->string('token', 64)->unique();
            $table->string('source', 120)->nullable();
            $table->string('ip_hash', 64)->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->timestamp('unsubscribed_at')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_newsletter_campaigns', function (Blueprint $table) {
            $table->id();
            $table->string('subject', 200);
            $table->string('preheader', 200)->nullable();
            $table->longText('body');
            $table->string('locale', 8)->nullable();
            $table->string('status', 16)->default('draft')->index();
            $table->timestamp('scheduled_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->unsignedInteger('recipients')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->string('audience_type', 16)->default('all');
            $table->json('tag_ids')->nullable();
            $table->unsignedBigInteger('segment_id')->nullable()->index();
            $table->string('template', 16)->default('branded');
            $table->timestamps();
        });

        Schema::create('qalam_newsletter_deliveries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('campaign_id')->constrained('qalam_newsletter_campaigns')->cascadeOnDelete();
            $table->foreignId('subscriber_id')->constrained('qalam_newsletter_subscribers')->cascadeOnDelete();
            $table->boolean('ok')->default(true);
            $table->string('error', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['campaign_id', 'subscriber_id']);
        });

        Schema::create('qalam_newsletter_tags', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('slug', 80)->unique();
            $table->timestamps();
        });

        Schema::create('qalam_newsletter_subscriber_tag', function (Blueprint $table) {
            $table->foreignId('subscriber_id')->constrained('qalam_newsletter_subscribers')->cascadeOnDelete();
            $table->foreignId('tag_id')->constrained('qalam_newsletter_tags')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['subscriber_id', 'tag_id']);
            $table->index('tag_id');
        });

        Schema::create('qalam_newsletter_segments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('match', 8)->default('all');
            $table->json('rules')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_newsletter_automations', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('trigger', 16)->default('confirmed');
            $table->json('tag_ids')->nullable();
            $table->string('locale', 8)->nullable();
            $table->string('status', 16)->default('active')->index();
            $table->timestamps();
        });

        Schema::create('qalam_newsletter_automation_steps', function (Blueprint $table) {
            $table->id();
            $table->foreignId('automation_id')->constrained('qalam_newsletter_automations')->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->string('subject', 200);
            $table->string('preheader', 200)->nullable();
            $table->longText('body');
            $table->string('template', 16)->default('branded');
            $table->unsignedInteger('delay_days')->default(0);
            $table->unsignedInteger('delay_hours')->default(0);
            $table->unsignedInteger('sent_count')->default(0);
            $table->unsignedInteger('failed_count')->default(0);
            $table->timestamps();
            $table->index(['automation_id', 'position']);
        });

        Schema::create('qalam_newsletter_automation_runs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('automation_id')->constrained('qalam_newsletter_automations')->cascadeOnDelete();
            $table->foreignId('subscriber_id')->constrained('qalam_newsletter_subscribers')->cascadeOnDelete();
            $table->unsignedInteger('step')->default(0);
            $table->string('status', 16)->default('active');
            $table->timestamp('next_at')->nullable();
            $table->timestamp('last_sent_at')->nullable();
            $table->timestamps();
            $table->unique(['automation_id', 'subscriber_id']);
            $table->index(['status', 'next_at']);
        });

        Schema::create('qalam_newsletter_automation_sends', function (Blueprint $table) {
            $table->id();
            $table->foreignId('step_id')->constrained('qalam_newsletter_automation_steps')->cascadeOnDelete();
            $table->foreignId('subscriber_id')->constrained('qalam_newsletter_subscribers')->cascadeOnDelete();
            $table->boolean('ok')->default(true);
            $table->string('error', 255)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->unique(['step_id', 'subscriber_id']);
        });

        Schema::create('qalam_newsletter_opens', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 8);
            $table->unsignedBigInteger('ref_id');
            $table->foreignId('subscriber_id')->constrained('qalam_newsletter_subscribers')->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->unique(['kind', 'ref_id', 'subscriber_id']);
        });

        Schema::create('qalam_newsletter_clicks', function (Blueprint $table) {
            $table->id();
            $table->string('kind', 8);
            $table->unsignedBigInteger('ref_id');
            $table->foreignId('subscriber_id')->constrained('qalam_newsletter_subscribers')->cascadeOnDelete();
            $table->char('url_hash', 64);
            $table->string('url', 2000);
            $table->unsignedInteger('clicks')->default(1);
            $table->timestamps();
            $table->unique(['kind', 'ref_id', 'subscriber_id', 'url_hash']);
            $table->index(['kind', 'ref_id']);
        });

        Schema::create('qalam_newsletter_sync_jobs', function (Blueprint $table) {
            $table->id();
            $table->string('target', 16);
            $table->unsignedBigInteger('subscriber_id')->nullable()->index();
            $table->string('event', 32);
            $table->json('payload')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('available_at')->nullable();
            $table->timestamp('failed_at')->nullable();
            $table->string('last_error', 255)->nullable();
            $table->timestamps();
            $table->index(['failed_at', 'available_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_newsletter_sync_jobs');
        Schema::dropIfExists('qalam_newsletter_clicks');
        Schema::dropIfExists('qalam_newsletter_opens');
        Schema::dropIfExists('qalam_newsletter_automation_sends');
        Schema::dropIfExists('qalam_newsletter_automation_runs');
        Schema::dropIfExists('qalam_newsletter_automation_steps');
        Schema::dropIfExists('qalam_newsletter_automations');
        Schema::dropIfExists('qalam_newsletter_segments');
        Schema::dropIfExists('qalam_newsletter_subscriber_tag');
        Schema::dropIfExists('qalam_newsletter_tags');
        Schema::dropIfExists('qalam_newsletter_deliveries');
        Schema::dropIfExists('qalam_newsletter_campaigns');
        Schema::dropIfExists('qalam_newsletter_subscribers');
    }
};
