<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_daily_awards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->date('awarded_on');
            $table->unsignedSmallInteger('cards_reviewed')->default(0);
            $table->unsignedSmallInteger('xp_awarded')->default(0);
            $table->unsignedTinyInteger('practice_completed')->default(0);
            $table->unsignedSmallInteger('practice_xp')->default(0);
            $table->timestamps();

            $table->unique(['user_id', 'awarded_on']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_daily_awards');
    }
};
