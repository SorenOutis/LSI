<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_decks', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('title', 160);
            $table->string('slug', 180)->nullable();
            $table->text('description')->nullable();
            $table->string('status', 24)->default('draft');
            $table->string('source_type', 24)->default('manual');
            $table->foreignId('source_exam_id')->nullable()->constrained('exams')->nullOnDelete();
            $table->unsignedSmallInteger('new_cards_per_day')->default(20);
            $table->unsignedSmallInteger('reviews_per_day')->default(100);
            $table->string('practice_mode', 24)->default('self_rated');
            $table->timestamp('published_at')->nullable();
            $table->timestamps();

            $table->unique(['workspace_id', 'slug']);
            $table->index(['workspace_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_decks');
    }
};
