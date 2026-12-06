<?php

use App\Enums\LessonItemType;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\StudyDeck;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_items', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('workspace_id')->constrained()->cascadeOnDelete();
            // Creator/audit metadata; the BelongsToWorkspace hook injects it
            // for admin authors, mirroring the other workspace tables.
            $table->foreignId('admin_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignIdFor(Lesson::class)->constrained()->cascadeOnDelete();
            $table->string('type', 24)->default(LessonItemType::Reading->value);
            $table->string('title')->nullable();
            $table->integer('sort_order')->default(0);
            $table->unsignedSmallInteger('estimated_minutes')->nullable();
            $table->boolean('is_required')->default(true);
            $table->longText('body')->nullable();
            $table->string('video_url')->nullable();
            $table->foreignId('study_deck_id')->nullable()->constrained('study_decks')->nullOnDelete();
            $table->foreignId('exam_id')->nullable()->constrained('exams')->nullOnDelete();
            $table->foreignId('assignment_id')->nullable()->constrained('assignments')->nullOnDelete();
            $table->foreignId('learning_material_id')->nullable()->constrained('learning_materials')->nullOnDelete();
            $table->json('settings')->nullable();
            $table->timestamps();

            $table->index(['lesson_id', 'sort_order']);
            $table->index('study_deck_id');
        });

        Schema::create('lesson_item_progress', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('lesson_item_id')->constrained('lesson_items')->cascadeOnDelete();
            $table->string('status', 16)->default('started');
            $table->unsignedInteger('last_position')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'lesson_item_id']);
            $table->index(['lesson_item_id', 'status']);
        });

        // One-time backfill: every existing lesson becomes a sequence of typed
        // items. Legacy columns stay in place (frozen) until item coverage is
        // verified in production; the player prefers items and falls back to
        // the columns. Idempotent by construction — lessons with no legacy
        // content get no items.
        Lesson::query()
            ->with(['quiz', 'module'])
            ->chunkById(200, fn ($lessons) => $lessons->each(
                fn (Lesson $lesson) => LessonItem::backfillFromLegacy($lesson),
            ));

        // Decks built from a lesson become that lesson's flashcard step.
        StudyDeck::query()
            ->whereNotNull('source_lesson_id')
            ->with('sourceLesson')
            ->chunkById(200, function ($decks): void {
                foreach ($decks as $deck) {
                    $lesson = $deck->sourceLesson;

                    if ($lesson === null) {
                        continue;
                    }

                    LessonItem::query()->firstOrCreate([
                        'lesson_id' => $lesson->id,
                        'type' => LessonItemType::StudyDeck->value,
                        'study_deck_id' => $deck->id,
                    ], [
                        'workspace_id' => $lesson->workspace_id ?? $lesson->module?->workspace_id,
                        'title' => $deck->title,
                        'sort_order' => (int) $lesson->items()->count(),
                    ]);
                }
            });
    }

    public function down(): void
    {
        Schema::dropIfExists('lesson_item_progress');
        Schema::dropIfExists('lesson_items');
    }
};
