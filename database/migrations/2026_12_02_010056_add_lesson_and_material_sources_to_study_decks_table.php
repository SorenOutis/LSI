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
        Schema::table('study_decks', function (Blueprint $table): void {
            $table->foreignId('source_lesson_id')
                ->nullable()
                ->after('source_exam_id')
                ->constrained('lessons')
                ->nullOnDelete();
            $table->foreignId('source_material_id')
                ->nullable()
                ->after('source_lesson_id')
                ->constrained('learning_materials')
                ->nullOnDelete();
            $table->string('generation_status', 24)
                ->nullable()
                ->after('published_at');
            $table->text('generation_error')
                ->nullable()
                ->after('generation_status');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('study_decks', function (Blueprint $table): void {
            $table->dropForeign(['source_lesson_id']);
            $table->dropForeign(['source_material_id']);
            $table->dropColumn([
                'source_lesson_id',
                'source_material_id',
                'generation_status',
                'generation_error',
            ]);
        });
    }
};
