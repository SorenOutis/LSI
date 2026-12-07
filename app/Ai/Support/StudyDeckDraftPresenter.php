<?php

declare(strict_types=1);

namespace App\Ai\Support;

use App\Enums\QuestionType;
use App\Enums\StudyCardType;
use App\Enums\StudyDeckStatus;
use App\Filament\Resources\StudyDecks\StudyDeckResource;
use App\Models\Exam;
use App\Models\PendingAiAction;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Services\SvgDiagramService;
use App\Study\ClozeText;
use App\Support\QuestionGrader;
use App\Support\Utf8;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Throwable;

class StudyDeckDraftPresenter
{
    /** @var list<string> */
    public const SUPPORTED_TYPES = [
        'basic',
        'cloze',
        'multiple_choice',
        'true_false',
        'identification',
    ];

    /** @var list<string> */
    public const PRACTICE_TYPES = [
        'multiple_choice',
        'true_false',
        'identification',
    ];

    /**
     * Normalize raw or AI-supplied study cards into the canonical structure
     * expected by both StudyCard records and the right-sidebar Study Deck Preview.
     *
     * @param  array<int, mixed>  $rawCards
     * @return list<array<string, mixed>>
     */
    public static function normalizeCards(array $rawCards, int $limit = 100): array
    {
        $normalized = [];
        $labels = range('A', 'Z');

        foreach ($rawCards as $raw) {
            if (count($normalized) >= $limit) {
                break;
            }

            if (! is_array($raw)) {
                continue;
            }

            $front = Str::limit(
                trim(Utf8::clean((string) ($raw['front'] ?? $raw['question'] ?? $raw['prompt'] ?? $raw['text'] ?? ''))),
                2000,
                '',
            );

            if ($front === '') {
                continue;
            }

            $cardId = isset($raw['id']) && (int) $raw['id'] > 0 ? (int) $raw['id'] : null;
            $type = self::normalizeType($raw['type'] ?? 'basic');
            $back = Str::limit(trim(Utf8::clean((string) ($raw['back'] ?? ''))), 2000, '');
            $explanation = Str::limit(trim(Utf8::clean((string) ($raw['explanation'] ?? ''))), 2000, '');
            $tags = self::normalizeTags($raw['tags'] ?? []);
            $media = self::normalizeCardMedia($raw);

            if ($type === 'cloze') {
                $front = self::upgradeShorthandCloze($front);

                if (! ClozeText::hasBlanks($front)) {
                    $fallbackAnswer = trim(Utf8::clean((string) ($raw['answer_text'] ?? $raw['correct_answer'] ?? $back)));
                    if ($fallbackAnswer !== '' && mb_stripos($front, $fallbackAnswer) !== false) {
                        $escaped = preg_quote($fallbackAnswer, '/');
                        $front = (string) preg_replace('/'.$escaped.'/iu', '{{c1::$0}}', $front, 1);
                    } elseif ($back !== '') {
                        $type = 'basic';
                    } else {
                        continue;
                    }
                }
            }

            if ($type === 'multiple_choice') {
                $options = self::normalizeChoiceOptions(
                    $raw['options'] ?? [],
                    $raw['answer_text'] ?? $raw['correct_answer'] ?? null,
                    $labels,
                );

                if (count($options) < 2) {
                    continue;
                }

                $correctOption = collect($options)->firstWhere('is_correct', true);
                if (! is_array($correctOption)) {
                    $options[0]['is_correct'] = true;
                    $correctOption = $options[0];
                }

                $entry = [
                    'type' => 'multiple_choice',
                    'front' => $front,
                    'back' => $back !== '' ? $back : (string) $correctOption['text'],
                    'options' => $options,
                    'answer_text' => (string) $correctOption['label'],
                    'explanation' => $explanation !== '' ? $explanation : null,
                    'tags' => $tags,
                ] + $media;

                if ($cardId !== null) {
                    $entry['id'] = $cardId;
                }

                $normalized[] = $entry;

                continue;
            }

            if ($type === 'true_false') {
                $options = self::normalizeTrueFalseOptions(
                    $raw['options'] ?? [],
                    $raw['answer_text'] ?? $raw['correct_answer'] ?? $back,
                );

                $correctOption = collect($options)->firstWhere('is_correct', true) ?? $options[0];

                $entry = [
                    'type' => 'true_false',
                    'front' => $front,
                    'back' => $back !== '' ? $back : (string) $correctOption['text'],
                    'options' => $options,
                    'answer_text' => (string) $correctOption['text'],
                    'explanation' => $explanation !== '' ? $explanation : null,
                    'tags' => $tags,
                ] + $media;

                if ($cardId !== null) {
                    $entry['id'] = $cardId;
                }

                $normalized[] = $entry;

                continue;
            }

            if ($type === 'identification') {
                $answerText = Str::limit(
                    trim(Utf8::clean((string) ($raw['answer_text'] ?? $raw['correct_answer'] ?? $back))),
                    500,
                    '',
                );

                if ($answerText === '') {
                    continue;
                }

                $primary = trim(explode('|', $answerText)[0] ?? $answerText);

                $entry = [
                    'type' => 'identification',
                    'front' => $front,
                    'back' => $back !== '' ? $back : $primary,
                    'options' => null,
                    'answer_text' => $answerText,
                    'explanation' => $explanation !== '' ? $explanation : null,
                    'tags' => $tags,
                ] + $media;

                if ($cardId !== null) {
                    $entry['id'] = $cardId;
                }

                $normalized[] = $entry;

                continue;
            }

            if ($type === 'cloze') {
                $entry = [
                    'type' => 'cloze',
                    'front' => $front,
                    'back' => $back !== '' ? $back : null,
                    'options' => null,
                    'answer_text' => null,
                    'explanation' => $explanation !== '' ? $explanation : null,
                    'tags' => $tags,
                ] + $media;

                if ($cardId !== null) {
                    $entry['id'] = $cardId;
                }

                $normalized[] = $entry;

                continue;
            }

            $basicBack = $back !== ''
                ? $back
                : Str::limit(trim(Utf8::clean((string) ($raw['answer_text'] ?? $raw['correct_answer'] ?? ''))), 2000, '');

            if ($basicBack === '') {
                continue;
            }

            $entry = [
                'type' => 'basic',
                'front' => $front,
                'back' => $basicBack,
                'options' => null,
                'answer_text' => null,
                'explanation' => $explanation !== '' ? $explanation : null,
                'tags' => $tags,
            ] + $media;

            if ($cardId !== null) {
                $entry['id'] = $cardId;
            }

            $normalized[] = $entry;
        }

        return $normalized;
    }

    /**
     * Extract normalized draft study cards from a closed Exam without persisting
     * a StudyDeck yet, so Echo can stage them into the Study Deck Preview canvas.
     *
     * @return list<array<string, mixed>>
     */
    public static function cardsFromExam(Exam $exam, ?int $examSetId = null): array
    {
        $parts = $exam->parts()
            ->when($examSetId !== null, fn ($query) => $query->where('exam_set_id', $examSetId))
            ->orderBy('exam_set_id')
            ->orderBy('sort_order')
            ->get();

        $rawCards = [];

        foreach ($parts as $part) {
            foreach (($part->questions ?? []) as $question) {
                if (! is_array($question)) {
                    continue;
                }

                $converted = self::convertExamQuestion($question, (string) $part->type);
                if ($converted !== null) {
                    $rawCards[] = $converted;
                }
            }
        }

        return self::normalizeCards($rawCards, 100);
    }

    /**
     * Hydrate canonical draft payload fields from an existing workspace StudyDeck.
     *
     * @param  array<string, mixed>  $fallbackPayload
     * @return array<string, mixed>
     */
    public static function hydrateFromLiveDeck(StudyDeck $deck, array $fallbackPayload = []): array
    {
        $deck->loadMissing([
            'sections' => fn ($q) => $q->withoutGlobalScope('workspace')->select(['sections.id', 'sections.name']),
            'cards',
        ]);

        $cards = $deck->cards
            ->map(static fn (StudyCard $card): array => [
                'id' => $card->id,
                'type' => $card->type instanceof StudyCardType ? $card->type->value : (string) $card->type,
                'front' => (string) $card->front,
                'back' => $card->back,
                'options' => $card->options,
                'answer_text' => $card->answer_text,
                'explanation' => $card->explanation,
                'tags' => is_array($card->tags) ? $card->tags : [],
            ])
            ->values()
            ->all();

        $status = $deck->status instanceof StudyDeckStatus ? $deck->status->value : (string) $deck->status;

        return array_merge($fallbackPayload, [
            'deck_id' => $deck->id,
            'title' => (string) $deck->title,
            'subject' => $deck->subject,
            'description' => $deck->description,
            'status' => $status ?: 'draft',
            'section_ids' => $deck->sections->pluck('id')->map(static fn ($id): int => (int) $id)->values()->all(),
            'new_cards_per_day' => (int) ($deck->new_cards_per_day ?: 20),
            'reviews_per_day' => (int) ($deck->reviews_per_day ?: 100),
            'source_type' => $deck->source_type ?: 'manual',
            'source_exam_id' => $deck->source_exam_id,
            'source_lesson_id' => $deck->source_lesson_id,
            'source_material_id' => $deck->source_material_id,
            'cards' => self::normalizeCards($cards, 100),
        ]);
    }

    /**
     * Build canonical `changes` preview rows for a Study Deck pending action.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array{field: string, before: mixed, after: mixed}>
     */
    public static function buildChangesPreview(
        array $payload,
        string $sectionsLabel,
        ?string $workspaceName = null,
    ): array {
        $title = (string) ($payload['title'] ?? 'Untitled Study Deck');
        $subject = isset($payload['subject']) && trim((string) $payload['subject']) !== ''
            ? trim((string) $payload['subject'])
            : 'General';
        $description = isset($payload['description']) && trim((string) $payload['description']) !== ''
            ? trim((string) $payload['description'])
            : null;
        $status = in_array($payload['status'] ?? null, ['draft', 'published', 'archived'], true)
            ? (string) $payload['status']
            : 'draft';
        $newPerDay = min(200, max(1, (int) ($payload['new_cards_per_day'] ?? 20)));
        $reviewsPerDay = min(500, max(5, (int) ($payload['reviews_per_day'] ?? 100)));
        $cards = self::normalizeCards((array) ($payload['cards'] ?? []));
        $practiceCount = count(array_filter(
            $cards,
            static fn (array $c): bool => in_array($c['type'] ?? '', self::PRACTICE_TYPES, true),
        ));

        $changes = [
            ['field' => 'Record', 'before' => null, 'after' => "New {$status} study deck"],
            ['field' => 'Title', 'before' => null, 'after' => $title],
            ['field' => 'Subject', 'before' => null, 'after' => $subject],
        ];

        if ($description !== null) {
            $changes[] = ['field' => 'Description', 'before' => null, 'after' => $description];
        }

        $changes[] = ['field' => 'Sections', 'before' => null, 'after' => $sectionsLabel];
        $changes[] = ['field' => 'Status', 'before' => null, 'after' => $status];
        $changes[] = [
            'field' => 'Daily Limits',
            'before' => null,
            'after' => "{$newPerDay} new / {$reviewsPerDay} reviews per day",
        ];

        $sourceType = (string) ($payload['source_type'] ?? 'manual');
        if ($sourceType !== '' && $sourceType !== 'manual') {
            $sourceDetail = match ($sourceType) {
                'exam' => 'Closed Exam #'.((int) ($payload['source_exam_id'] ?? 0)),
                'lesson' => 'Lesson #'.((int) ($payload['source_lesson_id'] ?? 0)),
                'material' => 'Library Material #'.((int) ($payload['source_material_id'] ?? 0)),
                default => ucfirst($sourceType),
            };
            $changes[] = ['field' => 'Source', 'before' => null, 'after' => $sourceDetail];
        }

        $changes[] = [
            'field' => 'Cards',
            'before' => null,
            'after' => count($cards)." flashcard(s) ({$practiceCount} practice-eligible)",
        ];

        if ($workspaceName !== null && $workspaceName !== '') {
            $changes[] = ['field' => 'Workspace', 'before' => null, 'after' => $workspaceName];
        }

        return $changes;
    }

    /**
     * Present structured study deck draft metadata for the Echo AI right-sidebar preview.
     *
     * @return array<string, mixed>|null
     */
    public static function present(PendingAiAction $action): ?array
    {
        if (! in_array($action->action_type, ['create_study_deck', 'update_study_deck'], true)) {
            return null;
        }

        $payload = is_array($action->payload) ? $action->payload : [];
        $createdDeckId = null;
        $targetDeckId = null;
        $editorUrl = null;
        $studentUrl = null;
        $liveDeck = null;

        if ($action->action_type === 'update_study_deck') {
            $deckId = (int) ($payload['deck_id'] ?? 0);
            if ($deckId > 0) {
                $liveDeck = self::findWorkspaceDeck($deckId, (int) $action->workspace_id);
            }

            if (! $liveDeck) {
                return null;
            }

            $targetDeckId = $liveDeck->id;
            $editorUrl = self::buildEditorUrl($liveDeck->id);
            $studentUrl = "/study/decks/{$liveDeck->slug}";

            if ($action->status === PendingAiAction::STATUS_EXECUTED) {
                $createdDeckId = $liveDeck->id;
            }

            $payload = self::hydrateFromLiveDeck($liveDeck, $payload);

            if ($action->status === PendingAiAction::STATUS_PENDING && is_array($payload['changes'] ?? null)) {
                $payload = array_merge($payload, $payload['changes']);
            }
        } elseif ($action->status === PendingAiAction::STATUS_EXECUTED && is_string($action->result)) {
            if (preg_match('/\(ID\s+(\d+)\)/i', $action->result, $matches) === 1) {
                $createdDeckId = (int) $matches[1];
                $targetDeckId = $createdDeckId;
                $editorUrl = self::buildEditorUrl($createdDeckId);
                $liveDeck = self::findWorkspaceDeck($createdDeckId, (int) $action->workspace_id);
            }
        }

        if ($liveDeck !== null && $action->action_type === 'create_study_deck') {
            $payload = self::hydrateFromLiveDeck($liveDeck, $payload);
            $studentUrl = "/study/decks/{$liveDeck->slug}";
        }

        $cards = self::normalizeCards((array) ($payload['cards'] ?? []));
        $presentedCards = array_map(static function (array $card): array {
            $type = (string) ($card['type'] ?? 'basic');
            $front = (string) ($card['front'] ?? '');
            $back = isset($card['back']) ? (string) $card['back'] : '';
            $answerText = isset($card['answer_text']) ? (string) $card['answer_text'] : '';

            $promptPreview = $type === 'cloze' ? ClozeText::mask($front) : $front;

            if ($type === 'cloze') {
                $revealed = ClozeText::reveal($front);
                $revealPreview = $back !== '' ? $revealed."\n\n".$back : $revealed;
            } elseif ($back !== '') {
                $revealPreview = $back;
            } elseif ($type === 'identification') {
                $revealPreview = str_replace('|', ' or ', $answerText);
            } else {
                $correctOpt = collect((array) ($card['options'] ?? []))->firstWhere('is_correct', true);
                $revealPreview = is_array($correctOpt) ? (string) ($correctOpt['text'] ?? '') : '';
            }

            return array_merge($card, [
                'promptPreview' => $promptPreview,
                'revealPreview' => $revealPreview,
                'practiceEligible' => in_array($type, self::PRACTICE_TYPES, true),
            ]);
        }, $cards);

        $practiceCardCount = count(array_filter(
            $presentedCards,
            static fn (array $c): bool => (bool) ($c['practiceEligible'] ?? false),
        ));

        $sectionIds = collect((array) ($payload['section_ids'] ?? []))
            ->map(static fn ($id): int => (int) $id)
            ->filter(static fn (int $id): bool => $id > 0)
            ->unique()
            ->values()
            ->all();

        $sectionsLabel = self::resolveSectionsLabel($sectionIds, (int) $action->workspace_id);
        $deckStatus = in_array($payload['status'] ?? null, ['draft', 'published', 'archived'], true)
            ? (string) $payload['status']
            : 'draft';

        return [
            'actionId' => $action->public_id,
            'actionType' => $action->action_type,
            'status' => $action->status,
            'revision' => max(1, (int) ($action->preview['revision'] ?? 1)),
            'title' => (string) ($payload['title'] ?? 'Untitled Study Deck'),
            'subject' => (string) ($payload['subject'] ?? ''),
            'description' => (string) ($payload['description'] ?? ''),
            'deckStatus' => $deckStatus,
            'sectionIds' => $sectionIds,
            'sectionsLabel' => $sectionsLabel,
            'newCardsPerDay' => min(200, max(1, (int) ($payload['new_cards_per_day'] ?? 20))),
            'reviewsPerDay' => min(500, max(5, (int) ($payload['reviews_per_day'] ?? 100))),
            'sourceType' => (string) ($payload['source_type'] ?? 'manual'),
            'sourceExamId' => isset($payload['source_exam_id']) && (int) $payload['source_exam_id'] > 0 ? (int) $payload['source_exam_id'] : null,
            'sourceLessonId' => isset($payload['source_lesson_id']) && (int) $payload['source_lesson_id'] > 0 ? (int) $payload['source_lesson_id'] : null,
            'sourceMaterialId' => isset($payload['source_material_id']) && (int) $payload['source_material_id'] > 0 ? (int) $payload['source_material_id'] : null,
            'cardCount' => count($presentedCards),
            'practiceCardCount' => $practiceCardCount,
            'createdDeckId' => $createdDeckId,
            'targetDeckId' => $targetDeckId,
            'editorUrl' => $editorUrl,
            'studentUrl' => $studentUrl,
            'cards' => $presentedCards,
        ];
    }

    /**
     * Resolve human-readable label for a list of workspace section IDs.
     *
     * @param  list<int>  $sectionIds
     */
    public static function resolveSectionsLabel(array $sectionIds, int $workspaceId): string
    {
        if ($sectionIds === []) {
            return 'All sections';
        }

        $names = Section::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->whereIn('id', $sectionIds)
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(static fn (Section $s): string => "{$s->name} (#{$s->id})")
            ->all();

        return $names !== [] ? implode(', ', $names) : 'All sections';
    }

    private static function normalizeType(mixed $rawType): string
    {
        $clean = strtolower(trim((string) $rawType));

        return match ($clean) {
            'mcq', 'multiple_choice', 'multiple-choice', 'choice' => 'multiple_choice',
            'tf', 'true_false', 'true-false', 'true/false', 'boolean' => 'true_false',
            'id', 'identification', 'short_answer' => 'identification',
            'cloze', 'fill_in_blanks', 'fill-in-blanks' => 'cloze',
            default => 'basic',
        };
    }

    /**
     * Convert plain `{{answer}}` placeholders into Anki-style `{{c1::answer}}`
     * while leaving existing `{{c1::...}}` blanks untouched.
     */
    private static function upgradeShorthandCloze(string $front): string
    {
        $counter = 0;
        if (preg_match_all('/\{\{c(\d+)::/u', $front, $existingMatches)) {
            foreach ($existingMatches[1] as $num) {
                $counter = max($counter, (int) $num);
            }
        }

        return (string) preg_replace_callback(
            '/\{\{(?!c\d+::)([^{}]+?)\}\}/u',
            static function (array $matches) use (&$counter): string {
                $inner = trim($matches[1]);
                if ($inner === '') {
                    return $matches[0];
                }
                $counter++;

                return "{{c{$counter}::{$inner}}}";
            },
            $front,
        );
    }

    /**
     * @param  list<string>  $labels
     * @return list<array{label: string, text: string, is_correct: bool}>
     */
    private static function normalizeChoiceOptions(mixed $rawOptions, mixed $fallbackAnswer, array $labels): array
    {
        $items = is_array($rawOptions) ? array_values($rawOptions) : [];
        $options = [];

        foreach ($items as $idx => $item) {
            if (count($options) >= 6) {
                break;
            }

            if (is_string($item)) {
                $text = Str::limit(trim(Utf8::clean($item)), 500, '');
                $isCorrect = false;
            } elseif (is_array($item)) {
                $text = Str::limit(trim(Utf8::clean((string) ($item['text'] ?? $item['label'] ?? ''))), 500, '');
                $isCorrect = filter_var($item['is_correct'] ?? $item['correct'] ?? false, FILTER_VALIDATE_BOOLEAN);
            } else {
                continue;
            }

            if ($text === '') {
                continue;
            }

            $options[] = [
                'label' => $labels[count($options)] ?? (string) ($idx + 1),
                'text' => $text,
                'is_correct' => $isCorrect,
            ];
        }

        if ($options === []) {
            return [];
        }

        $hasCorrect = collect($options)->contains('is_correct', true);
        if (! $hasCorrect && $fallbackAnswer !== null) {
            $needle = strtolower(trim((string) $fallbackAnswer));
            foreach ($options as $i => $opt) {
                if (strtolower($opt['label']) === $needle || strtolower($opt['text']) === $needle) {
                    $options[$i]['is_correct'] = true;
                    $hasCorrect = true;
                    break;
                }
            }
        }

        $seenCorrect = false;
        foreach ($options as $i => $opt) {
            if ($opt['is_correct']) {
                if ($seenCorrect) {
                    $options[$i]['is_correct'] = false;
                } else {
                    $seenCorrect = true;
                }
            }
        }

        if (! $seenCorrect) {
            $options[0]['is_correct'] = true;
        }

        return $options;
    }

    /**
     * @return list<array{label: string, text: string, is_correct: bool}>
     */
    private static function normalizeTrueFalseOptions(mixed $rawOptions, mixed $fallbackAnswer): array
    {
        $trueIsCorrect = null;

        if (is_array($rawOptions)) {
            foreach ($rawOptions as $opt) {
                if (! is_array($opt)) {
                    continue;
                }
                $text = strtolower(trim((string) ($opt['text'] ?? '')));
                $correct = filter_var($opt['is_correct'] ?? $opt['correct'] ?? false, FILTER_VALIDATE_BOOLEAN);
                if ($correct && ($text === 'true' || $text === 't')) {
                    $trueIsCorrect = true;
                } elseif ($correct && ($text === 'false' || $text === 'f')) {
                    $trueIsCorrect = false;
                }
            }
        }

        if ($trueIsCorrect === null && $fallbackAnswer !== null) {
            $ans = strtolower(trim((string) $fallbackAnswer));
            if (in_array($ans, ['false', 'f', 'b', 'no', '0'], true)) {
                $trueIsCorrect = false;
            } elseif (in_array($ans, ['true', 't', 'a', 'yes', '1'], true)) {
                $trueIsCorrect = true;
            }
        }

        $trueIsCorrect ??= true;

        return [
            ['label' => 'A', 'text' => 'True', 'is_correct' => $trueIsCorrect],
            ['label' => 'B', 'text' => 'False', 'is_correct' => ! $trueIsCorrect],
        ];
    }

    /**
     * @return list<string>
     */
    private static function normalizeTags(mixed $rawTags): array
    {
        if (is_string($rawTags)) {
            $rawTags = explode(',', $rawTags);
        }

        if (! is_array($rawTags)) {
            return [];
        }

        return collect($rawTags)
            ->map(static fn ($t): string => Str::limit(trim(Utf8::clean((string) $t)), 40, ''))
            ->filter(static fn (string $t): bool => $t !== '')
            ->unique()
            ->take(10)
            ->values()
            ->all();
    }

    /**
     * @param  array<string, mixed>  $question
     * @return array<string, mixed>|null
     */
    private static function convertExamQuestion(array $question, string $partType): ?array
    {
        $rawType = strtolower(trim((string) ($question['type'] ?? $partType)));
        $front = trim((string) ($question['text'] ?? ''));

        if ($front === '') {
            return null;
        }

        if ($rawType === QuestionType::FillInBlanks->value) {
            $blanks = QuestionGrader::blanks($question);
            if ($blanks === []) {
                return null;
            }

            if (count($blanks) === 1) {
                $prompt = preg_match(QuestionGrader::BLANK_PATTERN, $front)
                    ? (string) preg_replace(QuestionGrader::BLANK_PATTERN, '_____', $front, 1)
                    : $front;
                $accepted = array_values(array_unique([$blanks[0]['answer'], ...$blanks[0]['accepted']]));

                return [
                    'type' => 'identification',
                    'front' => $prompt,
                    'back' => $blanks[0]['answer'],
                    'answer_text' => implode('|', $accepted),
                ];
            }

            $index = 0;
            $clozeFront = (string) preg_replace_callback(
                QuestionGrader::BLANK_PATTERN,
                static function (array $matches) use (&$index, $blanks): string {
                    if (! isset($blanks[$index])) {
                        return $matches[0];
                    }
                    $number = $index + 1;
                    $answer = $blanks[$index]['answer'];
                    $index++;

                    return "{{c{$number}::{$answer}}}";
                },
                $front,
            );

            while ($index < count($blanks)) {
                $number = $index + 1;
                $clozeFront .= " {{c{$number}::{$blanks[$index]['answer']}}}";
                $index++;
            }

            return [
                'type' => 'cloze',
                'front' => trim($clozeFront),
            ];
        }

        if ($rawType === 'multiple_choice' || $rawType === 'true_false') {
            return [
                'type' => $rawType,
                'front' => $front,
                'options' => Arr::wrap($question['options'] ?? []),
                'correct_answer' => $question['correct_answer'] ?? null,
            ];
        }

        if ($rawType === 'identification') {
            $primary = trim((string) ($question['correct_answer'] ?? ''));
            if ($primary === '') {
                return null;
            }
            $accepted = [$primary];
            foreach ((array) ($question['accepted_answers'] ?? []) as $alt) {
                $altText = is_array($alt) ? trim((string) ($alt['answer'] ?? '')) : trim((string) $alt);
                if ($altText !== '') {
                    $accepted[] = $altText;
                }
            }

            return [
                'type' => 'identification',
                'front' => $front,
                'back' => $primary,
                'answer_text' => implode('|', array_values(array_unique($accepted))),
            ];
        }

        return null;
    }

    private static function findWorkspaceDeck(int $deckId, int $workspaceId): ?StudyDeck
    {
        if ($deckId <= 0 || $workspaceId <= 0) {
            return null;
        }

        return StudyDeck::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->find($deckId);
    }

    /**
     * Extract optional card media (`diagram_svg`, `image_path` / `image_url`, `image_alt`).
     *
     * @param  array<string, mixed>  $raw
     * @return array<string, mixed>
     */
    private static function normalizeCardMedia(array $raw): array
    {
        $media = [];

        $rawSvg = trim((string) ($raw['diagram_svg'] ?? ''));
        if ($rawSvg !== '') {
            $cleanSvg = app(SvgDiagramService::class)->sanitize($rawSvg);
            if ($cleanSvg !== null) {
                $media['diagram_svg'] = $cleanSvg;
            }
        }

        $imagePath = trim((string) ($raw['image_path'] ?? $raw['image_url'] ?? ''));
        if ($imagePath !== '' && ! preg_match('/^\s*(javascript|vbscript|data):/i', $imagePath)) {
            $media['image_path'] = Str::limit($imagePath, 500, '');
        }

        $imageAlt = Str::limit(trim(Utf8::clean((string) ($raw['image_alt'] ?? ''))), 300, '');
        if ($imageAlt !== '') {
            $media['image_alt'] = $imageAlt;
        }

        return $media;
    }

    private static function buildEditorUrl(int $deckId): string
    {
        try {
            $url = StudyDeckResource::getUrl('edit', ['record' => $deckId], isAbsolute: false);

            return str_starts_with($url, '/') ? $url : '/'.ltrim($url, '/');
        } catch (Throwable) {
            return "/admin/study-decks/{$deckId}/edit";
        }
    }
}
