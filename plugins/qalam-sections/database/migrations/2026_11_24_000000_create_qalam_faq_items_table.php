<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_faq_items', function (Blueprint $table) {
            $table->id();
            $table->string('group', 80)->default('general')->index();
            $table->string('locale', 5)->default('ar');
            $table->string('question', 500);
            $table->text('answer');
            $table->unsignedInteger('sort')->default(0);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_faq_items');
    }
};
