<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('qalam_portal_files', function (Blueprint $table) {
            $table->id();
            $table->string('email', 190)->index();
            $table->string('title', 200);
            $table->string('note', 1000)->nullable();
            $table->string('path', 300);
            $table->string('original_name', 200);
            $table->unsignedBigInteger('size')->default(0);
            $table->string('mime', 120)->nullable();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('downloaded_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('qalam_portal_files');
    }
};
