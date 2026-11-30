<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('study_cards', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('study_deck_id')->constrained()->cascadeOnDelete();
            $table->string('type', 24)->default('basic');
            $table->text('front');
            $table->text('back')->nullable();
            $table->json('options')->nullable();
            $table->string('answer_text')->nullable();
            $table->text('explanation')->nullable();
            $table->json('tags')->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();

            $table->index(['study_deck_id', 'position']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('study_cards');
    }
};
