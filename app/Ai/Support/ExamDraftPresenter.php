<?php

declare(strict_types=1);

namespace App\Ai\Support;

use App\Enums\QuestionType;
use App\Filament\Resources\Exams\ExamResource;
use App\Models\Exam;
use App\Models\PendingAiAction;
use App\Models\Section;
use Carbon\Carbon;
use Illuminate\Support\Str;
use Throwable;

class ExamDraftPresenter
{
    /** @var list<string> */
    private const SUPPORTED_TYPES = [
        'multiple_choice',
        'true_false',
        'identification',
        'enumeration',
        'matching',
        'fill_in_blanks',
        'sequencing',
        'essay',
    ];

    /**
     * Normalize raw or AI-supplied exam questions into the canonical structure
     * expected by both ExamPart records and the right-sidebar canvas editor.
     *
     * @param  array<int, mixed>  $rawQuestions
     * @return list<array<string, mixed>>
     */
    public static function normalizeQuestions(array $rawQuestions): array
    {
        $normalized = [];

        foreach ($rawQuestions as $raw) {
            if (! is_array($raw)) {
                continue;
            }

            $text = Str::limit(trim((string) ($raw['text'] ?? $raw['question'] ?? '')), 2000, '');
            if ($text === '') {
                continue;
            }

            $type = self::normalizeType($raw['type'] ?? 'multiple_choice');
            $points = min(100, max(1, (int) ($raw['points'] ?? 1)));

            if ($type === 'multiple_choice') {
                $options = self::normalizeChoiceOptions($raw['options'] ?? [], $raw['correct_answer'] ?? null);
                $normalized[] = [
                    'text' => $text,
                    'type' => $type,
                    'points' => $points,
                    'options' => $options,
                    'correct_answer' => null,
                ];

                continue;
            }

            if ($type === 'true_false') {
                $options = self::normalizeTrueFalseOptions($raw['options'] ?? [], $raw['correct_answer'] ?? null);
                $normalized[] = [
                    'text' => $text,
                    'type' => $type,
                    'points' => $points,
                    'options' => $options,
                    'correct_answer' => null,
                ];

                continue;
            }

            if ($type === 'identification') {
                $answer = Str::limit(trim((string) ($raw['correct_answer'] ?? '')), 255, '');
                $acceptedAnswers = self::normalizeAcceptedAnswers($raw['accepted_answers'] ?? []);
                $normalized[] = [
                    'text' => $text,
                    'type' => $type,
                    'points' => $points,
                    'options' => [],
                    'correct_answer' => $answer,
                    'accepted_answers' => $acceptedAnswers,
                ];

                continue;
            }

            if ($type === 'enumeration') {
                $enumerationItems = self::normalizeEnumerationItems(
                    $raw['enumeration_items'] ?? [],
                    $raw['options'] ?? [],
                    $raw['correct_answer'] ?? null,
                );
                $totalEnumPoints = array_sum(array_column($enumerationItems, 'points'));
                $normalized[] = [
                    'text' => $text,
                    'type' => 'enumeration',
                    'points' => max(1, $totalEnumPoints > 0 ? $totalEnumPoints : $points),
                    'options' => [],
                    'correct_answer' => null,
                    'enumeration_items' => $enumerationItems,
                    'answer_count' => isset($raw['answer_count'])
                        ? min(count($enumerationItems), max(1, (int) $raw['answer_count']))
                        : null,
                ];

                continue;
            }

            if ($type === 'matching') {
                $matchingItems = self::normalizeMatchingItems($raw['matching_items'] ?? []);
                $totalMatchPoints = array_sum(array_column($matchingItems, 'points'));
                $normalized[] = [
                    'text' => $text,
                    'type' => 'matching',
                    'points' => max(1, $totalMatchPoints > 0 ? $totalMatchPoints : $points),
                    'options' => [],
                    'correct_answer' => null,
                    'matching_items' => $matchingItems,
                ];

                continue;
            }

            if ($type === 'fill_in_blanks') {
                $blanks = self::normalizeBlanks($raw['blanks'] ?? []);
                $totalBlankPoints = array_sum(array_column($blanks, 'points'));
                $normalized[] = [
                    'text' => $text,
                    'type' => 'fill_in_blanks',
                    'points' => max(1, $totalBlankPoints > 0 ? $totalBlankPoints : $points),
                    'options' => [],
                    'correct_answer' => null,
                    'blanks' => $blanks,
                ];

                continue;
            }

            if ($type === 'sequencing') {
                $sequenceItems = self::normalizeSequenceItems($raw['sequence_items'] ?? $raw['options'] ?? []);
                $totalSequencePoints = array_sum(array_column($sequenceItems, 'points'));
                $normalized[] = [
                    'text' => $text,
                    'type' => 'sequencing',
                    'points' => max(1, $totalSequencePoints > 0 ? $totalSequencePoints : $points),
                    'options' => [],
                    'correct_answer' => null,
                    'sequence_items' => $sequenceItems,
                ];

                continue;
            }

            // Essay
            $gradingMethod = in_array($raw['grading_method'] ?? null, ['ai', 'manual'], true)
                ? (string) $raw['grading_method']
                : 'ai';
            $rubric = trim((string) ($raw['correct_answer'] ?? $raw['rubric'] ?? ''));

            $normalized[] = [
                'text' => $text,
                'type' => 'essay',
                'points' => $points,
                'options' => [],
                'correct_answer' => $rubric !== '' ? Str::limit($rubric, 1000, '') : null,
                'grading_method' => $gradingMethod,
            ];
        }

        return $normalized;
    }

    /**
     * Build canonical `changes` preview rows matching CreateExamTool output.
     *
     * @param  array<string, mixed>  $payload
     * @return list<array{field: string, before: mixed, after: mixed}>
     */
    public static function buildChangesPreview(
        array $payload,
        string $sectionLabel,
        ?string $workspaceName = null,
    ): array {
        $title = (string) ($payload['title'] ?? 'Untitled Exam');
        $term = (string) ($payload['term'] ?? 'Midterm');
        $description = ($payload['description'] ?? null) !== null && trim((string) $payload['description']) !== ''
            ? trim((string) $payload['description'])
            : null;

        $examDate = self::parseDate($payload['exam_date'] ?? null) ?? now()->addDay()->setTime(9, 0);
        $endsAt = self::parseDate($payload['ends_at'] ?? null);
        $duration = min(max((int) ($payload['duration_minutes'] ?? 60), 5), 600);
        $blockedCount = count((array) ($payload['blocked_user_ids'] ?? []));
        $questions = self::normalizeQuestions((array) ($payload['questions'] ?? []));
        $status = in_array($payload['status'] ?? null, ['draft', 'published', 'closed'], true)
            ? (string) $payload['status']
            : 'draft';
        $gradingComponent = is_string($payload['grading_component'] ?? null) && $payload['grading_component'] !== ''
            ? $payload['grading_component']
            : null;
        $url = is_string($payload['url'] ?? null) && trim($payload['url']) !== ''
            ? trim($payload['url'])
            : null;
        $xpRewardsEnabled = array_key_exists('xp_rewards_enabled', $payload)
            ? (bool) $payload['xp_rewards_enabled']
            : true;
        $completionXp = min(100, max(0, (int) ($payload['completion_xp'] ?? 10)));
        $onTimeXp = min(100, max(0, (int) ($payload['on_time_xp'] ?? 5)));
        $setsCount = min(26, max(1, (int) ($payload['sets_count'] ?? 1)));

        $blockedLabel = $blockedCount > 0
            ? "{$blockedCount} student(s) blocked"
            : 'None (open to all students)';

        $gradingLabels = [
            'written_work' => 'Written Work / Class Standing',
            'performance_task' => 'Performance Task',
            'quarterly_assessment' => 'Quarterly Assessment / Major Exam',
            'exclude' => 'Excluded from Grading Sheet',
        ];

        $changes = [
            ['field' => 'Record', 'before' => null, 'after' => "New {$status} exam"],
            ['field' => 'Title', 'before' => null, 'after' => $title],
            ['field' => 'Term / Period', 'before' => null, 'after' => $term],
            ['field' => 'Description', 'before' => null, 'after' => $description],
            ['field' => 'Starts at', 'before' => null, 'after' => $examDate->format('M d, Y g:i A')],
            ['field' => 'Ends at', 'before' => null, 'after' => $endsAt?->format('M d, Y g:i A') ?? 'Open until manually closed'],
            ['field' => 'Duration', 'before' => null, 'after' => "{$duration} minutes"],
            ['field' => 'Section', 'before' => null, 'after' => $sectionLabel],
            ['field' => 'Blocked Students', 'before' => null, 'after' => $blockedLabel],
            ['field' => 'Status', 'before' => null, 'after' => $status],
        ];

        if ($gradingComponent !== null) {
            $changes[] = [
                'field' => 'Grading Sheet',
                'before' => null,
                'after' => $gradingLabels[$gradingComponent] ?? $gradingComponent,
            ];
        }

        if ($setsCount > 1) {
            $changes[] = [
                'field' => 'Exam Sets',
                'before' => null,
                'after' => "{$setsCount} randomized sets",
            ];
        }

        if (! $xpRewardsEnabled || $completionXp !== 10 || $onTimeXp !== 5) {
            $changes[] = [
                'field' => 'XP Rewards',
                'before' => null,
                'after' => $xpRewardsEnabled
                    ? "{$completionXp} completion XP · {$onTimeXp} on-time XP"
                    : 'Disabled',
            ];
        }

        if ($url !== null) {
            $changes[] = ['field' => 'External URL', 'before' => null, 'after' => $url];
        }

        if ($questions !== []) {
            $changes[] = [
                'field' => 'Questions',
                'before' => null,
                'after' => count($questions).' question(s) with answer keys attached',
            ];
        }

        if ($workspaceName !== null && $workspaceName !== '') {
            $changes[] = ['field' => 'Workspace', 'before' => null, 'after' => $workspaceName];
        }

        return $changes;
    }

    /**
     * Present structured exam draft metadata for the Echo AI right-sidebar preview.
     *
     * @return array<string, mixed>|null
     */
    public static function present(PendingAiAction $action): ?array
    {
        if (! in_array($action->action_type, ['create_exam', 'update_exam'], true)) {
            return null;
        }

        $payload = is_array($action->payload) ? $action->payload : [];
        $createdExamId = null;
        $targetExamId = null;
        $editorUrl = null;
        $hasSubmissions = false;
        $liveExam = null;

        if ($action->action_type === 'update_exam') {
            $examId = (int) ($payload['exam_id'] ?? 0);
            if ($examId > 0) {
                $liveExam = self::findWorkspaceExam($examId, (int) $action->workspace_id);
            }

            if (! $liveExam) {
                return null;
            }

            $targetExamId = $liveExam->id;
            $editorUrl = self::buildEditorUrl($liveExam->id);
            if ($action->status === PendingAiAction::STATUS_EXECUTED) {
                $createdExamId = $liveExam->id;
            }

            $payload = self::hydrateFromLiveExam($liveExam, $payload);

            if ($action->status === PendingAiAction::STATUS_PENDING && is_array($payload['changes'] ?? null)) {
                $changes = $payload['changes'];
                if (array_key_exists('starts_at', $changes) && ! array_key_exists('exam_date', $changes)) {
                    $changes['exam_date'] = $changes['starts_at'];
                }
                $payload = array_merge($payload, $changes);
            }
        } elseif ($action->status === PendingAiAction::STATUS_EXECUTED && is_string($action->result)) {
            if (preg_match('/\(ID\s+(\d+)\)/i', $action->result, $matches) === 1) {
                $createdExamId = (int) $matches[1];
                $targetExamId = $createdExamId;
                $editorUrl = self::buildEditorUrl($createdExamId);
                $liveExam = self::findWorkspaceExam($createdExamId, (int) $action->workspace_id);
            }
        }

        if ($liveExam !== null) {
            $hasSubmissions = $liveExam->submissions()->exists();
            if ($action->action_type === 'create_exam') {
                $payload = self::hydrateFromLiveExam($liveExam, $payload);
            }
        }

        $questions = self::normalizeQuestions((array) ($payload['questions'] ?? []));

        $totalPoints = array_sum(array_map(
            static fn (array $q): int => (int) ($q['points'] ?? 1),
            $questions,
        ));

        $partGroups = [];
        $grouped = collect($questions)->groupBy(static fn (array $q): string => (string) ($q['type'] ?? 'multiple_choice'));
        $partNumber = 1;

        foreach ($grouped as $type => $items) {
            $label = QuestionType::tryFromStored($type)?->label() ?? 'Questions';
            $list = $items->values()->all();
            $partPoints = array_sum(array_map(static fn (array $q): int => (int) ($q['points'] ?? 1), $list));

            $partGroups[] = [
                'partNumber' => $partNumber,
                'title' => "Part {$partNumber}: {$label}",
                'type' => (string) $type,
                'label' => $label,
                'instructions' => "Answer all {$label} questions to the best of your ability.",
                'questionCount' => count($list),
                'totalPoints' => $partPoints,
            ];
            $partNumber++;
        }

        $examDate = self::parseDate($payload['exam_date'] ?? null);
        $endsAt = self::parseDate($payload['ends_at'] ?? null);

        if ($action->action_type === 'update_exam' && $liveExam !== null) {
            $resolvedSection = ! empty($payload['section_id'])
                ? Section::query()->withoutGlobalScope('workspace')->find((int) $payload['section_id'])
                : null;
            $sectionLabel = $resolvedSection ? "{$resolvedSection->name} (#{$resolvedSection->id})" : 'All sections';
        } else {
            $sectionLabel = $liveExam !== null
                ? ($liveExam->section ? "{$liveExam->section->name} (#{$liveExam->section->id})" : 'All sections')
                : self::resolveSectionLabel($action, $payload);
        }

        $blockedIds = array_values(array_unique(array_filter(
            array_map('intval', (array) ($payload['blocked_user_ids'] ?? [])),
            static fn (int $id): bool => $id > 0,
        )));

        return [
            'actionId' => $action->public_id,
            'actionType' => $action->action_type,
            'revision' => max(1, (int) ($action->preview['revision'] ?? 1)),
            'status' => $action->status,
            'hasSubmissions' => $hasSubmissions,
            'examStatus' => in_array($payload['status'] ?? null, ['draft', 'published', 'closed'], true)
                ? (string) $payload['status']
                : 'draft',
            'title' => (string) ($payload['title'] ?? 'Untitled Draft Exam'),
            'description' => ($payload['description'] ?? null) !== null ? (string) $payload['description'] : '',
            'term' => (string) ($payload['term'] ?? 'Midterm'),
            'gradingComponent' => is_string($payload['grading_component'] ?? null) ? $payload['grading_component'] : '',
            'durationMinutes' => min(max((int) ($payload['duration_minutes'] ?? 60), 5), 600),
            'examDate' => $examDate?->toIso8601String(),
            'examDateFormatted' => $examDate?->format('M d, Y g:i A'),
            'examDateInput' => $examDate?->format('Y-m-d\TH:i') ?? '',
            'endsAt' => $endsAt?->toIso8601String(),
            'endsAtFormatted' => $endsAt?->format('M d, Y g:i A') ?? 'Open until manually closed',
            'endsAtInput' => $endsAt?->format('Y-m-d\TH:i') ?? '',
            'sectionId' => isset($payload['section_id']) ? (int) $payload['section_id'] : null,
            'sectionName' => is_string($payload['section_name'] ?? null) ? $payload['section_name'] : null,
            'sectionLabel' => $sectionLabel,
            'url' => is_string($payload['url'] ?? null) ? $payload['url'] : '',
            'xpRewardsEnabled' => array_key_exists('xp_rewards_enabled', $payload) ? (bool) $payload['xp_rewards_enabled'] : true,
            'completionXp' => min(100, max(0, (int) ($payload['completion_xp'] ?? 10))),
            'onTimeXp' => min(100, max(0, (int) ($payload['on_time_xp'] ?? 5))),
            'accuracyXpEnabled' => array_key_exists('accuracy_xp_enabled', $payload) ? (bool) $payload['accuracy_xp_enabled'] : true,
            'setsCount' => min(26, max(1, (int) ($payload['sets_count'] ?? 1))),
            'setTitle' => is_string($payload['set_title'] ?? null) ? $payload['set_title'] : '',
            'blockedUserIds' => $blockedIds,
            'blockedCount' => count($blockedIds),
            'questionCount' => count($questions),
            'totalPoints' => $totalPoints,
            'questions' => $questions,
            'partGroups' => $partGroups,
            'createdExamId' => $createdExamId,
            'targetExamId' => $targetExamId,
            'editorUrl' => $editorUrl,
        ];
    }

    private static function findWorkspaceExam(int $examId, int $workspaceId): ?Exam
    {
        return Exam::query()
            ->withoutGlobalScope('workspace')
            ->where('workspace_id', $workspaceId)
            ->with([
                'section:id,name',
                'sets' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
                'blockedUsers:id',
                'parts' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
            ])
            ->find($examId);
    }

    /**
     * Hydrate canonical exam payload fields from a persisted Exam model.
     *
     * @param  array<string, mixed>  $basePayload
     * @return array<string, mixed>
     */
    public static function hydrateFromLiveExam(Exam $exam, array $basePayload = []): array
    {
        $exam->loadMissing([
            'section:id,name',
            'sets' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
            'blockedUsers:id',
            'parts' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
        ]);

        $firstSet = $exam->sets->first();
        $primaryParts = $firstSet
            ? $exam->parts->where('exam_set_id', $firstSet->id)
            : $exam->parts;

        $liveQuestions = [];
        foreach ($primaryParts as $part) {
            foreach ((array) $part->questions as $question) {
                if (! is_array($question)) {
                    continue;
                }
                if (! isset($question['type']) || $question['type'] === '') {
                    $question['type'] = $part->type;
                }
                $liveQuestions[] = $question;
            }
        }

        return array_merge($basePayload, [
            'title' => $exam->title,
            'description' => $exam->description,
            'term' => $exam->term,
            'grading_component' => $exam->grading_component,
            'status' => $exam->status,
            'url' => $exam->url,
            'xp_rewards_enabled' => (bool) $exam->xp_rewards_enabled,
            'completion_xp' => (int) $exam->completion_xp,
            'on_time_xp' => (int) $exam->on_time_xp,
            'accuracy_xp_enabled' => (bool) $exam->accuracy_xp_enabled,
            'sets_count' => max(1, $exam->sets->count()),
            'set_title' => $firstSet?->title ?? '',
            'exam_date' => $exam->starts_at ?? $exam->exam_date,
            'ends_at' => $exam->ends_at,
            'duration_minutes' => (int) $exam->duration_minutes,
            'section_id' => $exam->section_id,
            'section_name' => $exam->section?->name,
            'blocked_user_ids' => $exam->blockedUsers->pluck('id')->all(),
            'questions' => $liveQuestions,
        ]);
    }

    private static function normalizeType(mixed $value): string
    {
        $raw = strtolower(trim((string) $value));
        $normalized = match ($raw) {
            'mcq', 'multiple-choice', 'multiple choice' => 'multiple_choice',
            'tf', 'true-false', 'true/false', 'true or false', 'boolean' => 'true_false',
            'short_answer', 'short-answer' => 'identification',
            'fill_in_blanks', 'fill_in_the_blanks', 'fill-in-the-blanks', 'fill in the blanks', 'fill_blanks', 'cloze' => 'fill_in_blanks',
            'fill_in_the_blank', 'fill-in-the-blank' => 'fill_in_blanks',
            'enum', 'enumeration_list', 'list' => 'enumeration',
            'match', 'matching_type', 'matching type', 'matching-type', 'pairs' => 'matching',
            'sequence', 'sequencing_type', 'ordering', 'order', 'arrange', 'arrangement' => 'sequencing',
            default => $raw,
        };

        return in_array($normalized, self::SUPPORTED_TYPES, true)
            ? $normalized
            : 'multiple_choice';
    }

    /**
     * @return list<array{answer: string}>
     */
    private static function normalizeAcceptedAnswers(mixed $rawAccepted): array
    {
        if (! is_array($rawAccepted)) {
            return [];
        }

        $items = [];
        foreach ($rawAccepted as $entry) {
            $answer = is_array($entry)
                ? trim((string) ($entry['answer'] ?? $entry['text'] ?? ''))
                : (is_string($entry) ? trim($entry) : '');
            if ($answer === '') {
                continue;
            }
            $items[] = ['answer' => Str::limit($answer, 255, '')];
        }

        return $items;
    }

    /**
     * @return list<array{answer: string, points: int}>
     */
    private static function normalizeEnumerationItems(mixed $rawItems, mixed $rawOptions, mixed $rawCorrectAnswer): array
    {
        $items = [];
        if (is_array($rawItems)) {
            foreach ($rawItems as $entry) {
                if (is_array($entry)) {
                    $answer = Str::limit(trim((string) ($entry['answer'] ?? $entry['text'] ?? '')), 255, '');
                    if ($answer === '') {
                        continue;
                    }
                    $items[] = [
                        'answer' => $answer,
                        'points' => min(100, max(1, (int) ($entry['points'] ?? 1))),
                    ];
                } elseif (is_string($entry) && trim($entry) !== '') {
                    $items[] = [
                        'answer' => Str::limit(trim($entry), 255, ''),
                        'points' => 1,
                    ];
                }
            }
        }

        if ($items === [] && is_array($rawOptions)) {
            foreach ($rawOptions as $opt) {
                $answer = is_array($opt)
                    ? trim((string) ($opt['text'] ?? $opt['answer'] ?? ''))
                    : (is_string($opt) ? trim($opt) : '');
                if ($answer !== '') {
                    $items[] = ['answer' => Str::limit($answer, 255, ''), 'points' => 1];
                }
            }
        }

        if ($items === [] && is_string($rawCorrectAnswer) && trim($rawCorrectAnswer) !== '') {
            foreach (preg_split('/[\r\n,;]+/', $rawCorrectAnswer) ?: [] as $piece) {
                $trimmed = trim($piece);
                if ($trimmed !== '') {
                    $items[] = ['answer' => Str::limit($trimmed, 255, ''), 'points' => 1];
                }
            }
        }

        if ($items === []) {
            $items = [
                ['answer' => 'Item 1', 'points' => 1],
                ['answer' => 'Item 2', 'points' => 1],
            ];
        }

        return $items;
    }

    /**
     * @return list<array{prompt: string, answer: string, points: int}>
     */
    private static function normalizeMatchingItems(mixed $rawItems): array
    {
        $items = [];
        if (is_array($rawItems)) {
            foreach ($rawItems as $entry) {
                if (! is_array($entry)) {
                    continue;
                }
                $prompt = Str::limit(trim((string) ($entry['prompt'] ?? $entry['left'] ?? '')), 255, '');
                $answer = Str::limit(trim((string) ($entry['answer'] ?? $entry['right'] ?? '')), 255, '');
                if ($prompt === '' || $answer === '') {
                    continue;
                }
                $items[] = [
                    'prompt' => $prompt,
                    'answer' => $answer,
                    'points' => min(100, max(1, (int) ($entry['points'] ?? 1))),
                ];
            }
        }

        if ($items === []) {
            $items = [
                ['prompt' => 'Term A', 'answer' => 'Definition A', 'points' => 1],
                ['prompt' => 'Term B', 'answer' => 'Definition B', 'points' => 1],
            ];
        }

        return $items;
    }

    /**
     * @return list<array{answer: string, accepted_answers: list<string>, points: int}>
     */
    private static function normalizeBlanks(mixed $rawItems): array
    {
        $items = [];

        if (is_array($rawItems)) {
            foreach ($rawItems as $entry) {
                $answer = is_array($entry)
                    ? trim((string) ($entry['answer'] ?? $entry['text'] ?? ''))
                    : (is_string($entry) ? trim($entry) : '');

                if ($answer === '') {
                    continue;
                }

                $accepted = [];
                $rawAccepted = is_array($entry)
                    ? ($entry['accepted_answers'] ?? $entry['alternatives'] ?? [])
                    : [];

                foreach ((array) $rawAccepted as $alternative) {
                    $value = is_array($alternative) ? ($alternative['answer'] ?? null) : $alternative;

                    if (is_string($value) && trim($value) !== '') {
                        $accepted[] = Str::limit(trim($value), 255, '');
                    }
                }

                $items[] = [
                    'answer' => Str::limit($answer, 255, ''),
                    'accepted_answers' => $accepted,
                    'points' => min(100, max(1, (int) ($entry['points'] ?? 1))),
                ];
            }
        }

        if ($items === []) {
            $items = [
                ['answer' => 'Answer 1', 'accepted_answers' => [], 'points' => 1],
                ['answer' => 'Answer 2', 'accepted_answers' => [], 'points' => 1],
            ];
        }

        return $items;
    }

    /**
     * @return list<array{text: string, points: int}>
     */
    private static function normalizeSequenceItems(mixed $rawItems): array
    {
        $items = [];

        if (is_array($rawItems)) {
            foreach ($rawItems as $entry) {
                $text = is_array($entry)
                    ? trim((string) ($entry['text'] ?? $entry['step'] ?? $entry['answer'] ?? ''))
                    : (is_string($entry) ? trim($entry) : '');

                if ($text === '') {
                    continue;
                }

                $items[] = [
                    'text' => Str::limit($text, 255, ''),
                    'points' => min(100, max(1, (int) ($entry['points'] ?? 1))),
                ];
            }
        }

        if ($items === []) {
            $items = [
                ['text' => 'Step 1', 'points' => 1],
                ['text' => 'Step 2', 'points' => 1],
            ];
        }

        return $items;
    }

    /**
     * @return list<array{text: string, is_correct: bool}>
     */
    private static function normalizeChoiceOptions(mixed $rawOptions, mixed $correctAnswer): array
    {
        $options = [];
        $correctStr = is_scalar($correctAnswer) ? trim((string) $correctAnswer) : '';

        if (is_array($rawOptions)) {
            foreach ($rawOptions as $opt) {
                if (is_array($opt)) {
                    $text = Str::limit(trim((string) ($opt['text'] ?? $opt['label'] ?? '')), 500, '');
                    if ($text === '') {
                        continue;
                    }
                    $options[] = [
                        'text' => $text,
                        'is_correct' => (bool) ($opt['is_correct'] ?? false),
                    ];
                } elseif (is_string($opt) && trim($opt) !== '') {
                    $text = Str::limit(trim($opt), 500, '');
                    $options[] = [
                        'text' => $text,
                        'is_correct' => $correctStr !== '' && strcasecmp($correctStr, $text) === 0,
                    ];
                }
            }
        }

        if ($options !== [] && ! collect($options)->contains(static fn (array $o): bool => $o['is_correct'])) {
            $matchedIndex = null;

            if ($correctStr !== '') {
                foreach ($options as $idx => $opt) {
                    if (strcasecmp($opt['text'], $correctStr) === 0) {
                        $matchedIndex = $idx;
                        break;
                    }
                }

                // Match single-letter answer keys such as "A", "B", "C", "D".
                if ($matchedIndex === null && preg_match('/^[A-Ja-j]$/', $correctStr) === 1) {
                    $letterIdx = ord(strtoupper($correctStr)) - ord('A');
                    if (isset($options[$letterIdx])) {
                        $matchedIndex = $letterIdx;
                    }
                }
            }

            $options[$matchedIndex ?? 0]['is_correct'] = true;
        }

        return $options;
    }

    /**
     * @return list<array{text: string, is_correct: bool}>
     */
    private static function normalizeTrueFalseOptions(mixed $rawOptions, mixed $correctAnswer): array
    {
        if (is_array($rawOptions) && $rawOptions !== []) {
            $options = self::normalizeChoiceOptions($rawOptions, $correctAnswer);
            if (count($options) >= 2) {
                // Ensure only the first marked option remains true so T/F behaves as radio.
                $foundTrue = false;
                foreach ($options as $idx => $opt) {
                    if ($opt['is_correct'] && ! $foundTrue) {
                        $foundTrue = true;
                    } else {
                        $options[$idx]['is_correct'] = false;
                    }
                }
                if (! $foundTrue) {
                    $options[0]['is_correct'] = true;
                }

                return $options;
            }
        }

        $answerLower = strtolower(trim((string) ($correctAnswer ?? 'true')));
        $trueIsCorrect = ! in_array($answerLower, ['false', 'f', 'no', '0'], true);

        return [
            ['text' => 'True', 'is_correct' => $trueIsCorrect],
            ['text' => 'False', 'is_correct' => ! $trueIsCorrect],
        ];
    }

    private static function resolveSectionLabel(PendingAiAction $action, array $payload): string
    {
        foreach ((array) ($action->preview['changes'] ?? []) as $row) {
            if (is_array($row) && strtolower((string) ($row['field'] ?? '')) === 'section' && filled($row['after'] ?? null)) {
                return (string) $row['after'];
            }
        }

        if (! empty($payload['section_id'])) {
            $section = Section::query()
                ->withoutGlobalScope('workspace')
                ->find((int) $payload['section_id']);

            if ($section) {
                return "{$section->name} (#{$section->id})";
            }
        }

        if (! empty($payload['section_name'])) {
            return "{$payload['section_name']} (new section)";
        }

        return 'All sections';
    }

    private static function parseDate(mixed $value): ?Carbon
    {
        if (! is_string($value) && ! $value instanceof \DateTimeInterface) {
            return null;
        }

        $str = is_string($value) ? trim($value) : $value->format(\DateTimeInterface::ATOM);
        if ($str === '') {
            return null;
        }

        try {
            return Carbon::parse($str);
        } catch (Throwable) {
            return null;
        }
    }

    private static function buildEditorUrl(int $examId): string
    {
        try {
            return ExamResource::getUrl('edit', ['record' => $examId], panel: 'admin');
        } catch (Throwable) {
            return url("/admin/exams/{$examId}/edit");
        }
    }
}
