<?php

namespace App\Http\Controllers;

use App\Enums\StudyRating;
use App\Models\CourseCertificate;
use App\Models\LessonUserProgress;
use App\Models\StudyCard;
use App\Models\StudyCardState;
use App\Models\StudyDailyAward;
use App\Models\StudyDeck;
use App\Models\StudyDeckCategory;
use App\Models\StudyReviewLog;
use App\Models\StudySession;
use App\Models\StudySessionItem;
use App\Models\User;
use App\Services\AiQuestionGeneratorService;
use App\Services\CourseCatalogService;
use App\Services\CourseResumeService;
use App\Services\StreakService;
use App\Study\StudyDailyLimits;
use App\Study\StudyDeckPath;
use App\Study\StudyPracticeService;
use App\Study\StudySessionService;
use App\Study\StudyXpService;
use App\Support\StudentPageRegistry;
use App\Support\StudyPreferences;
use Carbon\CarbonImmutable;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Throwable;

class StudyController extends Controller
{
    public function index(
        Request $request,
        StudyDailyLimits $dailyLimits,
        CourseCatalogService $courses,
        CourseResumeService $courseResume,
        StudyPracticeService $practice,
    ): Response {
        $user = $request->user();
        $now = CarbonImmutable::now();
        $coursesDisabled = StudentPageRegistry::controlFor('courses')['mode'] === StudentPageRegistry::MODE_DISABLED;
        $courseCards = $coursesDisabled
            ? collect()
            : $courses->forUser($user);
        $resumeCourse = $coursesDisabled
            ? null
            : $courseResume->forUser($user);
        $sectionIds = $user->sections()->pluck('sections.id')->all();

        $search = trim((string) $request->query('search', ''));
        $subject = trim((string) $request->query('subject', ''));
        $category = trim((string) $request->query('category', ''));

        $preferences = StudyPreferences::for($user);
        $preferredSubjects = $preferences->subjects();
        $setupNeeded = $user->requiresStudyOnboarding() && ! $preferences->isComplete();

        $base = StudyDeck::query()
            ->published()
            ->visibleToSections($sectionIds);

        if ($user->isSeniorHighStudent() && $user->hasRespondedToShsCourseOptIn()) {
            $visibleCourseIds = $courses->visibleCourseIds($user)->all();
            $base->where(function (Builder $query) use ($visibleCourseIds): void {
                $query->whereNull('source_lesson_id');

                if ($visibleCourseIds !== []) {
                    $query->orWhereHas(
                        'sourceLesson.module',
                        fn (Builder $moduleQuery) => $moduleQuery->whereIn('course_id', $visibleCourseIds),
                    );
                }
            });
        }

        $subjects = (clone $base)
            ->whereNotNull('subject')
            ->distinct()
            ->orderBy('subject')
            ->pluck('subject')
            ->values();

        $categoryCounts = (clone $base)
            ->whereNotNull('study_deck_category_id')
            ->selectRaw('study_deck_category_id, count(*) as decks_count')
            ->groupBy('study_deck_category_id')
            ->pluck('decks_count', 'study_deck_category_id');

        $categories = StudyDeckCategory::query()
            ->whereIn('id', $categoryCounts->keys())
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get(['id', 'name', 'slug'])
            ->map(fn (StudyDeckCategory $item): array => [
                'id' => $item->id,
                'name' => $item->name,
                'slug' => $item->slug,
                'decks_count' => (int) ($categoryCounts[$item->id] ?? 0),
            ])
            ->values();

        $decks = $base
            ->with([
                'sections:id,name',
                'category:id,name,slug',
                'sourceLesson:id,course_module_id,sort_order',
                'sourceLesson.module:id,course_id,sort_order',
                'cards:id,study_deck_id,type,front,back,options,answer_text,position',
            ])
            ->withCount([
                'cards',
                'cards as new_cards_count' => fn (Builder $cards) => $cards
                    ->whereDoesntHave('states', fn (Builder $states) => $states->where('user_id', $user->id)),
                'cards as due_cards_count' => fn (Builder $cards) => $cards
                    ->whereHas('states', fn (Builder $states) => $states
                        ->where('user_id', $user->id)
                        ->whereNotNull('due_at')
                        ->where('due_at', '<=', $now)),
            ])
            ->when($search !== '', fn (Builder $query) => $query->where(
                fn (Builder $inner) => $inner
                    ->where('title', 'like', '%'.$search.'%')
                    ->orWhere('description', 'like', '%'.$search.'%')
                    ->orWhere('subject', 'like', '%'.$search.'%')
                    ->orWhereHas('category', fn (Builder $categoryQuery) => $categoryQuery
                        ->where('name', 'like', '%'.$search.'%')),
            ))
            ->when($subject !== '', fn (Builder $query) => $query->where('subject', $subject))
            ->when($subject === '' && $preferredSubjects !== [], fn (Builder $query) => $query->whereIn('subject', $preferredSubjects))
            ->when($category !== '', fn (Builder $query) => $query->whereHas(
                'category',
                fn (Builder $categoryQuery) => $categoryQuery
                    ->where('slug', $category)
                    ->orWhere('id', (int) $category),
            ))
            ->orderBy('title')
            ->get();

        $remaining = $dailyLimits->forDecks($decks, $user, $now);

        $activeSessions = StudySession::query()
            ->where('user_id', $user->id)
            ->where('mode', StudySession::MODE_REVIEW)
            ->where('status', StudySession::STATUS_ACTIVE)
            ->where(fn (Builder $query) => $query
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>', $now))
            ->whereIn('study_deck_id', $decks->pluck('id'))
            ->get()
            ->keyBy('study_deck_id');

        $completedLessonIds = LessonUserProgress::query()
            ->where('user_id', $user->id)
            ->where('completed', true)
            ->pluck('lesson_id')
            ->flip();

        $payload = $decks->map(function (StudyDeck $deck) use ($activeSessions, $remaining, $practice, $completedLessonIds): array {
            $deckRemaining = $remaining[$deck->id] ?? ['new' => 0, 'reviews' => 0];
            $totalNew = (int) $deck->new_cards_count;
            $totalDue = (int) $deck->due_cards_count;
            $newCount = min($totalNew, $deckRemaining['new']);
            $dueCount = min($totalDue, $deckRemaining['reviews']);
            $session = $activeSessions->get($deck->id);
            $lessonOrder = $deck->sourceLesson
                ? (($deck->sourceLesson->module?->sort_order ?? 0) * 1000) + (int) $deck->sourceLesson->sort_order
                : PHP_INT_MAX;
            $lessonCompleted = $deck->source_lesson_id !== null
                && $completedLessonIds->has($deck->source_lesson_id);

            return [
                'id' => $deck->id,
                'title' => $deck->title,
                'slug' => $deck->slug,
                'description' => $deck->description,
                'subject' => $deck->subject,
                'estimated_minutes' => (int) $deck->estimated_minutes,
                'category' => $deck->category ? [
                    'id' => $deck->category->id,
                    'name' => $deck->category->name,
                    'slug' => $deck->category->slug,
                ] : null,
                'cards_count' => (int) $deck->cards_count,
                'practice_count' => $practice->answerableCount($deck),
                'new_count' => $newCount,
                'due_count' => $dueCount,
                'total_new' => $totalNew,
                'total_due' => $totalDue,
                'new_remaining' => $deckRemaining['new'],
                'reviews_remaining' => $deckRemaining['reviews'],
                'available_count' => $newCount + $dueCount,
                'daily_limit_reached' => $newCount === 0 && $dueCount === 0 && ($totalNew > 0 || $totalDue > 0),
                'sections' => $deck->sections->map(fn ($section): array => [
                    'id' => $section->id,
                    'name' => $section->name,
                ])->values(),
                'active_session_id' => $session?->id,
                '_sort_due' => $dueCount > 0 ? 0 : 1,
                '_sort_completed' => $lessonCompleted ? 1 : 0,
                '_sort_order' => $lessonOrder,
            ];
        })
            ->sortBy([
                ['_sort_due', 'asc'],
                ['_sort_completed', 'asc'],
                ['_sort_order', 'asc'],
                ['title', 'asc'],
            ])
            ->map(function (array $row): array {
                unset($row['_sort_due'], $row['_sort_completed'], $row['_sort_order']);

                return $row;
            })
            ->values();

        $deckIds = $decks->pluck('id')->all();

        $certificatesCount = CourseCertificate::query()
            ->where('user_id', $user->id)
            ->count();

        return Inertia::render('Study/Index', [
            'courses' => $courseCards,
            'resume' => $resumeCourse,
            'decks' => $payload,
            'subjects' => $subjects,
            'categories' => $categories,
            'filters' => [
                'search' => $search,
                'subject' => $subject,
                'category' => $category,
            ],
            'totals' => [
                'decks' => $payload->count(),
                'due' => $payload->sum('due_count'),
                'new' => $payload->sum('new_count'),
                'limited' => $payload->contains(fn (array $deck): bool => $deck['daily_limit_reached']),
            ],
            'forecast' => $this->forecast($deckIds, $user, $now),
            'mastery' => $this->mastery($deckIds, $user),
            'streak' => $this->streak($user, $now),
            'certificates_count' => $certificatesCount,
            'setup' => [
                'needed' => $setupNeeded,
                'prefs' => $preferences->isComplete() ? $preferences->toArray() : null,
            ],
        ]);
    }

    public function show(Request $request, StudyDeck $deck, StudyDailyLimits $dailyLimits, StudyDeckPath $path): Response
    {
        $user = $request->user();
        $this->ensureDeckIsVisible($deck, $user);

        $now = CarbonImmutable::now();

        $totalNew = $deck->cards()
            ->whereDoesntHave('states', fn (Builder $states) => $states->where('user_id', $user->id))
            ->count();
        $totalDue = $deck->cards()
            ->whereHas('states', fn (Builder $states) => $states
                ->where('user_id', $user->id)
                ->whereNotNull('due_at')
                ->where('due_at', '<=', $now))
            ->count();

        $remaining = $dailyLimits->forDeck($deck, $user, $now);
        $newCount = min($totalNew, $remaining['new']);
        $dueCount = min($totalDue, $remaining['reviews']);

        $nextDueAt = StudyCardState::query()
            ->where('user_id', $user->id)
            ->whereNotNull('due_at')
            ->where('due_at', '>', $now)
            ->whereHas('card', fn (Builder $card) => $card->where('study_deck_id', $deck->id))
            ->orderBy('due_at')
            ->value('due_at');

        $activeSession = StudySession::query()
            ->where('user_id', $user->id)
            ->where('study_deck_id', $deck->id)
            ->where('mode', StudySession::MODE_REVIEW)
            ->where('status', StudySession::STATUS_ACTIVE)
            ->where(fn (Builder $query) => $query
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>', $now))
            ->latest('id')
            ->first();

        $activeLearnSession = StudySession::query()
            ->where('user_id', $user->id)
            ->where('study_deck_id', $deck->id)
            ->where('mode', StudySession::MODE_LEARN)
            ->where('status', StudySession::STATUS_ACTIVE)
            ->where(fn (Builder $query) => $query
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>', $now))
            ->latest('id')
            ->first();

        $practiceCount = $path->practiceCount($deck);

        $deck->loadMissing([
            'category:id,name,slug',
            'sourceExam:id,title',
            'sourceLesson:id,uuid,course_module_id,title',
            'sourceLesson.module:id,course_id,title',
            'sourceLesson.module.course:id,uuid,name,workspace_id',
            'sourceMaterial',
        ]);

        $courseContext = $path->courseContext($deck, $user);

        $cardsPage = $deck->cards()
            ->with(['states' => fn ($states) => $states->where('user_id', $user->id)])
            ->orderBy('id')
            ->paginate(10, pageName: 'card_page');

        $cards = $cardsPage->getCollection()
            ->map(fn (StudyCard $card): array => $this->serializeCardPreview($card, $path))
            ->values()
            ->all();

        return Inertia::render('Study/Show', [
            'deck' => [
                'id' => $deck->id,
                'title' => $deck->title,
                'slug' => $deck->slug,
                'description' => $deck->description,
                'subject' => $deck->subject,
                'estimated_minutes' => (int) $deck->estimated_minutes,
                'category' => $deck->category ? [
                    'id' => $deck->category->id,
                    'name' => $deck->category->name,
                    'slug' => $deck->category->slug,
                ] : null,
                'source' => $this->deckSource($deck, $user, $courseContext),
                'cards_count' => $deck->cards()->count(),
                'course' => $courseContext !== null ? $courseContext['course'] : null,
                'sections' => $deck->sections()->get(['sections.id', 'sections.name'])
                    ->map(fn ($section): array => ['id' => $section->id, 'name' => $section->name])
                    ->values(),
            ],
            'counts' => [
                'new' => $newCount,
                'due' => $dueCount,
                'total_new' => $totalNew,
                'total_due' => $totalDue,
                'new_remaining' => $remaining['new'],
                'reviews_remaining' => $remaining['reviews'],
                'daily_limit_reached' => $newCount === 0 && $dueCount === 0 && ($totalNew > 0 || $totalDue > 0),
                'next_due_at' => $nextDueAt?->toIso8601String(),
                'next_due_days' => $nextDueAt !== null
                    ? max(0, (int) ceil($now->diffInHours($nextDueAt) / 24))
                    : null,
            ],
            'mastery' => $path->mastery($deck, $user),
            'cards' => $cards,
            'cards_meta' => [
                'current_page' => $cardsPage->currentPage(),
                'last_page' => $cardsPage->lastPage(),
                'total' => $cardsPage->total(),
                'per_page' => $cardsPage->perPage(),
            ],
            'active_session_id' => $activeSession?->id,
            'active_learn_session_id' => $activeLearnSession?->id,
            'practice_count' => $practiceCount,
            'practice_xp_claimed' => $practiceCount > 0
                && app(StudyXpService::class)->hasClaimedPracticeXp($user, $deck->id),
            'practice_xp_reward' => $deck->effectivePracticeXp(),
            'expired' => $request->boolean('expired'),
            'empty' => $request->boolean('empty'),
        ]);
    }

    public function start(Request $request, StudyDeck $deck, StudySessionService $sessions)
    {
        $user = $request->user();
        $this->ensureDeckIsVisible($deck, $user);

        $session = $sessions->open($deck, $user, CarbonImmutable::now());

        if ($session === null) {
            return redirect()->route('study.show', ['deck' => $deck, 'empty' => 1]);
        }

        return redirect()->route('study.session', $session);
    }

    /** Start (or resume) a first-pass Learn session over the deck's unseen cards. */
    public function startLearn(Request $request, StudyDeck $deck, StudySessionService $sessions)
    {
        $user = $request->user();
        $this->ensureDeckIsVisible($deck, $user);

        $session = $sessions->openLearn(
            $deck,
            $user,
            CarbonImmutable::now(),
            $request->boolean('review'),
        );

        if ($session === null) {
            return redirect()->route('study.show', ['deck' => $deck, 'empty' => 1]);
        }

        return redirect()->route('study.session', $session);
    }

    public function session(Request $request, StudySession $session, StudySessionService $sessions): Response|RedirectResponse
    {
        $this->ensureSessionBelongsTo($session, $request->user());
        $now = CarbonImmutable::now();

        if ($sessions->expireIfStale($session, $now)) {
            return redirect()->route('study.show', [
                'deck' => $session->study_deck_id,
                'expired' => 1,
            ]);
        }

        if (! in_array($session->status, [StudySession::STATUS_ACTIVE, StudySession::STATUS_COMPLETED], true)) {
            return redirect()->route('study.show', ['deck' => $session->study_deck_id]);
        }

        $session->loadMissing('deck:id,title,slug,practice_xp,explain_with_echo');

        $progress = [
            'total' => $session->cards_total,
            'completed' => $session->cards_completed,
            'remaining' => $session->items()->whereNull('answered_at')->count(),
        ];

        if ($session->isComplete()) {
            return Inertia::render('Study/Session', [
                'session' => $this->serializeSession($session, $progress),
                'card' => null,
                'summary' => $this->summary($session, $request->user()),
            ]);
        }

        $item = $sessions->nextItem($session);

        if ($item === null) {
            $sessions->complete($session, $now);

            return redirect()->route('study.session', $session);
        }

        $card = $item->card;

        return Inertia::render('Study/Session', [
            'session' => $this->serializeSession($session, $progress),
            'card' => [
                'item_id' => $item->id,
                'id' => $card->id,
                'type' => $card->type->value,
                'type_label' => $card->type->label(),
                'front' => $card->promptText(),
                'image_url' => $card->imageUrl(),
                'image_alt' => $card->image_alt,
                'options' => $card->reviewOptions(),
                'back' => $card->answerText(),
                'explanation' => $card->explanation,
                'position' => $progress['completed'] + 1,
                'intervals' => $session->mode === StudySession::MODE_LEARN
                    ? null
                    : $sessions->previewIntervals($card, $request->user(), $now),
            ],
            'summary' => null,
        ]);
    }

    public function answer(Request $request, StudySession $session, StudySessionService $sessions)
    {
        $this->ensureSessionBelongsTo($session, $request->user());

        $validated = $request->validate([
            'item_id' => ['required', 'integer'],
            'rating' => ['required', Rule::enum(StudyRating::class)],
            'elapsed_ms' => ['nullable', 'integer', 'min:0', 'max:3600000'],
        ]);

        $item = StudySessionItem::query()
            ->whereKey($validated['item_id'])
            ->where('study_session_id', $session->id)
            ->firstOrFail();

        try {
            $sessions->answer(
                $session,
                $item,
                StudyRating::from($validated['rating']),
                isset($validated['elapsed_ms']) ? (int) $validated['elapsed_ms'] : null,
            );

            app(StreakService::class)->touch($request->user());
        } catch (DomainException $exception) {
            return back()->withErrors(['study' => $exception->getMessage()]);
        }

        return redirect()->route('study.session', $session);
    }

    public function explain(Request $request, StudyCard $card): JsonResponse
    {
        /** @var StudyDeck|null $deck */
        $deck = $card->deck;

        abort_if($deck === null, 404);

        $this->ensureDeckIsVisible($deck, $request->user());

        abort_unless(
            $deck->explain_with_echo,
            403,
            'Explain with Echo is turned off for this deck.',
        );

        abort_if(
            StudentPageRegistry::controlFor('chats')['mode'] === StudentPageRegistry::MODE_DISABLED,
            403,
            'Echo is not available right now.',
        );

        // Explanations are card content, not per-student state, so one
        // generation is reused until the card is edited.
        $cacheKey = 'study.explain.'.$card->id.'.'.($card->updated_at?->getTimestamp() ?? 0);

        try {
            $explanation = Cache::remember(
                $cacheKey,
                now()->addHours(6),
                fn (): string => app(AiQuestionGeneratorService::class)->explainStudyCard(
                    $card->promptText(),
                    $card->answerText(),
                    $card->explanation,
                ),
            );
        } catch (Throwable $exception) {
            Log::warning('Study card explanation failed: '.$exception->getMessage());

            return response()->json([
                'message' => 'Echo could not explain this card right now. Please try again.',
            ], 503);
        }

        $explanation = trim((string) $explanation);

        if ($explanation === '') {
            return response()->json([
                'message' => 'Echo did not return an explanation. Please try again.',
            ], 503);
        }

        return response()->json(['explanation' => $explanation]);
    }

    public function abandon(Request $request, StudySession $session, StudySessionService $sessions): RedirectResponse
    {
        $this->ensureSessionBelongsTo($session, $request->user());

        $sessions->abandon($session, CarbonImmutable::now());

        return redirect()->route('study.show', ['deck' => $session->study_deck_id]);
    }

    /**
     * One card in the deck browser. Fronts are always shown; answers only
     * appear once the student has seen the card (a state row exists), so
     * browsing a fresh deck never leaks what the student is about to recall.
     *
     * @return array{id: int, type: string, type_label: string, front: string, back: string|null, bucket: string, weak: bool}
     */
    private function serializeCardPreview(StudyCard $card, StudyDeckPath $path): array
    {
        $state = $card->states->first();

        return [
            'id' => (int) $card->id,
            'type' => $card->type->value,
            'type_label' => $card->type->label(),
            'front' => $card->promptText(),
            'image_url' => $card->imageUrl(),
            'image_alt' => $card->image_alt,
            'back' => $state !== null ? $card->answerText() : null,
            'bucket' => $state !== null
                ? $path->bucket($state->state, (int) $state->interval_days)
                : 'new',
            'weak' => $state !== null && (int) $state->lapses > 0,
        ];
    }

    private function ensureDeckIsVisible(StudyDeck $deck, User $user): void
    {
        abort_unless($deck->isVisibleTo($user), 403, 'This deck is not available to you.');
    }

    /**
     * @param  array{course: array{id: int, name: string}, module: array{id: int, title: string}, lesson: array{id: int, title: string}, lesson_completed: bool, lesson_url: string}|null  $courseContext
     * @return array{kind: string, label: string, title?: string|null, url: string|null, notes?: string|null, lesson_completed?: bool}|null
     */
    private function deckSource(StudyDeck $deck, User $user, ?array $courseContext = null): ?array
    {
        if ($deck->sourceLesson !== null) {
            // The lesson itself lives on the lesson page; the deck page only
            // links to it instead of duplicating the content inline.
            return [
                'kind' => 'lesson',
                'label' => 'Lesson: '.$deck->sourceLesson->title,
                'title' => $deck->sourceLesson->title,
                'url' => $courseContext['lesson_url'] ?? null,
                'lesson_completed' => (bool) ($courseContext['lesson_completed'] ?? false),
            ];
        }

        if ($deck->sourceMaterial !== null) {
            return [
                'kind' => 'material',
                'label' => 'Material: '.$deck->sourceMaterial->title,
                'url' => $deck->sourceMaterial->isVisibleTo($user)
                    ? route('library.file', $deck->sourceMaterial)
                    : null,
            ];
        }

        if ($deck->sourceExam !== null) {
            return [
                'kind' => 'exam',
                'label' => 'From exam: '.$deck->sourceExam->title,
                'url' => null,
            ];
        }

        return null;
    }

    private function ensureSessionBelongsTo(StudySession $session, User $user): void
    {
        abort_unless((int) $session->user_id === (int) $user->id, 403);
        abort_unless(
            in_array($session->mode, [StudySession::MODE_REVIEW, StudySession::MODE_LEARN], true),
            404,
        );
    }

    /**
     * @param  array{total: int, completed: int, remaining: int}  $progress
     */
    private function serializeSession(StudySession $session, array $progress): array
    {
        return [
            'id' => $session->id,
            'deck_id' => $session->study_deck_id,
            'deck_title' => $session->deck?->title ?? 'Study deck',
            'explain_with_echo' => (bool) $session->deck?->explain_with_echo,
            'mode' => $session->mode,
            'status' => $session->status,
            'progress' => $progress,
            'xp_awarded' => max(0, (int) $session->xp_awarded),
            'started_at' => $session->started_at?->toIso8601String(),
            'completed_at' => $session->completed_at?->toIso8601String(),
            'expires_at' => $session->expires_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{completed: int, reviewed: int, correct: int, accuracy: int, minutes: int, xp_earned: int, xp_cap_reached: bool, xp_summary: array<string, int|bool>, ratings: array<string, int>, hardest: array<int, array{id: int, front: string, again_count: int}>, next_step: array{kind: string, label: string, url: string}|null}
     */
    private function summary(StudySession $session, ?User $user = null): array
    {
        $logs = StudyReviewLog::query()
            ->where('study_session_id', $session->id)
            ->get(['study_card_id', 'rating', 'elapsed_ms']);

        $totalRatings = $logs->count();
        $again = $logs->where('rating', StudyRating::Again)->count();
        $correct = $totalRatings - $again;
        $elapsedMs = (int) $logs->sum('elapsed_ms');
        $xpEarned = (int) $session->xp_awarded;
        $awardDate = ($session->completed_at ?? CarbonImmutable::now())->toDateString();
        $dailyCap = max(0, (int) config('study.daily.xp_daily_cap', 40));
        $todayXp = (int) (StudyDailyAward::query()
            ->where('user_id', $session->user_id)
            ->whereDate('awarded_on', $awardDate)
            ->value('xp_awarded') ?? 0);
        $owner = $user ?? User::query()->findOrFail($session->user_id);

        $nextStep = $this->nextStepForSession($session, $owner);
        $courseReturn = null;

        if (($nextStep['kind'] ?? null) === 'practice') {
            $deck = StudyDeck::query()
                ->with('sourceLesson.module.course:id,uuid,name,workspace_id')
                ->find($session->study_deck_id);

            if ($deck !== null) {
                $context = app(StudyDeckPath::class)->courseContext($deck, $owner);

                if ($context !== null) {
                    $courseReturn = [
                        'label' => 'Back to lesson',
                        'url' => $context['lesson_url'],
                    ];
                }
            }
        }

        return [
            'completed' => $session->cards_completed,
            'reviewed' => $logs->pluck('study_card_id')->unique()->count(),
            'correct' => $correct,
            'accuracy' => $totalRatings > 0 ? (int) round(($correct / $totalRatings) * 100) : 0,
            'minutes' => $elapsedMs > 0 ? max(1, (int) ceil($elapsedMs / 60_000)) : 0,
            'xp_earned' => $xpEarned,
            'xp_cap_reached' => $dailyCap > 0 && $todayXp >= $dailyCap,
            'xp_summary' => app(StudyXpService::class)->summaryForSession($owner, $session),
            'ratings' => collect(StudyRating::cases())
                ->mapWithKeys(fn (StudyRating $rating): array => [
                    $rating->value => $logs->where('rating', $rating)->count(),
                ])
                ->all(),
            'hardest' => $this->hardestCards($session),
            'next_step' => $nextStep,
            'course_return' => $courseReturn,
        ];
    }

    /**
     * Cards the student rated Again in this session, worst first.
     *
     * @return array<int, array{id: int, front: string, again_count: int}>
     */
    private function hardestCards(StudySession $session): array
    {
        return StudyReviewLog::query()
            ->where('study_session_id', $session->id)
            ->where('rating', StudyRating::Again)
            ->join('study_cards', 'study_cards.id', '=', 'study_review_logs.study_card_id')
            ->selectRaw('study_cards.id, study_cards.front, COUNT(*) as again_count')
            ->groupBy('study_cards.id', 'study_cards.front')
            ->orderByDesc('again_count')
            ->limit(3)
            ->get()
            ->map(fn ($row): array => [
                'id' => (int) $row->id,
                'front' => (string) $row->front,
                'again_count' => (int) $row->again_count,
            ])
            ->values()
            ->all();
    }

    /**
     * @return array{kind: string, label: string, url: string}|null
     */
    private function nextStepForSession(StudySession $session, User $owner): ?array
    {
        // The session's deck is loaded with a partial column list elsewhere in
        // this controller, so re-fetch the full row for the source-lesson chain.
        $deck = StudyDeck::query()
            ->with('sourceLesson.module.course:id,uuid,name,workspace_id')
            ->find($session->study_deck_id);

        if ($deck === null) {
            return null;
        }

        return app(StudyDeckPath::class)->nextStep($deck, $owner, 'review');
    }

    /**
     * @param  array<int, int>  $deckIds
     * @return array<int, array{label: string, date: string, count: int}>
     */
    private function forecast(array $deckIds, User $user, CarbonImmutable $now): array
    {
        $start = $now->startOfDay();
        $counts = array_fill(0, 7, 0);

        if ($deckIds !== []) {
            $states = StudyCardState::query()
                ->where('user_id', $user->id)
                ->whereHas('card', fn (Builder $card) => $card->whereIn('study_deck_id', $deckIds))
                ->whereNotNull('due_at')
                ->where('due_at', '<', $start->addDays(7))
                ->get(['due_at']);

            foreach ($states as $state) {
                $day = (int) $start->diffInDays($state->due_at->startOfDay(), false);
                $counts[max(0, min(6, $day))]++;
            }
        }

        $forecast = [];

        for ($offset = 0; $offset < 7; $offset++) {
            $date = $start->addDays($offset);
            $forecast[] = [
                'label' => match ($offset) {
                    0 => 'Today',
                    1 => 'Tomorrow',
                    default => $date->format('D'),
                },
                'date' => $date->toDateString(),
                'count' => $counts[$offset],
            ];
        }

        return $forecast;
    }

    /**
     * @param  array<int, int>  $deckIds
     * @return array{total: int, seen: int, mastered: int, percent: int}
     */
    private function mastery(array $deckIds, User $user): array
    {
        if ($deckIds === []) {
            return ['total' => 0, 'seen' => 0, 'mastered' => 0, 'percent' => 0];
        }

        $total = StudyCard::query()->whereIn('study_deck_id', $deckIds)->count();
        $threshold = (int) config('study.srs.mastery_interval_days', 21);
        $states = StudyCardState::query()
            ->where('user_id', $user->id)
            ->whereHas('card', fn (Builder $card) => $card->whereIn('study_deck_id', $deckIds))
            ->get(['interval_days']);

        $mastered = $states->filter(fn (StudyCardState $state): bool => $state->interval_days >= $threshold)->count();

        return [
            'total' => $total,
            'seen' => $states->count(),
            'mastered' => $mastered,
            'percent' => $total > 0 ? (int) round(($mastered / $total) * 100) : 0,
        ];
    }

    private function streak(User $user, CarbonImmutable $now): int
    {
        $dates = StudyReviewLog::query()
            ->where('user_id', $user->id)
            ->where('reviewed_at', '>=', $now->subDays(365))
            ->pluck('reviewed_at')
            ->map(fn ($date): string => CarbonImmutable::parse($date)->toDateString())
            ->unique();

        $cursor = $now->startOfDay();

        if (! $dates->contains($cursor->toDateString())) {
            $cursor = $cursor->subDay();
        }

        $streak = 0;

        while ($dates->contains($cursor->toDateString())) {
            $streak++;
            $cursor = $cursor->subDay();
        }

        return $streak;
    }
}
