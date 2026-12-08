<?php

use App\Enums\LessonItemType;
use App\Enums\StudyDeckStatus;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\StudyDeckCategory;
use App\Models\User;
use App\Models\Workspace;
use App\Study\StudyPracticeService;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\StudyDeckSeeder;

it('seeds categorised study decks with cards and is safe to run twice', function () {
    $admin = User::factory()->superAdmin()->create(['email' => 'admin@example.com']);

    $this->seed(StudyDeckSeeder::class);
    $this->seed(StudyDeckSeeder::class);

    expect(StudyDeckCategory::withoutGlobalScopes()->count())->toBe(12)
        ->and(StudyDeck::withoutGlobalScopes()->count())->toBe(48)
        ->and(StudyCard::query()->count())->toBe(204)
        ->and(Course::withoutGlobalScopes()->count())->toBe(4)
        ->and(Lesson::withoutGlobalScopes()->count())->toBe(48);

    expect(Course::withoutGlobalScopes()->orderBy('name')->pluck('name')->all())->toBe([
        'AI & Machine Learning Foundations',
        'Computer Science Foundations',
        'Object-Oriented Programming & Design',
        'Web Development Essentials',
    ]);

    foreach (Course::withoutGlobalScopes()->get() as $course) {
        expect($course->total_lessons)->toBe(12);
    }

    $this->actingAs($admin);

    $decks = StudyDeck::withoutGlobalScopes()
        ->with('cards', 'category', 'sourceLesson')
        ->orderBy('title')
        ->get();

    expect($decks)->toHaveCount(48);

    foreach ($decks as $deck) {
        $content = (string) $deck->sourceLesson?->content;

        expect($deck->status)->toBe(StudyDeckStatus::Published)
            ->and($deck->published_at)->not->toBeNull()
            ->and($deck->estimated_minutes)->toBeGreaterThanOrEqual(20)
            ->and($deck->estimated_minutes)->toBeLessThanOrEqual(60)
            ->and($deck->category)->not->toBeNull()
            ->and($deck->source_lesson_id)->not->toBeNull()
            ->and($content)->toContain('<h2>')
            ->and($content)->toContain('<figure>')
            ->and($deck->sourceLesson?->objectives)->not->toBeEmpty()
            ->and($deck->sourceLesson?->key_takeaways)->not->toBeEmpty()
            ->and($deck->cards)->not->toBeEmpty();

        preg_match('/<img[^>]+src="([^"]+)"/i', $content, $matches);
        expect($matches[1] ?? null)->not->toBeNull()
            ->and(file_exists(public_path(ltrim((string) $matches[1], '/'))))->toBeTrue();
    }

    $binaryDeck = $decks->firstWhere('slug', 'binary-numbers-data-representation');
    $binaryLesson = $binaryDeck?->sourceLesson;
    $readingItem = LessonItem::withoutGlobalScopes()
        ->where('lesson_id', $binaryLesson?->id)
        ->where('type', LessonItemType::Reading)
        ->first();

    expect($binaryDeck?->cards)
        ->toHaveCount(9)
        ->and($binaryLesson?->content)->toContain('<h2>Bits and binary place value</h2>')
        ->and($binaryLesson?->objectives)->not->toBeEmpty()
        ->and($binaryLesson?->key_takeaways)->not->toBeEmpty()
        ->and($readingItem?->body)->toBe($binaryLesson?->content);
});

it('shows the binary deck to every member of its workspace', function () {
    $admin = User::factory()->superAdmin()->create(['email' => 'admin@example.com']);

    $this->seed(StudyDeckSeeder::class);

    $workspace = $admin->workspaces()->firstOrFail();
    $learners = User::factory()->count(2)->create();

    foreach ($learners as $learner) {
        $learner->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_STUDENT]);
        $learner->forceFill(['current_workspace_id' => $workspace->id])->save();

        $this->actingAs($learner)
            ->get(route('study.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page
                ->component('Study/Index')
                ->has('decks', 48)
                ->where('decks.0.title', 'Abstraction & Interfaces')
                ->where('decks.0.sections', []));
    }

    $otherWorkspace = Workspace::factory()->create();
    $outsider = User::factory()->create();
    $outsider->workspaces()->attach($otherWorkspace->id, ['role' => Workspace::ROLE_STUDENT]);
    $outsider->forceFill(['current_workspace_id' => $otherWorkspace->id])->save();

    $this->actingAs($outsider)
        ->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->has('decks', 0));
});

it('seeds all four 12-topic courses in DatabaseSeeder and makes all seeded decks answerable in practice', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Course::withoutGlobalScopes()->orderBy('name')->pluck('name')->all())
        ->toBe([
            'AI & Machine Learning Foundations',
            'Computer Science Foundations',
            'Object-Oriented Programming & Design',
            'Web Development Essentials',
        ]);

    $practice = app(StudyPracticeService::class);
    $decks = StudyDeck::withoutGlobalScopes()->with('cards')->get();

    expect($decks)->toHaveCount(48);

    foreach ($decks as $deck) {
        expect($practice->answerableCount($deck))->toBe($deck->cards->count());
    }
});
