<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_social_identities', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 20);
            $table->string('subject', 191);
            $table->unsignedBigInteger('member_id')->index();
            $table->timestamp('created_at')->nullable();
            $table->unique(['provider', 'subject']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_social_identities');
    }
};
