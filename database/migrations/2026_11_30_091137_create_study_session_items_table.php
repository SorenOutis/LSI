<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_session_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('study_session_id')->constrained()->cascadeOnDelete();
            $table->foreignId('study_card_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('position')->default(0);
            $table->timestamp('answered_at')->nullable();
            $table->string('rating', 12)->nullable();
            $table->boolean('is_correct')->nullable();
            $table->json('response')->nullable();
            $table->timestamps();

            $table->unique(['study_session_id', 'study_card_id']);
            $table->index(['study_session_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_session_items');
    }
};
