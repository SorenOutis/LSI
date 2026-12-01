<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('study_daily_awards', function (Blueprint $table): void {
            $table->dropUnique(['user_id', 'awarded_on']);
            $table->unique(['workspace_id', 'user_id', 'awarded_on']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('study_daily_awards', function (Blueprint $table): void {
            $table->dropUnique(['workspace_id', 'user_id', 'awarded_on']);
            $table->unique(['user_id', 'awarded_on']);
        });
    }
};
