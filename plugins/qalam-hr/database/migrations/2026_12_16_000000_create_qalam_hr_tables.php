<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_hr_departments', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->unsignedBigInteger('manager_id')->nullable()->index();
            $table->timestamps();
        });

        Schema::create('qalam_hr_employees', function (Blueprint $table) {
            $table->id();
            $table->string('number', 20)->unique();
            $table->string('name', 160);
            $table->string('email', 190)->nullable()->index();
            $table->string('phone', 30)->nullable();
            $table->string('national_id', 30)->nullable();
            $table->string('nationality', 60)->nullable();
            $table->date('birth_date')->nullable();
            $table->string('job_title', 120)->nullable();
            $table->foreignId('department_id')->nullable()->constrained('qalam_hr_departments')->nullOnDelete();
            $table->foreignId('manager_id')->nullable()->constrained('qalam_hr_employees')->nullOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('contract_type', 12)->default('full_time');
            $table->string('status', 12)->default('active')->index();
            $table->date('hired_on')->nullable();
            $table->date('left_on')->nullable();
            $table->decimal('salary', 12, 2)->nullable();
            $table->unsignedSmallInteger('annual_leave')->nullable();
            $table->unsignedBigInteger('application_id')->nullable()->unique();
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_hr_leaves', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('qalam_hr_employees')->cascadeOnDelete();
            $table->string('type', 12)->default('annual');
            $table->date('starts_on');
            $table->date('ends_on');
            $table->unsignedSmallInteger('days')->default(0);
            $table->string('status', 10)->default('pending')->index();
            $table->text('reason')->nullable();
            $table->foreignId('decided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('decided_at')->nullable();
            $table->timestamps();
        });

        Schema::create('qalam_hr_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('employee_id')->constrained('qalam_hr_employees')->cascadeOnDelete();
            $table->string('title', 160);
            $table->string('path', 300)->nullable();
            $table->string('file_name', 160)->nullable();
            $table->date('expires_on')->nullable()->index();
            $table->timestamp('reminded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_hr_documents');
        Schema::dropIfExists('qalam_hr_leaves');
        Schema::dropIfExists('qalam_hr_employees');
        Schema::dropIfExists('qalam_hr_departments');
    }
};
