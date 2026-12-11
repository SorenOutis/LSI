<?php

use App\Ai\Agents\AssistantAgent;
use App\Ai\Tools\StudyTool;
use App\Enums\StudyCardType;
use App\Enums\StudyDeckStatus;
use App\Enums\StudyRating;
use App\Jobs\GenerateStudyDeckJob;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\LearningMaterial;
use App\Models\Lesson;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\StudyReviewLog;
use App\Models\StudySession;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AiQuestionGeneratorService;
use App\Study\StudyDeckAnalytics;
use App\Study\StudySessionService;
use App\Study\StudySourceExtractor;
use App\Support\WorkspaceContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Ai\Tools\Request as ToolRequest;

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);
    $this->section = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'BSIT-3A',
    ]);
    $this->student = User::factory()->create([
        'current_workspace_id' => $this->workspace->id,
    ]);
    $this->student->sections()->attach($this->section->id, ['season_id' => $this->season->id]);
    app(WorkspaceContext::class)->set($this->workspace->id);
});

it('surfaces linked lesson and library material sources on the student deck page', function () {
    $course = Course::create([
        'name' => 'Computer Science 101',
        'description' => 'Intro course',
        'workspace_id' => $this->workspace->id,
    ]);
    $module = CourseModule::create([
        'course_id' => $course->id,
        'title' => 'Module 1',
        'sort_order' => 0,
        'workspace_id' => $this->workspace->id,
    ]);
    $lesson = Lesson::create([
        'course_module_id' => $module->id,
        'title' => 'Binary & Data Representation',
        'content' => '<p>Computers represent all data as binary digits called bits.</p>',
        'sort_order' => 0,
        'workspace_id' => $this->workspace->id,
    ]);

    $lessonDeck = StudyDeck::factory()
        ->published()
        ->forWorkspace($this->workspace)
        ->create([
            'title' => 'Binary Deck',
            'source_type' => 'ai',
            'source_lesson_id' => $lesson->id,
        ]);

    $material = LearningMaterial::create([
        'title' => 'Networking Cheat Sheet',
        'description' => 'OSI layers summary',
        'file_path' => 'materials/networking.pdf',
        'file_name' => 'networking.pdf',
        'status' => LearningMaterial::STATUS_PUBLISHED,
        'workspace_id' => $this->workspace->id,
    ]);
    $material->sections()->sync([$this->section->id]);

    $materialDeck = StudyDeck::factory()
        ->published()
        ->forWorkspace($this->workspace)
        ->create([
            'title' => 'Material Deck',
            'source_type' => 'material',
            'source_material_id' => $material->id,
        ]);

    $this->actingAs($this->student)->withoutVite();

    $this->get(route('study.show', $lessonDeck))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Show')
            ->where('deck.source.kind', 'lesson')
            ->where('deck.source.label', 'Lesson: Binary & Data Representation')
            ->where('deck.source.title', 'Binary & Data Representation')
            ->where('deck.source.url', route('courses.lesson', ['course' => $course, 'lesson' => $lesson]))
            ->missing('deck.source.notes'));

    $this->get(route('study.show', $materialDeck))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Show')
            ->where('deck.source.kind', 'material')
            ->where('deck.source.label', 'Material: Networking Cheat Sheet')
            ->where('deck.source.url', route('library.file', $material)));
});

it('normalizes AI study cards and downgrades malformed cloze cards safely', function () {
    $normalized = AiQuestionGeneratorService::normalizeStudyCards([
        [
            'type' => 'mcq',
            'front' => 'Which protocol assigns IPs?',
            'options' => [
                ['text' => 'DHCP', 'is_correct' => true],
                ['text' => 'DNS', 'is_correct' => false],
            ],
            'explanation' => 'DHCP allocates IP leases.',
        ],
        [
            'type' => 'cloze',
            'front' => 'HTTP runs over {{c1::TCP}} by default.',
        ],
        [
            'type' => 'cloze',
            'front' => 'Missing cloze syntax',
            'back' => 'Falls back to basic',
        ],
        [
            'type' => 'identification',
            'front' => 'Protocol that resolves domain names?',
            'answer_text' => 'DNS|Domain Name System',
        ],
    ], 10);

    expect($normalized)->toHaveCount(4)
        ->and($normalized[0]['type'])->toBe('multiple_choice')
        ->and($normalized[0]['answer_text'])->toBe('A')
        ->and($normalized[0]['options'][0]['label'])->toBe('A')
        ->and($normalized[1]['type'])->toBe('cloze')
        ->and($normalized[2]['type'])->toBe('basic')
        ->and($normalized[3]['type'])->toBe('identification')
        ->and($normalized[3]['answer_text'])->toBe('DNS|Domain Name System');
});

it('extracts text from a lesson and a library material file', function () {
    Storage::fake('public');
    Storage::disk('public')->put('materials/notes.txt', 'TCP provides reliable ordered delivery over IP networks.');

    $course = Course::create(['name' => 'Net 101', 'workspace_id' => $this->workspace->id]);
    $module = CourseModule::create(['course_id' => $course->id, 'title' => 'M1', 'sort_order' => 0, 'workspace_id' => $this->workspace->id]);
    $lesson = Lesson::create([
        'course_module_id' => $module->id,
        'title' => 'Transport Layer',
        'content' => '<h2>TCP vs UDP</h2><p>TCP is connection-oriented and reliable.</p>',
        'sort_order' => 0,
        'workspace_id' => $this->workspace->id,
    ]);

    $material = LearningMaterial::create([
        'title' => 'TCP Notes',
        'description' => 'Transport protocol notes',
        'file_path' => 'materials/notes.txt',
        'file_name' => 'notes.txt',
        'status' => LearningMaterial::STATUS_PUBLISHED,
        'workspace_id' => $this->workspace->id,
    ]);
    $material->sections()->sync([$this->section->id]);

    $extractor = app(StudySourceExtractor::class);
    $lessonSource = $extractor->fromLesson($lesson);
    $materialSource = $extractor->fromMaterial($material, app(AiQuestionGeneratorService::class));

    expect($lessonSource['text'])->toContain('TCP is connection-oriented')
        ->and($materialSource['text'])->toContain('reliable ordered delivery')
        ->and($materialSource['section_ids'])->toBe([$this->section->id]);
});

it('generates draft cards via GenerateStudyDeckJob without auto-publishing and records failures', function () {
    $deck = StudyDeck::factory()->forWorkspace($this->workspace)->create([
        'title' => 'AI Draft Deck',
        'status' => StudyDeckStatus::Draft,
        'source_type' => 'ai',
        'generation_status' => 'queued',
    ]);

    $mock = Mockery::mock(AiQuestionGeneratorService::class);
    $mock->shouldReceive('forProvider')->once()->with(null)->andReturnSelf();
    $mock->shouldReceive('generateStudyCards')->once()->andReturn([
        [
            'type' => StudyCardType::Basic->value,
            'front' => 'What is a bit?',
            'back' => 'A binary digit (0 or 1).',
            'explanation' => null,
            'options' => null,
            'answer_text' => null,
        ],
        [
            'type' => StudyCardType::Cloze->value,
            'front' => 'One byte equals {{c1::8}} bits.',
            'back' => null,
            'explanation' => null,
            'options' => null,
            'answer_text' => null,
        ],
    ]);

    (new GenerateStudyDeckJob($deck->id, 'Binary digits and bytes explained in detail.', 5))->handle($mock);

    $deck->refresh();

    expect($deck->status)->toBe(StudyDeckStatus::Draft)
        ->and($deck->generation_status)->toBe('ready')
        ->and($deck->generation_error)->toBeNull()
        ->and($deck->cards()->count())->toBe(2);

    $failedDeck = StudyDeck::factory()->forWorkspace($this->workspace)->create([
        'title' => 'Failing AI Deck',
        'status' => StudyDeckStatus::Draft,
        'source_type' => 'ai',
        'generation_status' => 'queued',
    ]);

    $failingMock = Mockery::mock(AiQuestionGeneratorService::class);
    $failingMock->shouldReceive('forProvider')->once()->andReturnSelf();
    $failingMock->shouldReceive('generateStudyCards')->once()->andThrow(new RuntimeException('Provider rate limited'));

    expect(fn () => (new GenerateStudyDeckJob($failedDeck->id, 'Some source content for testing.', 5))->handle($failingMock))
        ->toThrow(RuntimeException::class, 'Provider rate limited');

    $failedDeck->refresh();

    expect($failedDeck->status)->toBe(StudyDeckStatus::Draft)
        ->and($failedDeck->generation_status)->toBe('failed')
        ->and($failedDeck->generation_error)->toContain('Provider rate limited');
});

it('registers StudyTool on AssistantAgent and returns scoped study counts', function () {
    $course = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Networking Course',
        'is_published' => true,
    ]);
    $module = CourseModule::factory()->forCourse($course)->create(['title' => 'Module 1']);
    $lesson = Lesson::factory()->forModule($module)->create(['title' => 'Networking lesson']);
    $deck = StudyDeck::factory()
        ->published()
        ->forWorkspace($this->workspace)
        ->create(['title' => 'Networking Fundamentals', 'source_lesson_id' => $lesson->id]);
    StudyCard::factory()->count(2)->for($deck, 'deck')->create();

    $hiddenDeck = StudyDeck::factory()
        ->forWorkspace($this->workspace)
        ->create(['title' => 'Hidden Draft']);
    StudyCard::factory()->for($hiddenDeck, 'deck')->create();

    $agent = new AssistantAgent;
    $toolClasses = array_map(fn ($tool): string => $tool::class, iterator_to_array($agent->tools()));

    expect($toolClasses)->toContain(StudyTool::class)
        ->and((string) $agent->instructions())->toContain('StudyTool');

    $this->actingAs($this->student);
    $payload = json_decode((string) (new StudyTool)->handle(new ToolRequest(['search' => 'networking'])), true);

    expect($payload['new_available_today'])->toBe(2)
        ->and($payload['study_hub_url'])->toBe('/study')
        ->and($payload['decks'])->toHaveCount(1)
        ->and($payload['decks'][0]['title'])->toBe('Networking Fundamentals');
});

it('prunes expired active sessions and optionally old review logs via study:prune-sessions', function () {
    $deck = StudyDeck::factory()->published()->forWorkspace($this->workspace)->create();
    $card = StudyCard::factory()->for($deck, 'deck')->create();

    $stale = StudySession::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->student->id,
        'study_deck_id' => $deck->id,
        'status' => StudySession::STATUS_ACTIVE,
        'expires_at' => CarbonImmutable::now()->subMinutes(10),
    ]);

    $fresh = StudySession::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->student->id,
        'study_deck_id' => $deck->id,
        'status' => StudySession::STATUS_ACTIVE,
        'expires_at' => CarbonImmutable::now()->addHours(2),
    ]);

    config()->set('study.retention_days', 90);

    $oldLog = StudyReviewLog::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->student->id,
        'study_card_id' => $card->id,
        'reviewed_at' => CarbonImmutable::now()->subDays(120),
    ]);
    $recentLog = StudyReviewLog::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->student->id,
        'study_card_id' => $card->id,
        'reviewed_at' => CarbonImmutable::now()->subDays(5),
    ]);

    $this->artisan('study:prune-sessions', ['--prune-logs' => true])
        ->assertExitCode(0);

    expect($stale->refresh()->status)->toBe(StudySession::STATUS_EXPIRED)
        ->and($fresh->refresh()->status)->toBe(StudySession::STATUS_ACTIVE)
        ->and(StudyReviewLog::query()->whereKey($oldLog->id)->exists())->toBeFalse()
        ->and(StudyReviewLog::query()->whereKey($recentLog->id)->exists())->toBeTrue();
});

it('caches StudyDeckAnalytics and invalidates on deck, card, and session changes', function () {
    $deck = StudyDeck::factory()->published()->forWorkspace($this->workspace)->create();
    $card = StudyCard::factory()->for($deck, 'deck')->create();
    $analytics = app(StudyDeckAnalytics::class);
    $key = StudyDeckAnalytics::cacheKey((int) $deck->id);

    Cache::forget($key);

    $first = $analytics->forDeck($deck);
    expect(Cache::has($key))->toBeTrue()
        ->and($first['reviews'])->toBe(0);

    // Adding a card invalidates cache.
    StudyCard::factory()->for($deck, 'deck')->create();
    expect(Cache::has($key))->toBeFalse();

    // Repopulate cache, then complete a session to verify session invalidation.
    $analytics->forDeck($deck);
    expect(Cache::has($key))->toBeTrue();

    $session = StudySession::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->student->id,
        'study_deck_id' => $deck->id,
        'status' => StudySession::STATUS_ACTIVE,
    ]);
    StudyReviewLog::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->student->id,
        'study_card_id' => $card->id,
        'study_session_id' => $session->id,
        'rating' => StudyRating::Good,
    ]);

    app(StudySessionService::class)->complete($session, CarbonImmutable::now());

    expect(Cache::has($key))->toBeFalse()
        ->and($analytics->forDeck($deck)['reviews'])->toBe(1);
});
