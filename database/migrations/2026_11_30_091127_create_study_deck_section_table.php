<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Decks are targeted at sections (many-to-many), mirroring the library
     * material pivot. A deck with no rows here is unassigned and visible to
     * nobody on the student side until it is attached to a section.
     */
    public function up(): void
    {
        Schema::create('study_deck_section', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('study_deck_id')->constrained()->cascadeOnDelete();
            $table->foreignId('section_id')->constrained()->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['study_deck_id', 'section_id']);
            $table->index('section_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_deck_section');
    }
};
