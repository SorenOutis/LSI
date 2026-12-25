<?php

use App\Enums\LessonItemType;
use App\Enums\StudyCardType;
use App\Enums\StudyDeckStatus;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\StudyCard;
use App\Models\StudyCardState;
use App\Models\StudyDeck;
use App\Models\StudyDeckCategory;
use App\Models\User;
use App\Models\Workspace;
use App\Study\StudyPracticeService;
use App\Support\AnswerNormalizer;
use Database\Seeders\CourseCatalogSeeder;
use Database\Seeders\Curriculum\AiMachineLearningCurriculum;
use Database\Seeders\Curriculum\CloudFoundationsCurriculum;
use Database\Seeders\Curriculum\CybersecurityCurriculum;
use Database\Seeders\Curriculum\DataStructuresCurriculum;
use Database\Seeders\Curriculum\DevOpsEngineeringCurriculum;
use Database\Seeders\Curriculum\GitCollaborationCurriculum;
use Database\Seeders\Curriculum\ItSupportCurriculum;
use Database\Seeders\Curriculum\LinuxAdministrationCurriculum;
use Database\Seeders\Curriculum\NetworkingCurriculum;
use Database\Seeders\Curriculum\PythonAutomationCurriculum;
use Database\Seeders\Curriculum\SqlDatabaseCurriculum;
use Database\Seeders\Curriculum\WebDevelopmentCurriculum;
use Database\Seeders\DatabaseSeeder;

it('seeds the full catalog with decks, cards, and lesson diagrams and is safe to run twice', function () {
    $admin = User::factory()->superAdmin()->create(['email' => 'admin@example.com']);

    $this->seed(CourseCatalogSeeder::class);
    $this->seed(CourseCatalogSeeder::class);

    expect(StudyDeckCategory::withoutGlobalScopes()->count())->toBe(47)
        ->and(StudyDeck::withoutGlobalScopes()->count())->toBe(144)
        ->and(StudyCard::query()->count())->toBe(720)
        ->and(Course::withoutGlobalScopes()->count())->toBe(12)
        ->and(Lesson::withoutGlobalScopes()->count())->toBe(144);

    expect(Course::withoutGlobalScopes()->orderBy('name')->pluck('name')->all())->toBe([
        'AI & Machine Learning Foundations',
        'Cloud Computing Foundations',
        'Computer Networking & TCP/IP Fundamentals',
        'Cybersecurity & Information Assurance Fundamentals',
        'Data Structures & Algorithms',
        'DevOps & CI/CD Engineering',
        'Git, GitHub & Collaborative Engineering',
        'IT Support & Service Management',
        'Linux System Administration',
        'Python Programming & Automation',
        'SQL & Relational Database Engineering',
        'Web Development Foundations',
    ]);

    foreach (Course::withoutGlobalScopes()->get() as $course) {
        expect($course->total_lessons)->toBe(12)
            ->and($course->modules()->withoutGlobalScopes()->count())->toBe(3);
    }

    expect(StudyCard::query()->whereNull('explanation')->orWhere('explanation', '')->count())->toBe(0);

    foreach ([
        AiMachineLearningCurriculum::class,
        SqlDatabaseCurriculum::class,
        GitCollaborationCurriculum::class,
        NetworkingCurriculum::class,
        CybersecurityCurriculum::class,
        PythonAutomationCurriculum::class,
        LinuxAdministrationCurriculum::class,
        CloudFoundationsCurriculum::class,
        DevOpsEngineeringCurriculum::class,
        WebDevelopmentCurriculum::class,
        DataStructuresCurriculum::class,
        ItSupportCurriculum::class,
    ] as $curriculumClass) {
        foreach ((new $curriculumClass)->topics() as $topic) {
            expect($topic['content'])
                ->toContain('<blockquote>')
                ->toContain('class="lesson-estimate"')
                ->toContain('class="lesson-steps"')
                ->toContain('class="lesson-pair"')
                ->toContain('class="lesson-avoid"')
                ->toContain('class="lesson-prefer"')
                ->toContain('callout callout--tip')
                ->toContain('class="lesson-glossary"')
                ->toContain('<h2>Worked example</h2>')
                ->toContain('<pre><code>')
                ->toContain('<h2>Common pitfalls and how to fix them</h2>')
                ->toContain('<table>')
                ->toContain('<h2>Check your understanding</h2>')
                ->toContain('class="lesson-self-check"')
                ->toContain('<h2>Try it yourself</h2>');

            $plain = trim((string) preg_replace('/\s+/', ' ', strip_tags($topic['content'])));
            $wordCount = $plain === '' ? 0 : count(explode(' ', $plain));

            expect($wordCount)->toBeGreaterThanOrEqual(
                550,
                "Topic {$topic['slug']} in {$curriculumClass} only has {$wordCount} words.",
            );
        }
    }

    $this->actingAs($admin);

    $decks = StudyDeck::withoutGlobalScopes()
        ->with('cards', 'category', 'sourceLesson')
        ->orderBy('title')
        ->get();

    expect($decks)->toHaveCount(144);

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
            ->and($deck->cards)->toHaveCount(5);

        preg_match('/<img[^>]+src="([^"]+)"/i', $content, $matches);
        expect($matches[1] ?? null)->not->toBeNull()
            ->and(file_exists(public_path(ltrim((string) $matches[1], '/'))))->toBeTrue();
    }

    $joinsDeck = $decks->firstWhere('slug', 'sql-joins-in-depth');
    $joinsLesson = $joinsDeck?->sourceLesson;
    $readingItem = LessonItem::withoutGlobalScopes()
        ->where('lesson_id', $joinsLesson?->id)
        ->where('type', LessonItemType::Reading)
        ->first();

    expect($joinsDeck?->cards)->toHaveCount(5)
        ->and($joinsDeck?->cards->where('type', StudyCardType::MultipleChoice))->toHaveCount(1)
        ->and($joinsLesson?->content)->toContain('<h2>')
        ->and($joinsLesson?->objectives)->not->toBeEmpty()
        ->and($joinsLesson?->key_takeaways)->not->toBeEmpty()
        ->and($readingItem?->body)->toBe($joinsLesson?->content);
});

it('shows the seeded catalog only to members of its workspace', function () {
    $admin = User::factory()->superAdmin()->create(['email' => 'admin@example.com']);

    $this->seed(CourseCatalogSeeder::class);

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
                ->has('decks', 144)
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

it('seeds all twelve courses through DatabaseSeeder with answerable decks', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Course::withoutGlobalScopes()->orderBy('name')->pluck('name')->all())
        ->toBe([
            'AI & Machine Learning Foundations',
            'Cloud Computing Foundations',
            'Computer Networking & TCP/IP Fundamentals',
            'Cybersecurity & Information Assurance Fundamentals',
            'Data Structures & Algorithms',
            'DevOps & CI/CD Engineering',
            'Git, GitHub & Collaborative Engineering',
            'IT Support & Service Management',
            'Linux System Administration',
            'Python Programming & Automation',
            'SQL & Relational Database Engineering',
            'Web Development Foundations',
        ]);

    $practice = app(StudyPracticeService::class);
    $decks = StudyDeck::withoutGlobalScopes()->with('cards')->get();

    expect($decks)->toHaveCount(144);

    foreach ($decks as $deck) {
        expect($practice->answerableCount($deck))->toBe($deck->cards->count());
    }
});

it('updates authored card wording on an existing deck without wiping student progress', function () {
    $admin = User::factory()->superAdmin()->create(['email' => 'admin@example.com']);

    $this->seed(CourseCatalogSeeder::class);

    // A stale short answer from before the authored lengthening, plus
    // student progress that points at the same card row.
    $deck = StudyDeck::withoutGlobalScopes()->where('slug', 'modules-and-packages')->firstOrFail();
    $stale = StudyCard::query()
        ->where('study_deck_id', $deck->id)
        ->where('front', 'Why keep __init__.py small?')
        ->firstOrFail();
    $stale->forceFill([
        'back' => "It avoids heavy import side effects and makes the package's public API explicit.",
    ])->save();

    $learner = User::factory()->create([
        'current_workspace_id' => $deck->workspace_id,
    ]);
    $state = StudyCardState::factory()->create([
        'user_id' => $learner->id,
        'study_card_id' => $stale->id,
        'repetitions' => 3,
        'lapses' => 1,
    ]);

    $this->seed(CourseCatalogSeeder::class);

    $refreshed = StudyCard::query()->findOrFail($stale->id);

    expect($refreshed->back)->toContain('so importing the package stays cheap and predictable')
        ->and(mb_strlen((string) $refreshed->back))->toBeGreaterThan(100)
        ->and(StudyCardState::query()->findOrFail($state->id)->study_card_id)->toBe($stale->id)
        ->and(StudyCardState::query()->findOrFail($state->id)->repetitions)->toBe(3)
        ->and(StudyCard::query()->where('study_deck_id', $deck->id)->count())->toBe(5);
});

it('keeps every authored multiple-choice card fair to guess by', function () {
    $admin = User::factory()->superAdmin()->create(['email' => 'admin@example.com']);

    $this->seed(CourseCatalogSeeder::class);

    $cards = StudyCard::query()->where('type', StudyCardType::MultipleChoice)->get();

    expect($cards)->toHaveCount(144);

    foreach ($cards as $card) {
        $options = collect($card->options ?? []);
        $correct = $options->firstWhere('is_correct', true);

        expect($correct)->not->toBeNull()
            ->and($options->where('is_correct', true)->count())->toBe(1)
            ->and($options->count())->toBeGreaterThanOrEqual(2);

        $texts = $options->pluck('text')->map(fn ($text): string => (string) $text)->all();
        $normalized = array_map(static fn (string $text): string => AnswerNormalizer::normalize($text), $texts);

        // No two choices are the same after normalization.
        expect($normalized)->toHaveCount(count(array_unique($normalized)));

        // The correct choice is not obvious by length alone: it must not
        // be at least 1.5x the longest wrong choice and 20+ chars longer.
        $correctLength = mb_strlen((string) $correct['text']);
        $longestWrong = $options
            ->reject(fn (array $option): bool => (bool) ($option['is_correct'] ?? false))
            ->map(fn (array $option): int => mb_strlen((string) ($option['text'] ?? '')))
            ->max() ?? 0;

        expect($correctLength >= $longestWrong * 1.5 && $correctLength - $longestWrong >= 20)
            ->toBeFalse("Card {$card->id} ({$card->front}) has an obvious longest correct choice");
    }
});
