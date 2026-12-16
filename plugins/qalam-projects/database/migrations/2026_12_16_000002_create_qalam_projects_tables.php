<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_projects', function (Blueprint $table) {
            $table->id();
            $table->string('name', 160);
            $table->string('code', 20)->nullable()->unique();
            $table->string('status', 12)->default('active')->index();
            $table->unsignedBigInteger('contact_id')->nullable()->index();
            $table->string('client_name', 160)->nullable();
            $table->string('client_email', 190)->nullable();
            $table->foreignId('manager_id')->nullable()->constrained('users')->nullOnDelete();
            $table->date('starts_on')->nullable();
            $table->date('due_on')->nullable();
            $table->decimal('budget_hours', 8, 2)->nullable();
            $table->decimal('hourly_rate', 10, 2)->nullable();
            $table->boolean('billable')->default(true);
            $table->text('description')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_project_members', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('qalam_projects')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->unique(['project_id', 'user_id']);
        });

        Schema::create('qalam_project_tasks', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('qalam_projects')->cascadeOnDelete();
            $table->string('title', 200);
            $table->string('status', 10)->default('todo')->index();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();
            $table->date('due_on')->nullable();
            $table->decimal('estimate_hours', 6, 2)->nullable();
            $table->text('notes')->nullable();
            $table->integer('sort')->default(0);
            $table->timestamp('done_at')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_time_entries', function (Blueprint $table) {
            $table->id();
            $table->foreignId('project_id')->constrained('qalam_projects')->cascadeOnDelete();
            $table->foreignId('task_id')->nullable()->constrained('qalam_project_tasks')->nullOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->date('work_date')->index();
            $table->unsignedInteger('minutes')->default(0);
            $table->string('note', 500)->nullable();
            $table->boolean('billable')->default(true);
            $table->timestamp('started_at')->nullable();
            $table->unsignedBigInteger('invoice_id')->nullable()->index();
            $table->timestamp('invoiced_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_time_entries');
        Schema::dropIfExists('qalam_project_tasks');
        Schema::dropIfExists('qalam_project_members');
        Schema::dropIfExists('qalam_projects');
    }
};
