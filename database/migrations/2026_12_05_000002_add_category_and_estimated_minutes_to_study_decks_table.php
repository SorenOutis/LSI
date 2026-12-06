<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('study_decks', function (Blueprint $table): void {
            $table->foreignId('study_deck_category_id')
                ->nullable()
                ->after('subject')
                ->constrained('study_deck_categories')
                ->nullOnDelete();
            $table->unsignedSmallInteger('estimated_minutes')
                ->default(45)
                ->after('description');
        });
    }

    public function down(): void
    {
        Schema::table('study_decks', function (Blueprint $table): void {
            $table->dropForeign(['study_deck_category_id']);
            $table->dropColumn(['study_deck_category_id', 'estimated_minutes']);
        });
    }
};
