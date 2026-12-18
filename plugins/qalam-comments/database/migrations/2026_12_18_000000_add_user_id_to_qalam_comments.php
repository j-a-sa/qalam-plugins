<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('qalam_comments', function (Blueprint $table) {
            $table->foreignId('user_id')->nullable()->after('parent_id')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('qalam_comments', function (Blueprint $table) {
            $table->dropConstrainedForeignId('user_id');
        });
    }
};
