<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_portfolio_projects', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('locale', 5)->default('ar');
            $table->string('category', 80)->nullable()->index();
            $table->string('client')->nullable();
            $table->string('year', 10)->nullable();
            $table->string('link')->nullable();
            $table->string('cover')->nullable();
            $table->json('images')->nullable();
            $table->text('summary')->nullable();
            $table->longText('body')->nullable();
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_published')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_portfolio_projects');
    }
};
