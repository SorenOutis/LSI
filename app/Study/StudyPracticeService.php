<?php

namespace App\Study;

use App\Enums\StudyCardType;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\StudySession;
use App\Models\StudySessionItem;
use App\Models\User;
use App\Support\AnswerNormalizer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Practice drills: a one-shot quiz over a deck's auto-graded cards. Unlike
 * review sessions, practice never touches spaced-repetition state, so a wrong
 * guess costs nothing in the student's schedule.
 */
class StudyPracticeService
{
    public const MAX_QUESTIONS = 30;

    // Version of the Q1 and authored-shuffle rules, stored on each saved
    // option set. Items without this version predate those fixes and get
    // one rebuild.
    private const OPTIONS_VERSION = 2;

    private const OPTIONS_VERSION_KEY = 'options_version';

    /**
     * Start a practice attempt, weakest cards first. The ordering uses the
     * student's lapse count so repeated practice focuses on trouble spots
     * instead of always replaying the first cards in authoring order.
     */
    public function start(StudyDeck $deck, User $user, CarbonImmutable $now): ?StudySession
    {
        $cards = $this->eligibleCards($deck, $user)
            ->take(self::MAX_QUESTIONS)
            ->values();

        if ($cards->isEmpty()) {
            return null;
        }

        return $this->createSession($deck, $user, $cards->pluck('id'), $now);
    }

    /** Number of answerable practice questions available in this deck. */
    public function answerableCount(StudyDeck $deck): int
    {
        return min($this->eligibleCards($deck)->count(), self::MAX_QUESTIONS);
    }

    public const COURSE_TEST_PASS_PERCENT = 60;

    public const MAX_HINTS_PER_SESSION = 2;

    /** The student's finished drill for this deck, if one exists. */
    public function completedAttempt(StudyDeck $deck, User $user): ?StudySession
    {
        return StudySession::query()
            ->where('user_id', $user->id)
            ->where('study_deck_id', $deck->id)
            ->where('mode', StudySession::MODE_PRACTICE)
            ->where('status', StudySession::STATUS_COMPLETED)
            ->latest('completed_at')
            ->latest('id')
            ->first();
    }

    /** Latest completed attempt on a course test that met the passing score. */
    public function passedAttempt(StudyDeck $deck, User $user): ?StudySession
    {
        return StudySession::query()
            ->where('user_id', $user->id)
            ->where('study_deck_id', $deck->id)
            ->where('mode', StudySession::MODE_PRACTICE)
            ->where('status', StudySession::STATUS_COMPLETED)
            ->latest('completed_at')
            ->latest('id')
            ->get()
            ->first(fn (StudySession $session): bool => $this->passedCourseTest($session));
    }

    /** Whether a completed practice session meets the minimum passing score for a course test. */
    public function passedCourseTest(StudySession $session): bool
    {
        $total = (int) $session->cards_completed;

        if ($total <= 0) {
            return false;
        }

        $accuracy = (int) round(((int) $session->cards_correct / $total) * 100);

        return $accuracy >= self::COURSE_TEST_PASS_PERCENT;
    }

    /** An unexpired drill the student can resume instead of starting another. */
    public function activeAttempt(StudyDeck $deck, User $user, CarbonImmutable $now): ?StudySession
    {
        return StudySession::query()
            ->where('user_id', $user->id)
            ->where('study_deck_id', $deck->id)
            ->where('mode', StudySession::MODE_PRACTICE)
            ->where('status', StudySession::STATUS_ACTIVE)
            ->where(fn ($query) => $query
                ->whereNull('expires_at')
                ->orWhere('expires_at', '>', $now))
            ->latest('id')
            ->first();
    }

    /** Start a drill containing only the cards missed in a completed attempt. */
    public function retry(StudySession $source, User $user, CarbonImmutable $now): ?StudySession
    {
        if (! $source->isComplete()) {
            return null;
        }

        $cardIds = $source->items()
            ->where('is_correct', false)
            ->orderBy('position')
            ->pluck('study_card_id');

        if ($cardIds->isEmpty() || $source->deck === null) {
            return null;
        }

        return $this->createSession($source->deck, $user, $cardIds, $now);
    }

    /**
     * @param  Collection<int, int>  $cardIds
     */
    private function createSession(StudyDeck $deck, User $user, Collection $cardIds, CarbonImmutable $now): StudySession
    {
        $allDeckCards = $deck->cards()
            ->orderBy('position')
            ->orderBy('id')
            ->get();
        $cardsById = $allDeckCards->keyBy('id');

        return DB::transaction(function () use ($deck, $user, $cardIds, $now, $allDeckCards, $cardsById): StudySession {
            $session = StudySession::create([
                'workspace_id' => $deck->workspace_id,
                'user_id' => $user->id,
                'study_deck_id' => $deck->id,
                'mode' => StudySession::MODE_PRACTICE,
                'status' => StudySession::STATUS_ACTIVE,
                'cards_total' => $cardIds->count(),
                'cards_completed' => 0,
                'cards_correct' => 0,
                'xp_awarded' => 0,
                'started_at' => $now,
                'last_activity_at' => $now,
                'expires_at' => $now->addHours(max(1, (int) config('study.session_ttl_hours', 24))),
            ]);

            $timestamp = $now->toDateTimeString();

            StudySessionItem::query()->insert($cardIds->values()->map(function (int $cardId, int $index) use ($session, $timestamp, $allDeckCards, $cardsById): array {
                /** @var StudyCard|null $card */
                $card = $cardsById->get($cardId);
                $response = null;

                if ($card !== null && $card->type === StudyCardType::Basic) {
                    $generated = $this->buildGeneratedOptions($card, $allDeckCards);

                    if ($generated !== []) {
                        $response = json_encode(['generated_options' => $generated, self::OPTIONS_VERSION_KEY => self::OPTIONS_VERSION], JSON_THROW_ON_ERROR);
                    }
                } elseif ($card !== null && $card->type === StudyCardType::MultipleChoice) {
                    // Authored cards usually store the correct choice first.
                    // Fixing that order in the data would not help cards a
                    // teacher wrote by hand, so shuffle a copy for this
                    // attempt and keep the shuffled order on the item. Every
                    // later step (payload, hint, check, grading, results)
                    // reads this same order, never the stored card order.
                    $display = $this->shuffledAuthoredOptions($card);

                    if ($display !== []) {
                        $response = json_encode(['display_options' => $display, self::OPTIONS_VERSION_KEY => self::OPTIONS_VERSION], JSON_THROW_ON_ERROR);
                    }
                }

                return [
                    'study_session_id' => $session->id,
                    'study_card_id' => $cardId,
                    'position' => $index,
                    'response' => $response,
                    'created_at' => $timestamp,
                    'updated_at' => $timestamp,
                ];
            })->all());

            return $session;
        });
    }

    /**
     * Quiz payload: prompts and options only. Correct answers, explanations and
     * the card back are withheld until the attempt is submitted.
     *
     * @return array<int, array<string, mixed>>
     */
    public function questions(StudySession $session): array
    {
        $this->rebuildStaleOptions($session);

        return $this->items($session)
            ->map(function (StudySessionItem $item): array {
                $card = $item->card;
                $generatedOptions = $this->generatedOptions($item);

                if ($generatedOptions !== null) {
                    return [
                        'id' => $item->id,
                        'study_card_id' => $card->id,
                        'type' => StudyCardType::MultipleChoice->value,
                        'type_label' => 'Multiple choice',
                        'front' => $card->promptText(),
                        'image_url' => $card->imageUrl(),
                        'image_alt' => $card->image_alt,
                        'options' => array_map(
                            static fn (array $option): array => ['text' => (string) ($option['text'] ?? '')],
                            $generatedOptions,
                        ),
                    ];
                }

                if ($card->type === StudyCardType::Cloze) {
                    return [
                        'id' => $item->id,
                        'study_card_id' => $card->id,
                        'type' => StudyCardType::Cloze->value,
                        'type_label' => $card->type->label(),
                        'front' => $card->promptText(),
                        'image_url' => $card->imageUrl(),
                        'image_alt' => $card->image_alt,
                        'options' => null,
                    ];
                }

                return [
                    'id' => $item->id,
                    'study_card_id' => $card->id,
                    'type' => $card->type->value,
                    'type_label' => $card->type->label(),
                    'front' => $card->front,
                    'image_url' => $card->imageUrl(),
                    'image_alt' => $card->image_alt,
                    'options' => $this->displayOptions($item) !== null
                        ? array_map(
                            static fn (array $option): array => ['text' => (string) ($option['text'] ?? '')],
                            $this->displayOptions($item),
                        )
                        : $this->optionTexts($card),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Grade a submitted attempt. Every question is graded server-side inside one
     * transaction; an unanswered question counts as incorrect. Returns false if
     * another request already completed the attempt.
     *
     * @param  array<int|string, mixed>  $answers
     */
    public function grade(StudySession $session, array $answers, CarbonImmutable $now): bool
    {
        return DB::transaction(function () use ($session, $answers, $now): bool {
            $session = StudySession::query()
                ->whereKey($session->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($session->status !== StudySession::STATUS_ACTIVE) {
                return false;
            }

            $this->rebuildStaleOptions($session);

            $items = $this->items($session);
            $correct = 0;

            foreach ($items as $item) {
                $value = $answers[$item->id] ?? null;
                $isCorrect = $this->isCorrectItem($item, $value);
                $correct += $isCorrect ? 1 : 0;

                $existingResponse = is_array($item->response) ? $item->response : [];

                $item->forceFill([
                    'answered_at' => $now,
                    'is_correct' => $isCorrect,
                    'response' => array_merge($existingResponse, [
                        'value' => is_scalar($value) ? $value : null,
                    ]),
                ])->save();
            }

            $session->forceFill([
                'status' => StudySession::STATUS_COMPLETED,
                'cards_completed' => $items->count(),
                'cards_correct' => $correct,
                'completed_at' => $now,
                'last_activity_at' => $now,
                'expires_at' => null,
            ])->save();

            return true;
        });
    }

    /**
     * Result payload shown only after submit: each question with the student's
     * answer, the correct answer and the explanation, plus the check header
     * facts (best streak, seconds taken, hints used) for lesson tests.
     *
     * @return array{correct: int, total: int, accuracy: int, xp_earned: int, xp_already_claimed: bool, xp_cap_reached: bool, xp_summary: array<string, int|bool>, best_streak: int, duration_seconds: int, hints_used: int, items: array<int, array<string, mixed>>}
     */
    public function results(StudySession $session, ?User $user = null): array
    {
        $items = $this->items($session);
        $xpEarned = (int) $session->xp_awarded;
        $alreadyClaimed = $xpEarned === 0
            && $session->study_deck_id !== null
            && StudySession::withoutGlobalScopes()
                ->where('user_id', $session->user_id)
                ->where('study_deck_id', $session->study_deck_id)
                ->where('mode', StudySession::MODE_PRACTICE)
                ->whereKeyNot($session->id)
                ->where('xp_awarded', '>', 0)
                ->exists();
        $owner = $user ?? ($session->relationLoaded('user') && $session->user !== null
            ? $session->user
            : User::query()->findOrFail($session->user_id));

        $bestStreak = 0;
        $run = 0;
        $hintsUsed = 0;

        foreach ($items as $item) {
            $run = $item->is_correct ? $run + 1 : 0;
            $bestStreak = max($bestStreak, $run);

            $response = is_array($item->response) ? $item->response : [];
            $hintsUsed += max(0, (int) ($response['hints_used'] ?? 0));
        }

        $durationSeconds = $session->started_at !== null && $session->completed_at !== null
            ? max(0, (int) $session->started_at->diffInSeconds($session->completed_at))
            : 0;

        return [
            'correct' => $session->cards_correct,
            'total' => $items->count(),
            'accuracy' => $items->isNotEmpty()
                ? (int) round(($session->cards_correct / $items->count()) * 100)
                : 0,
            'xp_earned' => $xpEarned,
            'xp_already_claimed' => $alreadyClaimed,
            'xp_cap_reached' => $alreadyClaimed,
            'xp_summary' => app(StudyXpService::class)->summaryForSession($owner, $session),
            'best_streak' => $bestStreak,
            'duration_seconds' => $durationSeconds,
            'hints_used' => $hintsUsed,
            'items' => $items->map(function (StudySessionItem $item): array {
                $card = $item->card;
                $submitted = is_array($item->response) ? ($item->response['value'] ?? null) : null;

                return [
                    'id' => $item->id,
                    'study_card_id' => $card->id,
                    'type' => $card->type->value,
                    'type_label' => $card->type->label(),
                    'front' => $card->promptText(),
                    'is_correct' => (bool) $item->is_correct,
                    'your_answer' => $this->displayAnswerItem($item, $submitted),
                    'correct_answer' => $this->correctAnswerItem($item),
                    'explanation' => $card->explanation,
                ];
            })->values()->all(),
        ];
    }

    /**
     * Check feedback for one question: is the pick right, which option is
     * right, and the card explanation. Sent only after the student checks
     * their pick, so the answer is never in the quiz payload.
     *
     * @return array{picked: int, correct: bool, correct_index: int, explanation: string|null}|null
     */
    public function checkAnswer(StudySession $session, int $itemId, int $picked): ?array
    {
        $this->rebuildStaleOptions($session);

        $item = $this->items($session)->firstWhere('id', $itemId);

        if ($item === null) {
            return null;
        }

        $card = $item->card;
        $generated = $this->generatedOptions($item);
        $options = $generated ?? $this->displayOptions($item) ?? $this->optionTexts($card);

        if ($options === null || $options === [] || $picked < 0 || $picked >= count($options)) {
            return null;
        }

        $correctIndex = $this->correctOptionIndex($item);

        if ($correctIndex === null) {
            return null;
        }

        return [
            'picked' => $picked,
            'correct' => $picked === $correctIndex,
            'correct_index' => $correctIndex,
            'explanation' => $card->explanation !== null && trim($card->explanation) !== ''
                ? (string) $card->explanation
                : null,
        ];
    }

    /**
     * Index of the correct option for a choice question, or null for
     * non-choice questions.
     */
    private function correctOptionIndex(StudySessionItem $item): ?int
    {
        $card = $item->card;
        $generated = $this->generatedOptions($item);

        if ($generated !== null) {
            foreach ($generated as $index => $option) {
                if (($option['is_correct'] ?? false) === true) {
                    return $index;
                }
            }

            return null;
        }

        if (! in_array($card->type, [StudyCardType::MultipleChoice, StudyCardType::TrueFalse], true)) {
            return null;
        }

        $display = $this->displayOptions($item);

        if ($display !== null) {
            foreach ($display as $index => $option) {
                if (($option['is_correct'] ?? false) === true) {
                    return $index;
                }
            }

            return null;
        }

        foreach ($card->options ?? [] as $index => $option) {
            if (($option['is_correct'] ?? false) === true) {
                return $index;
            }
        }

        if ($card->type === StudyCardType::TrueFalse) {
            $accepted = collect(explode('|', (string) $card->answer_text))
                ->map(fn (string $answer): string => mb_strtolower(trim($answer)))
                ->filter()
                ->values()
                ->all();

            if ($accepted === []) {
                return 0;
            }

            return $accepted[0] === 'false' ? 1 : 0;
        }

        return null;
    }

    public function sessionHintsUsed(StudySession $session): int
    {
        return (int) $this->items($session)->sum(function ($item): int {
            $response = is_array($item->response) ? $item->response : [];

            return max(0, (int) ($response['hints_used'] ?? 0));
        });
    }

    public function hintsRemaining(StudySession $session): int
    {
        return max(0, self::MAX_HINTS_PER_SESSION - $this->sessionHintsUsed($session));
    }

    /**
     * One wrong option index to strike for a hint, at random. Null when the
     * question is not a choice question, no hints remain, or no wrong option remains.
     *
     * @param  array<int, int>  $excludedIndexes
     */
    public function hintOption(StudySession $session, int $itemId, array $excludedIndexes): ?int
    {
        if ($this->hintsRemaining($session) <= 0) {
            return null;
        }

        $this->rebuildStaleOptions($session);

        $item = $this->items($session)->firstWhere('id', $itemId);

        if ($item === null) {
            return null;
        }

        $generated = $this->generatedOptions($item);
        $options = $generated ?? $this->displayOptions($item) ?? $this->optionTexts($item->card);
        $correctIndex = $this->correctOptionIndex($item);

        if ($options === null || $options === [] || $correctIndex === null) {
            return null;
        }

        $candidates = [];

        foreach ($options as $index => $option) {
            if ($index !== $correctIndex && ! in_array($index, $excludedIndexes, true)) {
                $candidates[] = $index;
            }
        }

        if ($candidates === []) {
            return null;
        }

        $strike = $candidates[array_rand($candidates)];

        // Count the hint on the item itself. The client's counter dies with
        // the page, so the results header needs the count from the server.
        $existingResponse = is_array($item->response) ? $item->response : [];
        $hintsUsed = max(0, (int) ($existingResponse['hints_used'] ?? 0)) + 1;
        $struckIndexes = $existingResponse['hint_struck'] ?? [];

        if (! in_array($strike, $struckIndexes, true)) {
            $struckIndexes[] = $strike;
        }

        $item->forceFill([
            'response' => array_merge($existingResponse, [
                'hints_used' => $hintsUsed,
                'hint_struck' => $struckIndexes,
            ]),
        ])->save();

        return $strike;
    }

    /** True when every question in the attempt is a choice question. */
    public function isChoiceOnly(StudySession $session): bool
    {
        $this->rebuildStaleOptions($session);

        foreach ($this->items($session) as $item) {
            $options = $this->generatedOptions($item) ?? $this->displayOptions($item) ?? $this->optionTexts($item->card);

            if ($options === null || $options === []) {
                return false;
            }
        }

        return true;
    }

    /**
     * Rebuild saved choices for an active session that was started before
     * the Q1 and authored shuffle fixes. Completed sessions keep their
     * saved choices, so past results and grades never change.
     *
     * A saved set is rebuilt only when its stored version is not the
     * current rules version. Rebuilding stamps the current version, so
     * the next viewing or checking call sees the same order and skips the
     * shuffle. New sessions are stamped at creation and never rebuild.
     */
    private function rebuildStaleOptions(StudySession $session): void
    {
        if ($session->status !== StudySession::STATUS_ACTIVE) {
            return;
        }

        $items = $this->items($session);

        // Items already answered by the student keep their shown choices.
        // Changing them would break the pick and the hint strikes that
        // refer to those positions. Only unanswered items rebuild.
        $staleItems = $items->filter(function (StudySessionItem $item): bool {
            if ($item->answered_at !== null) {
                return false;
            }

            $response = is_array($item->response) ? $item->response : [];

            if ($response !== [] && isset($response['hints_used'])) {
                return false;
            }

            return $this->itemOptionsNeedRebuild($item);
        });

        if ($staleItems->isEmpty()) {
            return;
        }

        $allDeckCards = $session->deck?->cards()
            ->orderBy('position')
            ->orderBy('id')
            ->get();

        foreach ($staleItems as $item) {
            $card = $item->card;

            if ($card === null) {
                continue;
            }

            $response = is_array($item->response) ? $item->response : [];

            // Stamp the version even when no options can be built (a Basic
            // card with no usable distractors, or an authored card with too
            // few choices). Without the stamp, the item looks stale again
            // and every load retries a rebuild that cannot succeed.
            $response[self::OPTIONS_VERSION_KEY] = self::OPTIONS_VERSION;

            if ($card->type === StudyCardType::Basic && $allDeckCards !== null) {
                $generated = $this->buildGeneratedOptions($card, $allDeckCards);

                if ($generated !== []) {
                    $response['generated_options'] = $generated;
                    unset($response['display_options']);
                }
            } elseif ($card->type === StudyCardType::MultipleChoice) {
                $display = $this->shuffledAuthoredOptions($card);

                if ($display !== []) {
                    $response['display_options'] = $display;
                    unset($response['generated_options']);
                }
            }

            $item->forceFill(['response' => $response])->save();
        }
    }

    /**
     * True when saved choices predate the current rules version. Only the
     * version decides. A valid authored question can still look like a
     * near duplicate (the intentional contrasts), so re-checking content
     * on every load would reshuffle it again and again. The stamped
     * version makes a rebuild happen once and then stay stable.
     */
    private function itemOptionsNeedRebuild(StudySessionItem $item): bool
    {
        $card = $item->card;

        if ($card === null || ! in_array($card->type, [StudyCardType::Basic, StudyCardType::MultipleChoice], true)) {
            return false;
        }

        $response = is_array($item->response) ? $item->response : [];

        return (int) ($response[self::OPTIONS_VERSION_KEY] ?? 0) !== self::OPTIONS_VERSION;
    }

    /**
     * @return Collection<int, StudySessionItem>
     */
    private function items(StudySession $session): Collection
    {
        return $session->items()->with('card')->orderBy('position')->get();
    }

    /**
     * @return array<int, string>
     */
    public function gradableTypes(): array
    {
        return StudyCardType::autoGradedValues();
    }

    /**
     * @return array<int, array{text: string}>|null
     */
    private function optionTexts(StudyCard $card): ?array
    {
        if (! in_array($card->type, [StudyCardType::MultipleChoice, StudyCardType::TrueFalse], true)) {
            return null;
        }

        $options = collect($card->options ?? [])
            ->map(fn (array $option): array => ['text' => (string) ($option['text'] ?? '')])
            ->values()
            ->all();

        if ($options === [] && $card->type === StudyCardType::TrueFalse) {
            return [['text' => 'True'], ['text' => 'False']];
        }

        return $options;
    }

    private function isCorrect(StudyCard $card, mixed $value): bool
    {
        return match ($card->type) {
            StudyCardType::MultipleChoice => $this->optionIsCorrect($card, $value),
            StudyCardType::TrueFalse => $this->trueFalseIsCorrect($card, $value),
            StudyCardType::Identification => $this->identificationIsCorrect($card, $value),
            default => false,
        };
    }

    private function optionIsCorrect(StudyCard $card, mixed $value): bool
    {
        if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
            return false;
        }

        $options = $card->options ?? [];
        $index = (int) $value;

        return (bool) ($options[$index]['is_correct'] ?? false);
    }

    /**
     * The authored multiple-choice options for one attempt, in a shuffled
     * order fixed at session start. Null for every other card type and for
     * items created before this order was stored (they keep the card order).
     *
     * @return array<int, array{text: string, is_correct: bool}>|null
     */
    private function displayOptions(StudySessionItem $item): ?array
    {
        if ($item->card?->type !== StudyCardType::MultipleChoice) {
            return null;
        }

        $options = is_array($item->response) ? ($item->response['display_options'] ?? null) : null;

        if (! is_array($options) || $options === []) {
            return null;
        }

        return array_values($options);
    }

    /**
     * A shuffled copy of a card's authored options. The stored card is
     * never changed; the copy is saved on the session item instead.
     *
     * @return array<int, array{text: string, is_correct: bool}>
     */
    private function shuffledAuthoredOptions(StudyCard $card): array
    {
        $options = collect($card->options ?? [])
            ->map(static fn (array $option): array => [
                'text' => (string) ($option['text'] ?? ''),
                'is_correct' => (bool) ($option['is_correct'] ?? false),
            ])
            ->filter(static fn (array $option): bool => $option['text'] !== '')
            ->values()
            ->all();

        if (count($options) < 2) {
            return [];
        }

        shuffle($options);

        return array_values($options);
    }

    /**
     * True / false cards may store the key as options or, when authored with
     * only an accepted answer, as answer_text.
     */
    private function trueFalseIsCorrect(StudyCard $card, mixed $value): bool
    {
        if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
            return false;
        }

        if (($card->options ?? []) !== []) {
            return (bool) ($card->options[(int) $value]['is_correct'] ?? false);
        }

        $accepted = collect(explode('|', (string) $card->answer_text))
            ->map(fn (string $answer): string => mb_strtolower(trim($answer)))
            ->filter()
            ->values()
            ->all();

        $label = (int) $value === 0 ? 'true' : 'false';

        return $accepted === [] ? $label === 'true' : in_array($label, $accepted, true);
    }

    private function identificationIsCorrect(StudyCard $card, mixed $value): bool
    {
        if (! is_string($value) || trim($value) === '') {
            return false;
        }

        $accepted = collect(explode('|', (string) $card->answer_text))
            ->map(fn (string $answer): string => trim($answer))
            ->filter()
            ->values()
            ->all();

        return $accepted !== [] && AnswerNormalizer::matchesAny($value, $accepted);
    }

    private function correctAnswer(StudyCard $card): string
    {
        return match ($card->type) {
            StudyCardType::MultipleChoice, StudyCardType::TrueFalse => $this->correctOptionText($card),
            StudyCardType::Identification => str_replace('|', ' or ', (string) $card->answer_text),
            default => (string) $card->back,
        };
    }

    private function correctOptionText(StudyCard $card): string
    {
        foreach ($card->options ?? [] as $option) {
            if (($option['is_correct'] ?? false) === true) {
                return (string) ($option['text'] ?? 'Correct option');
            }
        }

        if ($card->type === StudyCardType::TrueFalse) {
            $accepted = trim(explode('|', (string) $card->answer_text)[0] ?? '');

            return $accepted !== '' ? ucfirst(mb_strtolower($accepted)) : 'True';
        }

        return (string) ($card->back ?? 'No answer key set');
    }

    /**
     * @return Collection<int, StudyCard>
     */
    private function eligibleCards(StudyDeck $deck, ?User $user = null): Collection
    {
        if ($user === null && $deck->relationLoaded('cards')) {
            /** @var Collection<int, StudyCard> $cards */
            $cards = $deck->cards
                ->sortBy([
                    ['position', 'asc'],
                    ['id', 'asc'],
                ])
                ->values();
        } else {
            $query = StudyCard::query()->where('study_deck_id', $deck->id);

            if ($user !== null) {
                $query
                    ->withSum(
                        ['states as lapses_sum' => fn ($q) => $q->where('user_id', $user->id)],
                        'lapses',
                    )
                    ->orderByDesc('lapses_sum');
            }

            $cards = $query
                ->orderBy('position')
                ->orderBy('id')
                ->get();
        }

        $distinctPoolAnswers = $cards
            ->map(fn (StudyCard $card): string => mb_strtolower($this->distractorPoolAnswer($card)))
            ->filter(static fn (string $answer): bool => $answer !== '')
            ->unique()
            ->values();

        return $cards
            ->filter(fn (StudyCard $card): bool => $this->isCardAnswerable($card, $distinctPoolAnswers))
            ->values();
    }

    /**
     * @param  Collection<int, string>  $distinctPoolAnswers
     */
    private function isCardAnswerable(StudyCard $card, Collection $distinctPoolAnswers): bool
    {
        if (in_array($card->type, [StudyCardType::MultipleChoice, StudyCardType::TrueFalse, StudyCardType::Identification], true)) {
            return true;
        }

        if ($card->type === StudyCardType::Cloze) {
            return ClozeText::answers((string) $card->front) !== []
                || trim((string) $card->answer_text) !== '';
        }

        if ($card->type === StudyCardType::Basic) {
            $correct = mb_strtolower(trim((string) $card->back));

            if ($correct === '') {
                return false;
            }

            return $distinctPoolAnswers->contains(static fn (string $candidate): bool => $candidate !== $correct);
        }

        return false;
    }

    private function distractorPoolAnswer(StudyCard $card): string
    {
        return match ($card->type) {
            StudyCardType::Basic => trim((string) $card->back),
            StudyCardType::MultipleChoice, StudyCardType::TrueFalse => trim($this->correctOptionText($card)),
            StudyCardType::Identification => trim(explode('|', (string) $card->answer_text)[0] ?? ''),
            StudyCardType::Cloze => trim(ClozeText::answers((string) $card->front)[0] ?? ''),
        };
    }

    /**
     * @param  Collection<int, StudyCard>  $allDeckCards
     * @return array<int, array{text: string, is_correct: bool}>
     */
    private function buildGeneratedOptions(StudyCard $card, Collection $allDeckCards): array
    {
        $correct = trim((string) $card->back);

        if ($correct === '') {
            return [];
        }

        $correctNormalized = AnswerNormalizer::normalize($correct);
        $seen = [$correctNormalized => true];
        $chosenTexts = [$correct];
        $distractors = [];

        foreach ($allDeckCards as $other) {
            if ((int) $other->id === (int) $card->id) {
                continue;
            }

            $candidate = $this->distractorPoolAnswer($other);
            $normalized = AnswerNormalizer::normalize($candidate);

            if ($candidate === '' || $normalized === '' || isset($seen[$normalized])) {
                continue;
            }

            // A distractor that only restates the correct answer ("git fetch."
            // next to "git fetch") reads as a second correct choice. Reject
            // anything that is a near copy of an already chosen option.
            $nearDuplicate = false;

            foreach ($chosenTexts as $chosenText) {
                if ($this->optionsLookAlike($chosenText, $candidate)) {
                    $nearDuplicate = true;
                    break;
                }
            }

            if ($nearDuplicate) {
                continue;
            }

            $seen[$normalized] = true;
            $chosenTexts[] = $candidate;
            $distractors[] = $candidate;
        }

        if ($distractors === []) {
            return [];
        }

        shuffle($distractors);
        $chosenDistractors = $this->pickLengthMatchedDistractors($correct, $distractors);

        $options = array_merge(
            [['text' => $correct, 'is_correct' => true]],
            array_map(
                static fn (string $text): array => ['text' => $text, 'is_correct' => false],
                $chosenDistractors,
            ),
        );

        shuffle($options);

        return array_values($options);
    }

    /**
     * Pick up to three distractors. Length is only a clue, but a student who
     * sees one long choice and three short ones can guess without knowing
     * the answer. Prefer distractors near the correct length so no choice
     * stands out by size alone; if the pool has no close lengths, the
     * longest available distractors still come first.
     *
     * @param  list<string>  $distractors
     * @return list<string>
     */
    private function pickLengthMatchedDistractors(string $correct, array $distractors): array
    {
        $correctLength = mb_strlen($correct);
        $sorted = $distractors;

        usort($sorted, static fn (string $a, string $b): int => abs(mb_strlen($a) - $correctLength) <=> abs(mb_strlen($b) - $correctLength));

        $picked = [];

        foreach (array_slice($sorted, 0, 3) as $candidate) {
            if ($this->optionsLookAlike($candidate, $correct)) {
                continue;
            }

            $looksLikePicked = false;

            foreach ($picked as $pickedText) {
                if ($this->optionsLookAlike($pickedText, $candidate)) {
                    $looksLikePicked = true;
                    break;
                }
            }

            if (! $looksLikePicked) {
                $picked[] = $candidate;
            }
        }

        if (count($picked) < min(3, count($distractors))) {
            foreach ($sorted as $candidate) {
                if (count($picked) >= 3) {
                    break;
                }

                if (! in_array($candidate, $picked, true) && ! $this->optionsLookAlike($candidate, $correct)) {
                    $picked[] = $candidate;
                }
            }
        }

        return array_slice($picked, 0, 3);
    }

    /**
     * Two options are near duplicates when their normalized texts share most
     * words, or when one is a short prefix of the other (the long/short twin
     * of the same answer). Such a distractor can read as correct.
     */
    private function optionsLookAlike(string $left, string $right): bool
    {
        $leftNormalized = AnswerNormalizer::normalize($left);
        $rightNormalized = AnswerNormalizer::normalize($right);

        if ($leftNormalized === '' || $rightNormalized === '') {
            return false;
        }

        if ($leftNormalized === $rightNormalized) {
            return true;
        }

        [$shorter, $longer] = mb_strlen($leftNormalized) <= mb_strlen($rightNormalized)
            ? [$leftNormalized, $rightNormalized]
            : [$rightNormalized, $leftNormalized];

        if (mb_strlen($shorter) >= 8 && str_starts_with($longer, $shorter)) {
            return true;
        }

        $leftWords = $this->optionWordSet($leftNormalized);
        $rightWords = $this->optionWordSet($rightNormalized);

        if ($leftWords === [] || $rightWords === []) {
            return false;
        }

        $shared = count(array_intersect($leftWords, $rightWords));
        $union = count(array_unique([...$leftWords, ...$rightWords]));

        return $union > 0 && $shared / $union >= 0.6;
    }

    /**
     * @return list<string>
     */
    private function optionWordSet(string $normalized): array
    {
        $words = preg_split('/\s+/u', $normalized) ?: [];

        return array_values(array_filter($words, static fn (string $word): bool => mb_strlen($word) > 2));
    }

    /**
     * @return array<int, array{text: string, is_correct: bool}>|null
     */
    private function generatedOptions(StudySessionItem $item): ?array
    {
        if ($item->card?->type !== StudyCardType::Basic) {
            return null;
        }

        $options = is_array($item->response) ? ($item->response['generated_options'] ?? null) : null;

        if (! is_array($options) || $options === []) {
            return null;
        }

        return array_values($options);
    }

    private function isCorrectItem(StudySessionItem $item, mixed $value): bool
    {
        $card = $item->card;

        if ($card->type === StudyCardType::Basic) {
            $generated = $this->generatedOptions($item) ?? [];

            if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
                return false;
            }

            return (bool) ($generated[(int) $value]['is_correct'] ?? false);
        }

        if ($card->type === StudyCardType::Cloze) {
            return $this->clozeIsCorrect($card, $value);
        }

        if ($card->type === StudyCardType::MultipleChoice) {
            $display = $this->displayOptions($item);

            if ($display !== null) {
                if (! is_int($value) && ! (is_string($value) && ctype_digit($value))) {
                    return false;
                }

                return (bool) ($display[(int) $value]['is_correct'] ?? false);
            }
        }

        return $this->isCorrect($card, $value);
    }

    private function clozeIsCorrect(StudyCard $card, mixed $value): bool
    {
        if (! is_string($value) || trim($value) === '') {
            return false;
        }

        $accepted = ClozeText::answers((string) $card->front);

        if (filled($card->answer_text)) {
            foreach (explode('|', (string) $card->answer_text) as $extra) {
                $trimmed = trim($extra);

                if ($trimmed !== '') {
                    $accepted[] = $trimmed;
                }
            }
        }

        return $accepted !== [] && AnswerNormalizer::matchesAny($value, $accepted);
    }

    private function correctAnswerItem(StudySessionItem $item): string
    {
        $card = $item->card;
        $generated = $this->generatedOptions($item);

        if ($generated !== null) {
            foreach ($generated as $option) {
                if (($option['is_correct'] ?? false) === true) {
                    return (string) ($option['text'] ?? $card->back);
                }
            }

            return (string) $card->back;
        }

        if ($card->type === StudyCardType::Cloze) {
            $answers = ClozeText::answers((string) $card->front);

            return $answers !== [] ? implode(' / ', $answers) : (string) $card->answer_text;
        }

        return $this->correctAnswer($card);
    }

    private function displayAnswerItem(StudySessionItem $item, mixed $value): string
    {
        $generated = $this->generatedOptions($item);
        $display = $this->displayOptions($item);
        $options = $generated !== null ? $generated : $display;

        if ($options !== null) {
            $hasIndex = is_int($value) || (is_string($value) && ctype_digit($value));

            if ($hasIndex && isset($options[(int) $value])) {
                return (string) ($options[(int) $value]['text'] ?? '');
            }

            return 'No answer';
        }

        return $this->displayAnswer($item->card, $value);
    }

    private function displayAnswer(StudyCard $card, mixed $value): string
    {
        if (in_array($card->type, [StudyCardType::MultipleChoice, StudyCardType::TrueFalse], true)) {
            $options = $card->options ?? [];
            $hasIndex = is_int($value) || (is_string($value) && ctype_digit($value));

            if ($options === [] && $card->type === StudyCardType::TrueFalse && $hasIndex) {
                return (int) $value === 0 ? 'True' : 'False';
            }

            if ($hasIndex && isset($options[(int) $value])) {
                return (string) ($options[(int) $value]['text'] ?? '');
            }

            return 'No answer';
        }

        return is_string($value) && trim($value) !== '' ? $value : 'No answer';
    }
}
