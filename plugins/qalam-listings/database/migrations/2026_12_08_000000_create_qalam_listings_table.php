<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_listings', function (Blueprint $table) {
            $table->id();
            $table->string('title');
            $table->string('slug')->unique();
            $table->string('locale', 5)->default('ar');
            $table->string('kind', 80)->nullable()->index();
            $table->string('offer', 10)->nullable()->index();
            $table->unsignedBigInteger('price')->nullable()->index();
            $table->string('period', 10)->nullable();
            $table->string('city', 80)->nullable()->index();
            $table->string('district', 120)->nullable();
            $table->unsignedInteger('area')->nullable();
            $table->json('specs')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('cover')->nullable();
            $table->json('images')->nullable();
            $table->text('summary')->nullable();
            $table->longText('body')->nullable();
            $table->string('status', 12)->default('available');
            $table->boolean('is_featured')->default(false);
            $table->boolean('is_published')->default(true);
            $table->unsignedInteger('sort')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_listings');
    }
};
