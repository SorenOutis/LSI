<?php

namespace App\Http\Controllers;

use App\Enums\StudyCardType;
use App\Enums\StudyRating;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\StudyReviewLog;
use App\Models\StudySession;
use App\Models\User;
use App\Study\StudyPracticeService;
use App\Study\StudySessionService;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class StudyController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $now = CarbonImmutable::now();
        $sectionIds = $user->sections()->pluck('sections.id')->all();

        $decks = StudyDeck::query()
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
            ->published()
            ->visibleToSections($sectionIds)
            ->orderBy('title')
            ->get();

        $activeSessions = StudySession::query()
            ->where('user_id', $user->id)
            ->where('mode', StudySession::MODE_REVIEW)
            ->where('status', StudySession::STATUS_ACTIVE)
            ->whereIn('study_deck_id', $decks->pluck('id'))
            ->get()
            ->keyBy('study_deck_id');

        $payload = $decks->map(function (StudyDeck $deck) use ($activeSessions): array {
            $newCount = min((int) $deck->new_cards_count, $this->cap($deck->new_cards_per_day, 'new_cards'));
            $dueCount = min((int) $deck->due_cards_count, $this->cap($deck->reviews_per_day, 'reviews'));
            $session = $activeSessions->get($deck->id);

            return [
                'id' => $deck->id,
                'title' => $deck->title,
                'slug' => $deck->slug,
                'description' => $deck->description,
                'cards_count' => (int) $deck->cards_count,
                'new_count' => $newCount,
                'due_count' => $dueCount,
                'available_count' => $newCount + $dueCount,
                'sections' => $deck->sections->map(fn ($section): array => [
                    'id' => $section->id,
                    'name' => $section->name,
                ])->values(),
                'active_session_id' => $session?->id,
            ];
        })->values();

        return Inertia::render('Study/Index', [
            'decks' => $payload,
            'totals' => [
                'decks' => $payload->count(),
                'due' => $payload->sum('due_count'),
                'new' => $payload->sum('new_count'),
            ],
        ]);
    }

    public function show(Request $request, StudyDeck $deck): Response
    {
        $user = $request->user();
        $this->ensureDeckIsVisible($deck, $user);

        $now = CarbonImmutable::now();

        $newCount = $deck->cards()
            ->whereDoesntHave('states', fn (Builder $states) => $states->where('user_id', $user->id))
            ->count();
        $dueCount = $deck->cards()
            ->whereHas('states', fn (Builder $states) => $states
                ->where('user_id', $user->id)
                ->whereNotNull('due_at')
                ->where('due_at', '<=', $now))
            ->count();

        $activeSession = StudySession::query()
            ->where('user_id', $user->id)
            ->where('study_deck_id', $deck->id)
            ->where('mode', StudySession::MODE_REVIEW)
            ->where('status', StudySession::STATUS_ACTIVE)
            ->latest('id')
            ->first();

        $practiceCount = min(
            $deck->cards()
                ->whereIn('type', (new StudyPracticeService)->gradableTypes())
                ->count(),
            StudyPracticeService::MAX_QUESTIONS,
        );

        return Inertia::render('Study/Show', [
            'deck' => [
                'id' => $deck->id,
                'title' => $deck->title,
                'slug' => $deck->slug,
                'description' => $deck->description,
                'cards_count' => $deck->cards()->count(),
                'sections' => $deck->sections()->get(['sections.id', 'sections.name'])
                    ->map(fn ($section): array => ['id' => $section->id, 'name' => $section->name])
                    ->values(),
            ],
            'counts' => [
                'new' => min($newCount, $this->cap($deck->new_cards_per_day, 'new_cards')),
                'due' => min($dueCount, $this->cap($deck->reviews_per_day, 'reviews')),
                'total_new' => $newCount,
                'total_due' => $dueCount,
            ],
            'active_session_id' => $activeSession?->id,
            'practice_count' => $practiceCount,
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

    public function session(Request $request, StudySession $session, StudySessionService $sessions): Response
    {
        $this->ensureSessionBelongsTo($session, $request->user());
        $session->loadMissing('deck:id,title,slug');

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
            $sessions->complete($session, CarbonImmutable::now());

            return redirect()->route('study.session', $session);
        }

        $card = $item->card;

        return Inertia::render('Study/Session', [
            'session' => $this->serializeSession($session, $progress),
            'card' => [
                'id' => $card->id,
                'type' => $card->type->value,
                'type_label' => $card->type->label(),
                'front' => $card->front,
                'back' => $this->reviewAnswer($card),
                'explanation' => $card->explanation,
                'position' => $progress['completed'] + 1,
            ],
            'summary' => null,
        ]);
    }

    public function answer(Request $request, StudySession $session, StudySessionService $sessions)
    {
        $this->ensureSessionBelongsTo($session, $request->user());

        $validated = $request->validate([
            'rating' => ['required', Rule::enum(StudyRating::class)],
            'elapsed_ms' => ['nullable', 'integer', 'min:0', 'max:3600000'],
        ]);

        $item = $sessions->nextItem($session);

        abort_if($item === null, 409, 'This session has no cards left to answer.');

        $sessions->answer(
            $session,
            $item,
            StudyRating::from($validated['rating']),
            isset($validated['elapsed_ms']) ? (int) $validated['elapsed_ms'] : null,
        );

        return redirect()->route('study.session', $session);
    }

    private function ensureDeckIsVisible(StudyDeck $deck, User $user): void
    {
        abort_unless($deck->isVisibleTo($user), 403, 'This deck is not available to you.');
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
            'status' => $session->status,
            'progress' => $progress,
            'started_at' => $session->started_at?->toIso8601String(),
            'completed_at' => $session->completed_at?->toIso8601String(),
        ];
    }

    /**
     * @return array{completed: int, correct: int, accuracy: int, minutes: int, ratings: array<string, int>}
     */
    private function summary(StudySession $session): array
    {
        $ratings = StudyReviewLog::query()
            ->where('study_session_id', $session->id)
            ->selectRaw('rating, count(*) as total')
            ->groupBy('rating')
            ->pluck('total', 'rating')
            ->all();

        $completed = $session->cards_completed;
        $minutes = $session->started_at && $session->completed_at
            ? max(1, (int) $session->started_at->diffInMinutes($session->completed_at))
            : 0;

        return [
            'completed' => $completed,
            'correct' => $session->cards_correct,
            'accuracy' => $completed > 0 ? (int) round(($session->cards_correct / $completed) * 100) : 0,
            'minutes' => $minutes,
            'ratings' => collect(StudyRating::cases())
                ->mapWithKeys(fn (StudyRating $rating): array => [
                    $rating->value => (int) ($ratings[$rating->value] ?? 0),
                ])
                ->all(),
        ];
    }

    private function reviewAnswer(StudyCard $card): string
    {
        if (filled($card->back)) {
            return (string) $card->back;
        }

        if ($card->type === StudyCardType::Identification) {
            return str_replace('|', ' or ', (string) $card->answer_text);
        }

        foreach ($card->options ?? [] as $option) {
            if (($option['is_correct'] ?? false) === true) {
                return (string) ($option['text'] ?? '');
            }
        }

        return '';
    }

    private function cap(?int $value, string $configKey): int
    {
        return max(0, $value ?? (int) config("study.daily.{$configKey}", 0));
    }
}
