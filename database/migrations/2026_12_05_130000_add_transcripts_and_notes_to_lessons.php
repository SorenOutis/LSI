<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Teacher-authored transcript shown alongside video items.
        Schema::table('lesson_items', function (Blueprint $table): void {
            $table->longText('transcript')->nullable()->after('video_url');
        });

        // One free-form notepad per student per lesson item. Tenant scope
        // flows through the item -> lesson -> module -> course chain, so the
        // notes table carries no workspace_id of its own.
        Schema::create('lesson_item_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_item_id')->constrained()->cascadeOnDelete();
            $table->longText('body')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'lesson_item_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_item_notes');

        Schema::table('lesson_items', function (Blueprint $table): void {
            $table->dropColumn('transcript');
        });
    }
};
