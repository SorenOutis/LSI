<?php

namespace App\Http\Controllers;

use App\Enums\StudyRating;
use App\Models\StudyCard;
use App\Models\StudyCardState;
use App\Models\StudyDailyAward;
use App\Models\StudyDeck;
use App\Models\StudyReviewLog;
use App\Models\StudySession;
use App\Models\StudySessionItem;
use App\Models\User;
use App\Services\AiQuestionGeneratorService;
use App\Services\StreakService;
use App\Study\StudyDailyLimits;
use App\Study\StudyPracticeService;
use App\Study\StudySessionService;
use App\Support\StudentPageRegistry;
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
    public function index(Request $request, StudyDailyLimits $dailyLimits): Response
    {
        $user = $request->user();
        $now = CarbonImmutable::now();
        $sectionIds = $user->sections()->pluck('sections.id')->all();

        $search = trim((string) $request->query('search', ''));
        $subject = trim((string) $request->query('subject', ''));

        $base = StudyDeck::query()
            ->published()
            ->visibleToSections($sectionIds);

        $subjects = (clone $base)
            ->whereNotNull('subject')
            ->distinct()
            ->orderBy('subject')
            ->pluck('subject')
            ->values();

        $decks = $base
            ->with('sections:id,name')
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
                    ->orWhere('subject', 'like', '%'.$search.'%'),
            ))
            ->when($subject !== '', fn (Builder $query) => $query->where('subject', $subject))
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

        $payload = $decks->map(function (StudyDeck $deck) use ($activeSessions, $remaining): array {
            $deckRemaining = $remaining[$deck->id] ?? ['new' => 0, 'reviews' => 0];
            $totalNew = (int) $deck->new_cards_count;
            $totalDue = (int) $deck->due_cards_count;
            $newCount = min($totalNew, $deckRemaining['new']);
            $dueCount = min($totalDue, $deckRemaining['reviews']);
            $session = $activeSessions->get($deck->id);

            return [
                'id' => $deck->id,
                'title' => $deck->title,
                'slug' => $deck->slug,
                'description' => $deck->description,
                'subject' => $deck->subject,
                'cards_count' => (int) $deck->cards_count,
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
            ];
        })->values();

        $deckIds = $decks->pluck('id')->all();

        return Inertia::render('Study/Index', [
            'decks' => $payload,
            'subjects' => $subjects,
            'filters' => [
                'search' => $search,
                'subject' => $subject,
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
        ]);
    }

    public function show(Request $request, StudyDeck $deck, StudyDailyLimits $dailyLimits): Response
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

        $practiceCount = min(
            $deck->cards()
                ->whereIn('type', (new StudyPracticeService)->gradableTypes())
                ->count(),
            StudyPracticeService::MAX_QUESTIONS,
        );

        $deck->loadMissing([
            'sourceExam:id,title',
            'sourceLesson:id,course_module_id,title',
            'sourceLesson.module:id,course_id,title',
            'sourceMaterial',
        ]);

        return Inertia::render('Study/Show', [
            'deck' => [
                'id' => $deck->id,
                'title' => $deck->title,
                'slug' => $deck->slug,
                'description' => $deck->description,
                'subject' => $deck->subject,
                'source' => $this->deckSource($deck, $user),
                'cards_count' => $deck->cards()->count(),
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
            ],
            'active_session_id' => $activeSession?->id,
            'practice_count' => $practiceCount,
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

        $session->loadMissing('deck:id,title,slug,explain_with_echo');

        $progress = [
            'total' => $session->cards_total,
            'completed' => $session->cards_completed,
            'remaining' => $session->items()->whereNull('answered_at')->count(),
        ];

        if ($session->isComplete()) {
            return Inertia::render('Study/Session', [
                'session' => $this->serializeSession($session, $progress),
                'card' => null,
                'summary' => $this->summary($session),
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
                'options' => $card->reviewOptions(),
                'back' => $card->answerText(),
                'explanation' => $card->explanation,
                'position' => $progress['completed'] + 1,
                'intervals' => $sessions->previewIntervals($card, $request->user(), $now),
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

    private function ensureDeckIsVisible(StudyDeck $deck, User $user): void
    {
        abort_unless($deck->isVisibleTo($user), 403, 'This deck is not available to you.');
    }

    /**
     * @return array{kind: string, label: string, url: string|null}|null
     */
    private function deckSource(StudyDeck $deck, User $user): ?array
    {
        if ($deck->sourceLesson !== null) {
            $courseId = $deck->sourceLesson->module?->course_id;

            return [
                'kind' => 'lesson',
                'label' => 'Lesson: '.$deck->sourceLesson->title,
                'url' => $courseId !== null
                    ? route('courses.lesson', ['course' => $courseId, 'lesson' => $deck->sourceLesson->id])
                    : null,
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
        abort_unless($session->mode === StudySession::MODE_REVIEW, 404);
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
            'status' => $session->status,
            'progress' => $progress,
            'started_at' => $session->started_at?->toIso8601String(),
            'completed_at' => $session->completed_at?->toIso8601String(),
            'expires_at' => $session->expires_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{completed: int, reviewed: int, correct: int, accuracy: int, minutes: int, xp_earned: int, xp_cap_reached: bool, ratings: array<string, int>}
     */
    private function summary(StudySession $session): array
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

        return [
            'completed' => $session->cards_completed,
            'reviewed' => $logs->pluck('study_card_id')->unique()->count(),
            'correct' => $correct,
            'accuracy' => $totalRatings > 0 ? (int) round(($correct / $totalRatings) * 100) : 0,
            'minutes' => $elapsedMs > 0 ? max(1, (int) ceil($elapsedMs / 60_000)) : 0,
            'xp_earned' => $xpEarned,
            'xp_cap_reached' => $dailyCap > 0 && $todayXp >= $dailyCap,
            'ratings' => collect(StudyRating::cases())
                ->mapWithKeys(fn (StudyRating $rating): array => [
                    $rating->value => $logs->where('rating', $rating)->count(),
                ])
                ->all(),
        ];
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
