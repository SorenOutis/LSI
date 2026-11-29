<?php

namespace App\Ai\Tools;

use App\Ai\Support\ExamDraftPresenter;
use App\Models\Exam;
use App\Models\Section;
use Carbon\Carbon;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class UpdateExamTool extends PendingWriteTool implements Tool
{
    public function name(): string
    {
        return 'update_exam';
    }

    public function description(): Stringable|string
    {
        return 'Prepare an update to an existing exam (title, description, status, section, grading sheet, schedule, duration, blocked students, settings, or its questions and answer keys) for human review and open it in the Exam Preview sidebar. This tool never writes the exam directly; it stages an approval card.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->adminError()) {
            return $error;
        }

        $exam = Exam::query()
            ->withoutGlobalScope('workspace')
            ->whereKey((int) ($request['exam_id'] ?? 0))
            ->where('workspace_id', $this->workspaceId())
            ->with(['section:id,name', 'sets' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'), 'parts'])
            ->first();
        if (! $exam) {
            return 'Error: exam not found in this workspace. Use exams_admin for valid exam IDs.';
        }

        $updates = [];
        $preview = [];
        $startForValidation = $exam->starts_at ?? $exam->exam_date;

        if (isset($request['title'])) {
            $newTitle = Str::limit(trim((string) $request['title']), 255, '');
            if ($newTitle === '') {
                return 'Error: title cannot be empty.';
            }
            if ($newTitle !== (string) $exam->title) {
                $updates['title'] = $newTitle;
                $preview[] = ['field' => 'Title', 'before' => $exam->title, 'after' => $newTitle];
            }
        }

        if (isset($request['description'])) {
            $newDescription = Str::limit(trim((string) $request['description']), 20000, '') ?: null;
            if ($newDescription !== ($exam->description ?: null)) {
                $updates['description'] = $newDescription;
                $preview[] = ['field' => 'Description', 'before' => $exam->description ?: 'None', 'after' => $newDescription ?: 'None'];
            }
        }

        if ($status = $request['status'] ?? null) {
            if (! in_array($status, ['draft', 'published', 'closed'], true)) {
                return 'Error: status must be one of draft, published, closed.';
            }
            if ($status !== $exam->status) {
                $updates['status'] = $status;
                $preview[] = ['field' => 'Status', 'before' => $exam->status, 'after' => $status];
            }
        }

        if (isset($request['section_id'])) {
            $requestedSectionId = $request['section_id'] !== null && $request['section_id'] !== ''
                ? (int) $request['section_id']
                : null;
            if ($requestedSectionId !== null) {
                $section = Section::query()
                    ->withoutGlobalScope('workspace')
                    ->whereKey($requestedSectionId)
                    ->where('workspace_id', $this->workspaceId())
                    ->first();
                if (! $section) {
                    return "Error: section [{$requestedSectionId}] does not exist in this workspace.";
                }
                if ((int) $exam->section_id !== (int) $section->id) {
                    $updates['section_id'] = $section->id;
                    $preview[] = [
                        'field' => 'Section',
                        'before' => $exam->section?->name ?? 'All sections',
                        'after' => "{$section->name} (#{$section->id})",
                    ];
                }
            } elseif ($exam->section_id !== null) {
                $updates['section_id'] = null;
                $preview[] = [
                    'field' => 'Section',
                    'before' => $exam->section?->name ?? "Section #{$exam->section_id}",
                    'after' => 'All sections',
                ];
            }
        }

        if (isset($request['grading_component'])) {
            $gcRaw = trim((string) $request['grading_component']);
            if ($gcRaw === '') {
                if ($exam->grading_component !== null) {
                    $updates['grading_component'] = null;
                    $preview[] = ['field' => 'Grading Sheet', 'before' => $exam->grading_component, 'after' => 'Auto-detect from title'];
                }
            } elseif (! in_array($gcRaw, ['written_work', 'performance_task', 'quarterly_assessment', 'exclude'], true)) {
                return 'Error: grading_component must be written_work, performance_task, quarterly_assessment, or exclude.';
            } elseif ($gcRaw !== $exam->grading_component) {
                $updates['grading_component'] = $gcRaw;
                $preview[] = ['field' => 'Grading Sheet', 'before' => $exam->grading_component ?? 'Auto-detect', 'after' => $gcRaw];
            }
        }

        if ($dateInput = $request['starts_at'] ?? $request['exam_date'] ?? null) {
            try {
                $examDate = Carbon::parse((string) $dateInput);
            } catch (\Throwable) {
                return 'Error: starts_at must be a valid date/time, e.g. "2026-08-20 09:00".';
            }
            if (! $exam->exam_date || ! $exam->exam_date->equalTo($examDate)) {
                $updates['starts_at'] = $examDate->toIso8601String();
                $startForValidation = $examDate;
                $preview[] = [
                    'field' => 'Starts at',
                    'before' => $exam->starts_at?->format('M d, Y g:i A') ?? $exam->exam_date?->format('M d, Y g:i A'),
                    'after' => $examDate->format('M d, Y g:i A'),
                ];
            }
        }

        // `$request` is an ArrayAccess wrapper (not a PHP array), so presence
        // must be checked with isset()/offsetExists rather than array_key_exists().
        if (isset($request['ends_at'])) {
            if ($request['ends_at'] === '' || $request['ends_at'] === null) {
                if ($exam->ends_at !== null) {
                    $updates['ends_at'] = null;
                    $preview[] = [
                        'field' => 'Ends at',
                        'before' => $exam->ends_at?->format('M d, Y g:i A'),
                        'after' => 'Open until manually closed',
                    ];
                }
            } else {
                try {
                    $endTime = Carbon::parse((string) $request['ends_at']);
                } catch (\Throwable) {
                    return 'Error: ends_at must be a valid date/time, e.g. "2026-08-20 10:00".';
                }

                if ($startForValidation && $endTime->lte($startForValidation)) {
                    return 'Error: ends_at must be after the exam start time.';
                }

                if (! $exam->ends_at || ! $exam->ends_at->equalTo($endTime)) {
                    $updates['ends_at'] = $endTime->toIso8601String();
                    $preview[] = [
                        'field' => 'Ends at',
                        'before' => $exam->ends_at?->format('M d, Y g:i A') ?? 'Open until manually closed',
                        'after' => $endTime->format('M d, Y g:i A'),
                    ];
                }
            }
        }

        if (($durationInput = $request['duration_minutes'] ?? null) !== null) {
            $duration = min(max((int) $durationInput, 5), 600);
            if ($duration !== (int) $exam->duration_minutes) {
                $updates['duration_minutes'] = $duration;
                $preview[] = [
                    'field' => 'Duration',
                    'before' => "{$exam->duration_minutes} minutes",
                    'after' => "{$duration} minutes",
                ];
            }
        }

        if (isset($request['term'])) {
            $newTerm = trim((string) $request['term']);
            if ($newTerm !== '' && $newTerm !== (string) $exam->term) {
                $updates['term'] = $newTerm;
                $preview[] = ['field' => 'Term / Period', 'before' => $exam->term ?? 'None', 'after' => $newTerm];
            }
        }

        if (isset($request['url'])) {
            $url = trim((string) $request['url']) ?: null;
            if ($url !== null && filter_var($url, FILTER_VALIDATE_URL) === false) {
                return 'Error: url must be a valid URL, e.g. "https://example.com".';
            }
            if ($url !== ($exam->url ?: null)) {
                $updates['url'] = $url;
                $preview[] = ['field' => 'External URL', 'before' => $exam->url ?: 'None', 'after' => $url ?: 'None'];
            }
        }

        $allRequest = $request->all();
        if (array_key_exists('xp_rewards_enabled', $allRequest)) {
            $enabled = filter_var($allRequest['xp_rewards_enabled'], FILTER_VALIDATE_BOOLEAN);
            if ($enabled !== (bool) $exam->xp_rewards_enabled) {
                $updates['xp_rewards_enabled'] = $enabled;
                $preview[] = ['field' => 'XP Rewards', 'before' => $exam->xp_rewards_enabled ? 'Enabled' : 'Disabled', 'after' => $enabled ? 'Enabled' : 'Disabled'];
            }
        }

        if (isset($request['completion_xp'])) {
            $completionXp = min(100, max(0, (int) $request['completion_xp']));
            if ($completionXp !== (int) $exam->completion_xp) {
                $updates['completion_xp'] = $completionXp;
                $preview[] = ['field' => 'Completion XP', 'before' => (int) $exam->completion_xp, 'after' => $completionXp];
            }
        }

        if (isset($request['on_time_xp'])) {
            $onTimeXp = min(100, max(0, (int) $request['on_time_xp']));
            if ($onTimeXp !== (int) $exam->on_time_xp) {
                $updates['on_time_xp'] = $onTimeXp;
                $preview[] = ['field' => 'On-Time XP', 'before' => (int) $exam->on_time_xp, 'after' => $onTimeXp];
            }
        }

        if (array_key_exists('accuracy_xp_enabled', $allRequest)) {
            $accEnabled = filter_var($allRequest['accuracy_xp_enabled'], FILTER_VALIDATE_BOOLEAN);
            if ($accEnabled !== (bool) $exam->accuracy_xp_enabled) {
                $updates['accuracy_xp_enabled'] = $accEnabled;
                $preview[] = ['field' => 'Accuracy XP', 'before' => $exam->accuracy_xp_enabled ? 'Enabled' : 'Disabled', 'after' => $accEnabled ? 'Enabled' : 'Disabled'];
            }
        }

        if (isset($request['sets_count'])) {
            $setsCount = min(26, max(1, (int) $request['sets_count']));
            $currentSetsCount = max(1, $exam->sets->count());
            if ($setsCount !== $currentSetsCount) {
                $updates['sets_count'] = $setsCount;
                $preview[] = ['field' => 'Exam Sets', 'before' => "{$currentSetsCount} set(s)", 'after' => "{$setsCount} set(s)"];
            }
        }

        if (isset($request['set_title'])) {
            $setTitle = Str::limit(trim((string) $request['set_title']), 255, '') ?: null;
            $firstSetTitle = $exam->sets->first()?->title;
            if ($setTitle !== null && $setTitle !== $firstSetTitle) {
                $updates['set_title'] = $setTitle;
                $preview[] = ['field' => 'Set Title', 'before' => $firstSetTitle ?? 'Set A', 'after' => $setTitle];
            }
        }

        if (isset($request['blocked_user_ids'])) {
            $rawBlocked = $request['blocked_user_ids'];
            if (! is_array($rawBlocked)) {
                $rawBlocked = is_string($rawBlocked) ? explode(',', $rawBlocked) : [];
            }
            $newBlockedIds = collect($rawBlocked)
                ->map(fn ($id) => (int) trim((string) $id))
                ->filter(fn (int $id) => $id > 0)
                ->unique()
                ->values()
                ->all();

            $currentBlockedIds = $exam->blockedUsers()->pluck('users.id')->sort()->values()->all();
            if ($currentBlockedIds !== collect($newBlockedIds)->sort()->values()->all()) {
                $updates['blocked_user_ids'] = $newBlockedIds;
                $beforeCount = count($currentBlockedIds);
                $afterCount = count($newBlockedIds);
                $preview[] = [
                    'field' => 'Blocked Students',
                    'before' => $beforeCount > 0 ? "{$beforeCount} student(s) blocked" : 'None (open to all)',
                    'after' => $afterCount > 0 ? "{$afterCount} student(s) blocked" : 'None (open to all)',
                ];
            }
        }

        if (isset($request['questions'])) {
            if ($exam->submissions()->exists()) {
                return 'Error: exam questions cannot be modified because student submissions already exist. You may still update status, schedule, duration, grading_component, or blocked_user_ids.';
            }

            $rawQuestions = $request['questions'];
            if (is_string($rawQuestions) && trim($rawQuestions) !== '') {
                $decodedQuestions = json_decode($rawQuestions, true);
                if (is_array($decodedQuestions)) {
                    $rawQuestions = $decodedQuestions;
                }
            }

            if (is_array($rawQuestions)) {
                $normalizedQuestions = ExamDraftPresenter::normalizeQuestions($rawQuestions);
                $firstSet = $exam->sets->first();
                $primaryParts = $firstSet ? $exam->parts->where('exam_set_id', $firstSet->id) : $exam->parts;
                $beforeCount = $primaryParts->sum(static fn ($part): int => is_array($part->questions) ? count($part->questions) : 0);

                $updates['questions'] = $normalizedQuestions;
                $preview[] = [
                    'field' => 'Questions',
                    'before' => "{$beforeCount} question(s)",
                    'after' => count($normalizedQuestions).' question(s) attached in Exam Preview',
                ];
            }
        }

        if ($updates === []) {
            return 'Nothing to update — provide a field or questions array that differs from the current exam.';
        }

        $stagedMessage = $this->stageAction(
            'update_exam',
            'Update exam',
            "Update \"{$exam->title}\" (exam #{$exam->id}).",
            [
                'exam_id' => $exam->id,
                'expected_updated_at' => $exam->updated_at?->toJSON(),
                'changes' => $updates,
            ],
            $preview,
        );

        if (str_starts_with($stagedMessage, 'PENDING HUMAN APPROVAL') && isset($updates['questions'])) {
            $stagedMessage .= ' questions_attached: '.count($updates['questions']).'. Updated questions and answer keys are loaded in the Exam Preview sidebar.';
        }

        return $stagedMessage;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'exam_id' => $schema->integer()->description('Exam ID from exams_admin or ACTIVE SESSION EXAM.')->required(),
            'title' => $schema->string()->description('Updated exam title.'),
            'description' => $schema->string()->description('Updated exam description / directions.'),
            'status' => $schema->string()->description('New status: draft, published, or closed.'),
            'section_id' => $schema->integer()->description('Target section ID, or null for all sections.'),
            'grading_component' => $schema->string()->description('Grading sheet category: written_work, performance_task, quarterly_assessment, exclude, or empty string for auto-detect.'),
            'starts_at' => $schema->string()->description('New start date/time, e.g. "2026-08-20 09:00".'),
            'exam_date' => $schema->string()->description('Legacy alias for starts_at, e.g. "2026-08-20 09:00".'),
            'ends_at' => $schema->string()->description('New end date/time, e.g. "2026-08-20 10:00". Use an empty string to make the exam open-ended.'),
            'duration_minutes' => $schema->integer()->description('New duration in minutes (5–600).'),
            'term' => $schema->string()->description('New grading period / term, e.g. "Prelim", "Midterm", "Final".'),
            'url' => $schema->string()->description('Optional external resource URL.'),
            'xp_rewards_enabled' => $schema->boolean()->description('Whether XP rewards are enabled on submission.'),
            'completion_xp' => $schema->integer()->description('Completion XP bonus (0–100).'),
            'on_time_xp' => $schema->integer()->description('On-time XP bonus (0–100).'),
            'accuracy_xp_enabled' => $schema->boolean()->description('Whether accuracy tier XP bonuses are enabled.'),
            'sets_count' => $schema->integer()->description('Number of shuffled exam sets (1–26).'),
            'set_title' => $schema->string()->description('Custom title for the first set.'),
            'blocked_user_ids' => $schema->array()->items($schema->integer())->description('Array of student user IDs to block from this exam. Pass empty array [] to unblock all students.'),
            'questions' => $schema->array()->items(
                $schema->object([
                    'text' => $schema->string()->description('Question text or prompt.')->required(),
                    'type' => $schema->string()->description('Question type: multiple_choice, true_false, identification, enumeration, matching, fill_in_blanks, sequencing, or essay.')->required(),
                    'points' => $schema->integer()->description('Point value for this question (computed from sub-items for enumeration, matching, fill_in_blanks and sequencing).'),
                    'options' => $schema->array()->items(
                        $schema->object([
                            'text' => $schema->string()->description('Choice text.')->required(),
                            'is_correct' => $schema->boolean()->description('Whether this choice is the correct answer.')->required(),
                        ])
                    )->description('Required for multiple_choice and true_false.'),
                    'correct_answer' => $schema->string()->description('Expected answer for identification questions, or grading rubric notes for essay questions.'),
                    'accepted_answers' => $schema->array()->items(
                        $schema->object([
                            'answer' => $schema->string()->description('Alternative accepted answer.')->required(),
                        ])
                    )->description('Optional alternative accepted answers for identification questions.'),
                    'enumeration_items' => $schema->array()->items(
                        $schema->object([
                            'answer' => $schema->string()->description('Expected enumeration answer.')->required(),
                            'points' => $schema->integer()->description('Points for this enumeration item (default 1).'),
                        ])
                    )->description('Required for enumeration questions. Add more items than the student must list to accept any combination.'),
                    'answer_count' => $schema->integer()->description('For enumeration: how many answers the student must list (defaults to the number of enumeration_items).'),
                    'matching_items' => $schema->array()->items(
                        $schema->object([
                            'prompt' => $schema->string()->description('Left-side prompt.')->required(),
                            'answer' => $schema->string()->description('Right-side correct match.')->required(),
                            'points' => $schema->integer()->description('Points for this pair (default 1).'),
                        ])
                    )->description('Required for matching questions.'),
                    'blanks' => $schema->array()->items(
                        $schema->object([
                            'answer' => $schema->string()->description('Correct word or phrase for the blank.')->required(),
                            'accepted_answers' => $schema->array()->items($schema->string())->description('Optional alternative spellings or synonyms that also earn the point.'),
                            'points' => $schema->integer()->description('Points for this blank (default 1).'),
                        ])
                    )->description('Required for fill_in_blanks questions: one entry per blank, in order. Mark each blank in the question text with [blank].'),
                    'sequence_items' => $schema->array()->items(
                        $schema->object([
                            'text' => $schema->string()->description('Step text.')->required(),
                            'points' => $schema->integer()->description('Points for this step (default 1).'),
                        ])
                    )->description('Required for sequencing questions: steps listed in the correct order.'),
                    'grading_method' => $schema->string()->description('For essay questions: ai or manual.'),
                ])
            )->description('Complete updated array of exam questions preserving unmodified items Q1..Qn.'),
        ];
    }
}
