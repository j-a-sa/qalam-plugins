<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_ai_builds', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id')->index();
            $table->string('status', 20)->index();
            $table->string('proposal', 64)->nullable()->unique();
            $table->json('plan');
            $table->json('pages');
            $table->json('followups')->nullable();
            $table->json('changes')->nullable();
            $table->json('result')->nullable();
            $table->unsignedInteger('tokens')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_ai_builds');
    }
};
