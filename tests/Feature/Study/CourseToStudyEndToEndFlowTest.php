<?php

use App\Enums\LessonItemType;
use App\Enums\StudyDeckStatus;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonItem;
use App\Models\LessonItemProgress;
use App\Models\LessonQuiz;
use App\Models\LessonUserProgress;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\StudySession;
use App\Models\User;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia as Assert;

it('completes the full end-to-end student learning flow from Study Hub through course lessons, flashcards, practice, and quiz', function (): void {
    $workspace = Workspace::factory()->create();
    $season = Season::factory()->active()->create(['workspace_id' => $workspace->id]);
    $section = Section::factory()->forSeason($season)->create([
        'workspace_id' => $workspace->id,
        'name' => 'Alpha',
    ]);

    $admin = User::factory()->admin()->create();
    $admin->forceFill(['current_workspace_id' => $workspace->id])->save();

    $student = User::factory()->create();
    $student->sections()->attach($section->id, ['season_id' => $season->id]);
    $student->forceFill(['current_workspace_id' => $workspace->id])->save();

    $course = Course::factory()->forWorkspace($workspace)->create([
        'admin_id' => $admin->id,
        'name' => 'Computer Science Foundations',
    ]);
    $student->courses()->attach($course->id);

    $module = CourseModule::factory()->forCourse($course)->create([
        'title' => 'Core Concepts',
        'sort_order' => 1,
    ]);

    $lesson1 = Lesson::factory()->forModule($module)->create([
        'title' => 'Binary Foundations',
        'sort_order' => 1,
        'estimated_minutes' => 15,
        'objectives' => ['Understand base-2 place values'],
        'content' => '<h2>Base 2</h2><p>Binary uses powers of two.</p>',
    ]);

    $readingItem = LessonItem::factory()->forLesson($lesson1)->create([
        'type' => LessonItemType::Reading,
        'title' => 'Read the lesson',
        'body' => '<h2>Base 2</h2><p>Binary uses powers of two.</p>',
        'sort_order' => 1,
        'is_required' => true,
    ]);

    $deck = StudyDeck::factory()
        ->forWorkspace($workspace)
        ->create([
            'title' => 'Binary Numbers Deck',
            'status' => StudyDeckStatus::Published,
            'source_lesson_id' => $lesson1->id,
        ]);
    $deck->sections()->attach($section->id);

    StudyCard::factory()->multipleChoice()->create([
        'study_deck_id' => $deck->id,
        'front' => 'What is the base of the binary system?',
        'options' => [
            ['label' => 'A', 'text' => '2', 'is_correct' => true],
            ['label' => 'B', 'text' => '10', 'is_correct' => false],
        ],
        'position' => 0,
    ]);

    StudyCard::factory()->create([
        'study_deck_id' => $deck->id,
        'front' => 'How many bits are in a nibble?',
        'back' => 'Four bits.',
        'position' => 1,
    ]);

    $deckItem = LessonItem::factory()->forLesson($lesson1)->create([
        'type' => LessonItemType::StudyDeck,
        'title' => 'Binary Numbers Deck',
        'study_deck_id' => $deck->id,
        'sort_order' => 2,
        'is_required' => true,
    ]);

    $lesson2 = Lesson::factory()->forModule($module)->create([
        'title' => 'Algorithms Quiz',
        'sort_order' => 2,
        'estimated_minutes' => 10,
        'content' => '<p>Merge sort runs in O(n log n) time.</p>',
    ]);

    LessonQuiz::factory()->create([
        'lesson_id' => $lesson2->id,
        'questions' => [
            [
                'question' => 'Which sort is O(n log n)?',
                'options' => [
                    ['text' => 'Merge sort', 'is_correct' => true],
                    ['text' => 'Bubble sort', 'is_correct' => false],
                ],
            ],
        ],
        'pass_score' => 70,
        'allowed_attempts' => 0,
    ]);

    $this->actingAs($student)->withoutVite();

    // 1. Study Hub shows active resume hero, course card metadata, and deck practice availability.
    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Index')
            ->where('resume.course.id', $course->id)
            ->where('resume.lesson.id', $lesson1->id)
            ->where('resume.item.type_label', 'Reading')
            ->where('courses.0.progress', 0)
            ->where('courses.0.modulesCount', 1)
            ->where('courses.0.nextLesson.id', $lesson1->id)
            ->where('decks.0.practice_count', 2));

    // 2. Course Overview exposes syllabus metadata and keeps companion decks hidden until their topic is completed.
    $this->get(route('courses.show', $course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Show')
            ->where('course.progress', 0)
            ->where('modules.0.lessons.0.estimatedMinutes', 15)
            ->has('decks', 0));

    // 3. Lesson 1 loads syllabus modules, objectives, locked deck item, and MCQ card options.
    $this->get(route('courses.lesson', [$course, $lesson1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Lesson')
            ->where('courseProgress.progress', 0)
            ->where('lesson.objectives.0', 'Understand base-2 place values')
            ->where('items.0.completed', false)
            ->where('items.1.deck.reviewed', false)
            ->has('items.1.deck.cards.0.options', 2));

    // 4. Completing the reading step persists progress without prematurely completing Lesson 1.
    $this->post(route('courses.lesson.items.complete', [$course, $lesson1, $readingItem]))
        ->assertRedirect(route('courses.lesson', [$course, $lesson1]));

    expect(
        LessonItemProgress::query()
            ->where('user_id', $student->id)
            ->where('lesson_item_id', $readingItem->id)
            ->where('status', LessonItemProgress::STATUS_COMPLETED)
            ->exists(),
    )->toBeTrue();

    expect(
        LessonUserProgress::query()
            ->where('user_id', $student->id)
            ->where('lesson_id', $lesson1->id)
            ->where('completed', true)
            ->exists(),
    )->toBeFalse();

    // 5. Clicking Review cards launches Study/Session in learn mode; finishing it sets reviewed_at, completes Step 2 & Lesson 1, and offers Answer cards.
    $this->post(route('study.learn.start', ['deck' => $deck, 'review' => 1]))->assertRedirect();
    $learnSession = StudySession::query()->where('mode', StudySession::MODE_LEARN)->firstOrFail();

    foreach ($learnSession->items()->orderBy('position')->get() as $sessionItem) {
        $this->post(route('study.answer', $learnSession), [
            'item_id' => $sessionItem->id,
            'rating' => 'good',
            'elapsed_ms' => 1200,
        ])->assertRedirect(route('study.session', $learnSession));
    }

    $this->get(route('study.session', $learnSession))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Session')
            ->where('summary.completed', 2)
            ->where('summary.next_step.kind', 'practice')
            ->where('summary.next_step.label', 'Take Test')
            ->where('summary.course_return.label', 'Back to lesson')
            ->where('summary.course_return.url', route('courses.lesson', [$course, $lesson1])));

    expect(
        LessonItemProgress::query()
            ->where('user_id', $student->id)
            ->where('lesson_item_id', $deckItem->id)
            ->whereNotNull('reviewed_at')
            ->exists(),
    )->toBeTrue();

    expect(
        LessonUserProgress::query()
            ->where('user_id', $student->id)
            ->where('lesson_id', $lesson1->id)
            ->where('completed', true)
            ->exists(),
    )->toBeTrue();

    $this->get(route('courses.lesson', [$course, $lesson1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Lesson')
            ->where('items.0.completed', true)
            ->where('items.1.deck.reviewed', true)
            ->where('items.1.deck.practice_count', 2)
            ->where('userProgress.completed', true)
            ->where('courseProgress.completedLessons', 1)
            ->where('courseProgress.progress', 50));

    // Re-clicking Review cards (?review=1) even after all cards were seen opens a fresh review pass instead of ?empty=1.
    $this->post(route('study.learn.start', ['deck' => $deck, 'review' => 1]))
        ->assertRedirect();
    $reReviewSession = StudySession::query()->where('mode', StudySession::MODE_LEARN)->latest('id')->firstOrFail();
    expect($reReviewSession->id)->not->toBe($learnSession->id)
        ->and($reReviewSession->cards_total)->toBe(2);

    // 7. Start to answer launches Practice with both the authored MCQ card and the Basic card auto-converted into multiple-choice options.
    $this->post(route('study.practice.start', $deck))->assertRedirect();
    $practiceSession = StudySession::query()->where('mode', StudySession::MODE_PRACTICE)->firstOrFail();
    $practicePage = $this->get(route('study.practice.show', $practiceSession))->assertOk();
    $practiceQuestions = $practicePage->viewData('page')['props']['questions'];

    expect($practiceQuestions)->toHaveCount(2);

    $practiceAnswers = [];
    foreach ($practiceQuestions as $question) {
        $expected = str_contains((string) $question['front'], 'nibble') ? 'Four bits.' : '2';
        $correctIdx = collect($question['options'])->search(
            fn (array $opt): bool => $opt['text'] === $expected,
        );
        expect($correctIdx)->not->toBeFalse();
        $practiceAnswers[$question['id']] = $correctIdx;
    }

    $this->post(route('study.practice.submit', $practiceSession), [
        'answers' => $practiceAnswers,
    ])->assertRedirect(route('study.practice.show', $practiceSession));

    $this->get(route('study.practice.show', $practiceSession))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/CheckSession')
            ->where('results.accuracy', 100)
            ->where('results.next_step.kind', 'continue_course'));

    // 8. Lesson 2 legacy-keyed quiz renders prompt cleanly, completes the course to 100%, and unlocks review mode.
    $this->get(route('courses.lesson', [$course, $lesson2]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Lesson')
            ->where('courseProgress.progress', 50)
            ->where('quiz.questions.0.text', 'Which sort is O(n log n)?')
            ->where('quiz.questions.0.question', 'Which sort is O(n log n)?')
            ->missing('quiz.questions.0.options.0.is_correct'));

    $this->post(route('courses.lesson.quiz', [$course, $lesson2]), [
        'answers' => [['questionIndex' => 0, 'selectedOptionIndex' => 0]],
    ])->assertRedirect(route('courses.lesson', [$course, $lesson2]));

    $this->get(route('courses.lesson', [$course, $lesson2]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Lesson')
            ->where('userProgress.completed', true)
            ->where('courseProgress.progress', 100)
            ->where('quiz.questions.0.options.0.is_correct', true));

    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Index')
            ->where('courses.0.progress', 100)
            ->where('resume', null));
});
