<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_review_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->nullable()->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('study_card_id')->constrained()->cascadeOnDelete();
            $table->foreignId('study_session_id')->nullable()->constrained()->nullOnDelete();
            $table->string('rating', 12);
            $table->boolean('was_new_card')->default(false);
            $table->unsignedInteger('previous_interval_days')->default(0);
            $table->unsignedInteger('next_interval_days')->default(0);
            $table->decimal('previous_ease', 5, 3);
            $table->decimal('next_ease', 5, 3);
            $table->unsignedInteger('elapsed_ms')->nullable();
            $table->timestamp('reviewed_at');
            $table->timestamps();

            $table->index(['user_id', 'reviewed_at']);
            $table->index(['study_card_id', 'reviewed_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_review_logs');
    }
};
