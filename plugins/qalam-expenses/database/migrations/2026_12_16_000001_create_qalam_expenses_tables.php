<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_exp_accounts', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('kind', 8)->default('bank');
            $table->string('iban', 40)->nullable();
            $table->decimal('opening_balance', 14, 2)->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });

        Schema::create('qalam_exp_categories', function (Blueprint $table) {
            $table->id();
            $table->string('name', 120);
            $table->string('kind', 8)->default('expense');
            $table->string('key', 40)->nullable()->unique();
            $table->timestamps();
        });

        Schema::create('qalam_exp_entries', function (Blueprint $table) {
            $table->id();
            $table->string('type', 10)->default('expense')->index();
            $table->date('entry_date')->index();
            $table->decimal('amount', 14, 2);
            $table->decimal('vat', 14, 2)->default(0);
            $table->foreignId('category_id')->nullable()->constrained('qalam_exp_categories')->nullOnDelete();
            $table->foreignId('account_id')->nullable()->constrained('qalam_exp_accounts')->nullOnDelete();
            $table->foreignId('to_account_id')->nullable()->constrained('qalam_exp_accounts')->nullOnDelete();
            $table->string('payee', 160)->nullable();
            $table->string('reference', 60)->nullable();
            $table->string('receipt_path', 300)->nullable();
            $table->string('receipt_name', 160)->nullable();
            $table->text('notes')->nullable();
            $table->string('repeat', 8)->default('none');
            $table->date('next_repeat_on')->nullable()->index();
            $table->foreignId('repeated_from_id')->nullable()->constrained('qalam_exp_entries')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_exp_entries');
        Schema::dropIfExists('qalam_exp_categories');
        Schema::dropIfExists('qalam_exp_accounts');
    }
};
