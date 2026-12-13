<?php

use App\Enums\LessonItemType;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\LessonUserProgress;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyCardState;
use App\Models\StudyDeck;
use App\Models\StudySession;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);
    $this->section = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Alpha',
    ]);

    $this->student = User::factory()->create();
    $this->student->sections()->attach($this->section->id, ['season_id' => $this->season->id]);

    $this->actingAs($this->student);
    $this->withoutVite();
});

function pathDeck(array $attributes = []): StudyDeck
{
    return StudyDeck::factory()
        ->published()
        ->forWorkspace(test()->workspace)
        ->create($attributes);
}

function pathCourse(): array
{
    $course = Course::factory()->forWorkspace(test()->workspace)->create(['name' => 'Digital Literacy']);
    $module = CourseModule::factory()->forCourse($course)->create(['title' => 'Module 1']);
    $lesson = Lesson::factory()->forModule($module)->create(['title' => 'Study Skills']);

    return [$course, $module, $lesson];
}

function pathCard(StudyDeck $deck, array $attributes = []): StudyCard
{
    return StudyCard::factory()->create(array_merge([
        'study_deck_id' => $deck->id,
    ], $attributes));
}

function pathState(StudyCard $card, array $attributes = []): StudyCardState
{
    return StudyCardState::factory()->create(array_merge([
        'study_card_id' => $card->id,
        'user_id' => test()->student->id,
    ], $attributes));
}

it('exposes the course breadcrumb and lesson completion state for lesson-sourced decks', function () {
    [$course, $module, $lesson] = pathCourse();
    $deck = pathDeck(['title' => 'Path deck', 'source_lesson_id' => $lesson->id]);
    $deck->sections()->attach($this->section->id);
    pathCard($deck, ['front' => 'What is ATP?', 'back' => 'Energy currency.']);

    $this->get(route('study.show', $deck))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Show')
            ->where('deck.course.id', $course->id)
            ->where('deck.course.name', 'Digital Literacy')
            ->where('deck.source.kind', 'lesson')
            ->where('deck.source.lesson_completed', false)
            ->where('deck.source.url', route('courses.lesson', ['course' => $course, 'lesson' => $lesson])));

    // A standalone deck has no course context at all.
    $standalone = pathDeck(['title' => 'Standalone']);
    pathCard($standalone);

    $this->get(route('study.show', $standalone))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Show')
            ->where('deck.course', null)
            ->where('deck.source', null));
});

it('provides a readable lesson link for a workspace-open source deck', function () {
    [$course, $module, $lesson] = pathCourse();
    $content = '<h2>Binary place values</h2><p>Each position represents a power of two.</p>';
    $lesson->update([
        'content' => $content,
        'objectives' => ['Convert binary values to decimal.'],
        'estimated_minutes' => 15,
        'key_takeaways' => ['Binary uses powers of two.'],
    ]);
    LessonItem::factory()->forLesson($lesson)->create([
        'type' => LessonItemType::Reading,
        'title' => 'Read the lesson',
        'estimated_minutes' => 15,
        'body' => $content,
    ]);
    $deck = pathDeck(['source_lesson_id' => $lesson->id]);
    pathCard($deck, ['front' => 'What is recall?', 'back' => 'Retrieving knowledge.']);
    $lessonUrl = route('courses.lesson', ['course' => $course, 'lesson' => $lesson]);

    // With no section targets, this published deck is open to its workspace.
    $this->get(route('study.show', $deck))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Show')
            ->where('deck.course.id', $course->id)
            ->where('deck.source.kind', 'lesson')
            ->where('deck.source.url', $lessonUrl));

    $this->get($lessonUrl)
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Lesson')
            ->where('lesson.content', $content)
            ->where('lesson.objectives.0', 'Convert binary values to decimal.')
            ->where('lesson.estimatedMinutes', 15)
            ->where('items.0.type', 'reading')
            ->where('items.0.body', $content)
            ->where('items.0.is_required', true));

    $this->post(route('study.start', $deck))->assertRedirect();
    $session = StudySession::query()->firstOrFail();
    $item = $session->items()->firstOrFail();

    $this->post(route('study.answer', $session), [
        'item_id' => $item->id,
        'rating' => 'good',
        'elapsed_ms' => 1000,
    ])->assertRedirect();

    $this->get(route('study.session', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Session')
            ->where('summary.next_step.kind', 'continue_course')
            ->where('summary.next_step.url', $lessonUrl));
});

it('flips lesson_completed once the student completes the source lesson', function () {
    [$course, $module, $lesson] = pathCourse();
    $lesson->update(['content' => '<p>Read me</p>']);
    $deck = pathDeck(['source_lesson_id' => $lesson->id]);
    pathCard($deck);
    $this->student->courses()->attach($course->id);

    LessonUserProgress::create([
        'user_id' => $this->student->id,
        'lesson_id' => $lesson->id,
        'completed' => true,
        'completed_at' => now(),
    ]);

    $this->get(route('study.show', $deck))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Show')
            ->where('deck.source.lesson_completed', true));
});

it('computes mastery buckets from the student card states', function () {
    $deck = pathDeck();
    $learning = pathCard($deck, ['front' => 'Learning card']);
    $young = pathCard($deck, ['front' => 'Young card']);
    $mature = pathCard($deck, ['front' => 'Mature card']);
    $unseen = pathCard($deck, ['front' => 'Unseen card']);

    pathState($learning, ['state' => 'learning', 'interval_days' => 0]);
    pathState($young, ['state' => 'review', 'interval_days' => 5]);
    pathState($mature, ['state' => 'review', 'interval_days' => 40]);

    $this->get(route('study.show', $deck))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Show')
            ->where('mastery.new', 1)
            ->where('mastery.learning', 1)
            ->where('mastery.young', 1)
            ->where('mastery.mature', 1)
            ->where('mastery.total', 4)
            ->where('mastery.seen', 3));
});

it('shows the next due date so a caught-up deck can point ahead', function () {
    $deck = pathDeck();
    $card = pathCard($deck);
    pathState($card, [
        'state' => 'review',
        'interval_days' => 10,
        'due_at' => CarbonImmutable::now()->addDays(3),
    ]);

    $this->get(route('study.show', $deck))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Show')
            ->where('counts.next_due_days', 3)
            ->where('counts.next_due_at', fn ($value) => $value !== null));
});

it('never leaks card answers for unseen cards in the browser', function () {
    $deck = pathDeck();
    $unseen = pathCard($deck, ['front' => 'Hidden answer?', 'back' => 'The answer must not leak']);
    $seen = pathCard($deck, ['front' => 'Already seen?', 'back' => 'Safe to show']);
    pathState($seen, ['state' => 'review', 'interval_days' => 8, 'lapses' => 2]);

    $this->get(route('study.show', $deck))
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($unseen, $seen): void {
            $page->component('Study/Show');
            $page->has('cards', 2);
            $page->where('cards_meta.total', 2);
            $page->where('cards_meta.last_page', 1);

            $cards = $page->toArray()['props']['cards'];
            $unseenPayload = collect($cards)->firstWhere('id', $unseen->id);
            $seenPayload = collect($cards)->firstWhere('id', $seen->id);

            expect($unseenPayload['back'])->toBeNull();
            expect($unseenPayload['bucket'])->toBe('new');
            expect($unseenPayload['weak'])->toBeFalse();
            expect($seenPayload['back'])->toBe('Safe to show');
            expect($seenPayload['bucket'])->toBe('young');
            expect($seenPayload['weak'])->toBeTrue();
        });

    // And the raw response body never carries the unseen answer.
    $body = $this->get(route('study.show', $deck))->getContent();
    expect(str_contains($body, 'The answer must not leak'))->toBeFalse();
});

it('paginates the card browser', function () {
    $deck = pathDeck();
    foreach (range(1, 12) as $i) {
        pathCard($deck, ['front' => "Card number {$i}"]);
    }

    $this->get(route('study.show', ['deck' => $deck, 'card_page' => 2]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Show')
            ->has('cards', 2)
            ->where('cards_meta.current_page', 2)
            ->where('cards_meta.total', 12));
});

it('suggests practice as the next step after a review session with gradable cards', function () {
    $deck = pathDeck();
    $card = StudyCard::factory()->multipleChoice()->create([
        'study_deck_id' => $deck->id,
        'front' => 'Which organelle powers the cell?',
    ]);

    $this->post(route('study.start', $deck))->assertRedirect();
    $session = StudySession::query()->firstOrFail();
    $item = $session->items()->firstOrFail();

    $this->post(route('study.answer', $session), [
        'item_id' => $item->id,
        'rating' => 'again',
        'elapsed_ms' => 1500,
    ])->assertRedirect();

    // Re-rate the re-queued card with a passing rating so the session completes.
    $session->refresh();
    $againItem = $session->items()->whereNull('answered_at')->firstOrFail();
    $this->post(route('study.answer', $session), [
        'item_id' => $againItem->id,
        'rating' => 'good',
        'elapsed_ms' => 1500,
    ])->assertRedirect();

    $this->get(route('study.session', $session))
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($card): void {
            $page->component('Study/Session');
            $summary = $page->toArray()['props']['summary'];
            $hardest = $summary['hardest'];
            expect($hardest)->toHaveCount(1);
            expect($hardest[0]['front'])->toBe($card->front);
            expect($hardest[0]['again_count'])->toBe(1);
            expect($summary['next_step']['kind'])->toBe('practice');
        });
});

it('suggests continuing the course as the next step for lesson decks without practice', function () {
    [$course, $module, $lesson] = pathCourse();
    $deck = pathDeck(['source_lesson_id' => $lesson->id]);
    $deck->sections()->attach($this->section->id);

    // Basic cards only — nothing gradable, so practice is not offered.
    $card = pathCard($deck, ['front' => 'Define entropy']);
    $this->post(route('study.start', $deck))->assertRedirect();
    $session = StudySession::query()->firstOrFail();
    $item = $session->items()->firstOrFail();

    $this->post(route('study.answer', $session), [
        'item_id' => $item->id,
        'rating' => 'good',
        'elapsed_ms' => 1200,
    ])->assertRedirect();

    $this->get(route('study.session', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Session')
            ->where('summary.next_step.kind', 'continue_course')
            ->where('summary.next_step.url', route('courses.lesson', ['course' => $course, 'lesson' => $lesson])));
});

it('suggests continuing the course after practice for lesson decks', function () {
    [$course, $module, $lesson] = pathCourse();
    $deck = pathDeck(['source_lesson_id' => $lesson->id]);
    $deck->sections()->attach($this->section->id);
    StudyCard::factory()->multipleChoice()->create([
        'study_deck_id' => $deck->id,
        'front' => 'Which one is correct?',
    ]);

    $this->post(route('study.practice.start', $deck))->assertRedirect();
    $session = StudySession::query()->where('mode', 'practice')->firstOrFail();
    $item = $session->items()->firstOrFail();

    // Factory correct choice is stored first; shown order is shuffled.
    $display = is_array($item->response) ? ($item->response['display_options'] ?? []) : [];
    $correctIndex = collect($display)->search(static fn (array $opt): bool => (bool) ($opt['is_correct'] ?? false));
    expect($correctIndex)->not->toBeFalse();

    $this->post(route('study.practice.submit', $session), [
        'answers' => [$item->id => (int) $correctIndex],
    ])->assertRedirect();

    $this->get(route('study.practice.show', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/CheckSession')
            ->where('results.next_step.kind', 'continue_course')
            ->where('results.next_step.url', route('courses.show', ['course' => $course])));
});

it('falls back to back-to-deck as the next step for standalone decks', function () {
    $deck = pathDeck();
    pathCard($deck, ['front' => 'Define entropy']);

    $this->post(route('study.start', $deck))->assertRedirect();
    $session = StudySession::query()->firstOrFail();
    $item = $session->items()->firstOrFail();

    $this->post(route('study.answer', $session), [
        'item_id' => $item->id,
        'rating' => 'good',
        'elapsed_ms' => 1200,
    ])->assertRedirect();

    $this->get(route('study.session', $session))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Session')
            ->where('summary.next_step.kind', 'continue_course')
            ->where('summary.next_step.label', 'Back to Study')
            ->where('summary.next_step.url', route('study.index')));
});
