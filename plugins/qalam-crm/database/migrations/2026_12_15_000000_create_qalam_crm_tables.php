<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_crm_companies', function (Blueprint $table) {
            $table->id();
            $table->string('name', 200);
            $table->string('website', 300)->nullable();
            $table->string('email', 190)->nullable();
            $table->string('phone', 30)->nullable();
            $table->string('city', 80)->nullable();
            $table->string('vat', 20)->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });

        Schema::create('qalam_crm_contacts', function (Blueprint $table) {
            $table->id();
            $table->foreignId('company_id')->nullable()->constrained('qalam_crm_companies')->nullOnDelete();
            $table->string('name', 160);
            $table->string('email', 190)->nullable()->index();
            $table->string('phone', 30)->nullable()->index();
            $table->string('job_title', 120)->nullable();
            $table->string('stage', 12)->default('lead')->index();
            $table->string('source', 20)->default('manual');
            $table->text('notes')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_activity_at')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('qalam_crm_deals', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->foreignId('contact_id')->nullable()->constrained('qalam_crm_contacts')->nullOnDelete();
            $table->foreignId('company_id')->nullable()->constrained('qalam_crm_companies')->nullOnDelete();
            $table->decimal('value', 14, 2)->default(0);
            $table->string('stage', 12)->default('new')->index();
            $table->date('expected_close')->nullable();
            $table->foreignId('owner_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('closed_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_crm_tasks', function (Blueprint $table) {
            $table->id();
            $table->string('title', 200);
            $table->foreignId('contact_id')->nullable()->constrained('qalam_crm_contacts')->cascadeOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained('qalam_crm_deals')->nullOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('due_at')->nullable()->index();
            $table->timestamp('done_at')->nullable()->index();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_crm_activities', function (Blueprint $table) {
            $table->id();
            $table->foreignId('contact_id')->constrained('qalam_crm_contacts')->cascadeOnDelete();
            $table->foreignId('deal_id')->nullable()->constrained('qalam_crm_deals')->nullOnDelete();
            $table->string('kind', 12);
            $table->text('body');
            $table->string('link', 500)->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_crm_activities');
        Schema::dropIfExists('qalam_crm_tasks');
        Schema::dropIfExists('qalam_crm_deals');
        Schema::dropIfExists('qalam_crm_contacts');
        Schema::dropIfExists('qalam_crm_companies');
    }
};
