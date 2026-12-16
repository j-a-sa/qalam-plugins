<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_contracts', function (Blueprint $table) {
            $table->id();
            $table->string('number', 30)->unique();
            $table->string('reference', 12)->unique();
            $table->text('access_key');
            $table->string('title', 200);
            $table->string('client_name', 160);
            $table->string('client_email', 190)->index();
            $table->string('client_company', 200)->nullable();
            $table->string('client_phone', 30)->nullable();
            $table->longText('body');
            $table->string('locale', 10)->nullable();
            $table->date('valid_until')->nullable();
            $table->unsignedBigInteger('quotation_id')->nullable()->index();
            $table->string('status', 10)->default('draft')->index();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('viewed_at')->nullable();
            $table->timestamp('signed_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->string('decline_reason', 1000)->nullable();
            $table->string('signer_name', 160)->nullable();
            $table->string('signer_email', 190)->nullable();
            $table->string('signer_ip', 45)->nullable();
            $table->string('signer_agent', 300)->nullable();
            $table->mediumText('signature')->nullable();
            $table->json('snapshot')->nullable();
            $table->string('signed_hash', 64)->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_contracts');
    }
};
