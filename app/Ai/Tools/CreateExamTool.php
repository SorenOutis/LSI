<?php

namespace App\Ai\Tools;

use App\Ai\Support\ExamDraftPresenter;
use App\Models\Section;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class CreateExamTool extends PendingWriteTool implements Tool
{
    public function name(): string
    {
        return 'create_exam';
    }

    public function description(): Stringable|string
    {
        return 'Prepare a new DRAFT exam for human review and open it in the Echo Exam Preview sidebar. This tool never writes the exam; it creates a server-issued approval card and interactive draft preview with the exact questions and answer keys. Include the full questions array when the teacher asks to draft an exam or quiz with items.';
    }

    public function handle(Request $request): Stringable|string
    {
        if ($error = $this->adminError()) {
            return $error;
        }

        $title = Str::limit(trim((string) ($request['title'] ?? '')), 255, '');
        if ($title === '') {
            return 'Error: a title is required.';
        }

        $sectionId = $request['section_id'] ?? null;
        $sectionName = trim((string) ($request['section_name'] ?? ''));
        $section = null;
        if ($sectionId !== null) {
            $section = Section::query()
                ->withoutGlobalScope('workspace')
                ->whereKey((int) $sectionId)
                ->where('workspace_id', $this->workspaceId())
                ->first();
            if (! $section) {
                return "Error: section [{$sectionId}] does not exist in this workspace. Use workspace_overview for valid section IDs.";
            }
        } elseif ($sectionName !== '') {
            $section = Section::query()
                ->withoutGlobalScope('workspace')
                ->where('name', $sectionName)
                ->where('workspace_id', $this->workspaceId())
                ->first();
            if ($section) {
                $sectionId = $section->id;
            }
        }

        $rawDate = (string) ($request['exam_date'] ?? '');
        if ($rawDate === '') {
            $examDate = now()->addDay()->setTime(9, 0);
        } else {
            try {
                $examDate = Carbon::parse($rawDate);
            } catch (\Throwable) {
                $examDate = now()->addDay()->setTime(9, 0);
            }
        }

        $endsAt = null;
        if (($request['ends_at'] ?? null) !== null) {
            try {
                $endsAt = Carbon::parse((string) $request['ends_at']);
            } catch (\Throwable) {
                return 'Error: ends_at must be a valid date/time, e.g. "2026-08-20 10:00".';
            }

            if ($endsAt->lte($examDate)) {
                return 'Error: ends_at must be after exam_date.';
            }
        }

        $duration = min(max((int) ($request['duration_minutes'] ?? 60), 5), 600);
        $description = trim((string) ($request['description'] ?? '')) ?: null;
        if ($description !== null && mb_strlen($description) > 20000) {
            return 'Error: exam description is too long (maximum 20,000 characters).';
        }

        $rawQuestions = $request['questions'] ?? [];
        if (is_string($rawQuestions) && trim($rawQuestions) !== '') {
            $decodedQuestions = json_decode($rawQuestions, true);
            if (is_array($decodedQuestions)) {
                $rawQuestions = $decodedQuestions;
            }
        }
        $questions = is_array($rawQuestions)
            ? ExamDraftPresenter::normalizeQuestions($rawQuestions)
            : [];

        $term = trim((string) ($request['term'] ?? ''));
        if ($term === '') {
            $titleLower = strtolower($title);
            if (str_contains($titleLower, 'prelim')) {
                $term = 'Prelim';
            } elseif (str_contains($titleLower, 'midterm')) {
                $term = 'Midterm';
            } elseif (str_contains($titleLower, 'semi-final') || str_contains($titleLower, 'semifinal')) {
                $term = 'Semi-Final';
            } elseif (str_contains($titleLower, 'final')) {
                $term = 'Final';
            } elseif (str_contains($titleLower, '1st quarter') || str_contains($titleLower, 'quarter 1') || str_contains($titleLower, 'q1')) {
                $term = 'First Semester - 1st Quarter';
            } elseif (str_contains($titleLower, '2nd quarter') || str_contains($titleLower, 'quarter 2') || str_contains($titleLower, 'q2')) {
                $term = 'First Semester - 2nd Quarter';
            } elseif (str_contains($titleLower, '3rd quarter') || str_contains($titleLower, 'quarter 3') || str_contains($titleLower, 'q3')) {
                $term = 'Second Semester - 1st Quarter';
            } elseif (str_contains($titleLower, '4th quarter') || str_contains($titleLower, 'quarter 4') || str_contains($titleLower, 'q4')) {
                $term = 'Second Semester - 2nd Quarter';
            } elseif ($section?->school_level === Section::SCHOOL_LEVEL_SENIOR_HIGH) {
                $term = 'First Semester - 1st Quarter';
            } else {
                $term = 'Midterm';
            }
        }

        $rawBlockedIds = $request['blocked_user_ids'] ?? [];
        if (! is_array($rawBlockedIds)) {
            $rawBlockedIds = is_string($rawBlockedIds) ? explode(',', $rawBlockedIds) : [];
        }
        $blockedUserIds = collect($rawBlockedIds)
            ->map(fn ($id) => (int) trim((string) $id))
            ->filter(fn (int $id) => $id > 0)
            ->unique()
            ->values()
            ->all();

        $rawBlockedStudents = $request['blocked_students'] ?? [];
        if (is_string($rawBlockedStudents)) {
            $rawBlockedStudents = explode(',', $rawBlockedStudents);
        }
        if (is_array($rawBlockedStudents) && ! empty($rawBlockedStudents)) {
            $names = collect($rawBlockedStudents)->map(fn ($n) => trim((string) $n))->filter()->values();
            $workspaceId = $this->workspaceId();
            if ($names->isNotEmpty() && $workspaceId) {
                $matchedUserIds = User::query()
                    ->where(function ($membership) use ($workspaceId) {
                        $membership->whereHas('workspaces', fn ($q) => $q->whereKey($workspaceId))
                            ->orWhereHas('sections', fn ($q) => $q->where('sections.workspace_id', $workspaceId))
                            ->orWhere('current_workspace_id', $workspaceId);
                    })
                    ->where('is_admin', false)
                    ->where(function ($query) use ($names) {
                        foreach ($names as $name) {
                            $query->orWhere('name', 'like', "%{$name}%");
                        }
                    })
                    ->pluck('id')
                    ->all();
                $blockedUserIds = array_values(array_unique(array_merge($blockedUserIds, $matchedUserIds)));
            }
        }

        $sectionLabel = $section
            ? "{$section->name} (#{$section->id})"
            : ($sectionName !== '' ? "{$sectionName} (new section)" : 'All sections');

        $gradingComponent = trim((string) ($request['grading_component'] ?? ''));
        if (! in_array($gradingComponent, ['written_work', 'performance_task', 'quarterly_assessment', 'exclude'], true)) {
            $gradingComponent = null;
        }

        $examStatus = trim((string) ($request['status'] ?? 'draft'));
        if (! in_array($examStatus, ['draft', 'published', 'closed'], true)) {
            $examStatus = 'draft';
        }

        $url = trim((string) ($request['url'] ?? '')) ?: null;
        if ($url !== null && filter_var($url, FILTER_VALIDATE_URL) === false) {
            return 'Error: url must be a valid URL, e.g. "https://example.com".';
        }

        $allRequest = $request->all();
        $xpRewardsEnabled = array_key_exists('xp_rewards_enabled', $allRequest)
            ? filter_var($allRequest['xp_rewards_enabled'], FILTER_VALIDATE_BOOLEAN)
            : true;
        $completionXp = min(100, max(0, (int) ($request['completion_xp'] ?? 10)));
        $onTimeXp = min(100, max(0, (int) ($request['on_time_xp'] ?? 5)));
        $accuracyXpEnabled = array_key_exists('accuracy_xp_enabled', $allRequest)
            ? filter_var($allRequest['accuracy_xp_enabled'], FILTER_VALIDATE_BOOLEAN)
            : true;
        $setsCount = min(26, max(1, (int) ($request['sets_count'] ?? 1)));
        $setTitle = Str::limit(trim((string) ($request['set_title'] ?? '')), 255, '') ?: null;

        $payload = [
            'title' => $title,
            'description' => $description,
            'term' => $term,
            'grading_component' => $gradingComponent,
            'status' => $examStatus,
            'url' => $url,
            'xp_rewards_enabled' => $xpRewardsEnabled,
            'completion_xp' => $completionXp,
            'on_time_xp' => $onTimeXp,
            'accuracy_xp_enabled' => $accuracyXpEnabled,
            'sets_count' => $setsCount,
            'set_title' => $setTitle,
            'exam_date' => $examDate->toIso8601String(),
            'ends_at' => $endsAt?->toIso8601String(),
            'duration_minutes' => $duration,
            'section_id' => $section?->id,
            'section_name' => $sectionName ?: null,
            'section_expected_updated_at' => $section?->updated_at?->toJSON(),
            'blocked_user_ids' => $blockedUserIds,
            'questions' => $questions,
        ];

        $preview = ExamDraftPresenter::buildChangesPreview($payload, $sectionLabel);

        $summary = $questions === []
            ? "Create the {$examStatus} exam \"{$title}\" for {$sectionLabel} with NO questions yet — items must be added in the Exam Preview before students can take it."
            : "Create the {$examStatus} exam \"{$title}\" for {$sectionLabel} with ".count($questions).' question(s).';

        $stagedMessage = $this->stageAction(
            'create_exam',
            'Create draft exam',
            $summary,
            $payload,
            $preview,
        );

        if (str_starts_with($stagedMessage, 'PENDING HUMAN APPROVAL')) {
            if ($this->lastStagedAction !== null && auth()->user()) {
                $replacesActionId = trim((string) ($request['replaces_action_id'] ?? '')) ?: null;
                $this->pendingActions->supersedePendingExamDraft(
                    $this->chatSessionId,
                    (int) $this->workspaceId(),
                    auth()->user(),
                    $this->lastStagedAction,
                    $replacesActionId,
                    $title,
                );
            }

            if ($questions !== []) {
                $stagedMessage .= ' questions_attached: '.count($questions).'. All questions and answer keys are loaded into the Exam Preview sidebar.';
            } else {
                $stagedMessage .= ' questions_attached: 0 (no items were supplied in the questions parameter; do NOT claim questions were attached unless questions_attached > 0).';
            }
        }

        return $stagedMessage;
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->description('Exam title.')->required(),
            'replaces_action_id' => $schema->string()->description('Optional public action_id of an unapproved pending create_exam draft in this session to supersede when revising a pending draft.'),
            'term' => $schema->string()->description('Optional grading period or term, e.g. "Prelim", "Midterm", "Final" for College, or "First Semester - 1st Quarter" for Senior High. Auto-inferred from title or defaults to "Midterm". NEVER ask the teacher for this.'),
            'exam_date' => $schema->string()->description('Optional start date and time, e.g. "2026-08-20 09:00". Defaults to tomorrow at 9:00 AM.'),
            'ends_at' => $schema->string()->description('Optional end date/time, e.g. "2026-08-20 10:00". When set, the exam closes to students at this time. Defaults to open-ended.'),
            'duration_minutes' => $schema->integer()->description('Duration in minutes (5–600, default 60). NEVER ask for duration; use 60 by default.'),
            'section_id' => $schema->integer()->description('Optional section ID from workspace_overview. Omit for all sections.'),
            'section_name' => $schema->string()->description('Optional section name (e.g. "Section Z") when creating an exam for a new or recently staged section.'),
            'blocked_user_ids' => $schema->array()->items($schema->integer())->description('Optional array of integer user IDs of students to block from taking this exam. Defaults to [] (no students blocked; open to all students). NEVER ask who to block unless the teacher explicitly asks to block someone.'),
            'blocked_students' => $schema->array()->items($schema->string())->description('Optional list of student names to block from taking this exam.'),
            'description' => $schema->string()->description('Optional exam description.'),
            'grading_component' => $schema->string()->description('Optional grading sheet category: written_work, performance_task, quarterly_assessment, or exclude. Omit to auto-detect from title.'),
            'status' => $schema->string()->description('Exam lifecycle status: draft (default), published, or closed.'),
            'url' => $schema->string()->description('Optional external resource URL for the exam.'),
            'xp_rewards_enabled' => $schema->boolean()->description('Whether XP rewards are enabled on submission (default true).'),
            'completion_xp' => $schema->integer()->description('Completion XP bonus (0–100, default 10).'),
            'on_time_xp' => $schema->integer()->description('On-time XP bonus (0–100, default 5).'),
            'accuracy_xp_enabled' => $schema->boolean()->description('Whether accuracy tier XP bonuses are enabled (default true).'),
            'sets_count' => $schema->integer()->description('Number of shuffled exam sets (1–26, default 1).'),
            'set_title' => $schema->string()->description('Optional custom title for the first set (defaults to Set A).'),
            'questions' => $schema->array()->items(
                $schema->object([
                    'text' => $schema->string()->description('Question text or prompt.')->required(),
                    'type' => $schema->string()->description('Question type: multiple_choice, true_false, identification, enumeration, matching, fill_in_blanks, sequencing, or essay.')->required(),
                    'points' => $schema->integer()->description('Point value for this question (default 1; computed from sub-items for enumeration, matching, fill_in_blanks and sequencing).'),
                    'options' => $schema->array()->items(
                        $schema->object([
                            'text' => $schema->string()->description('Choice text.')->required(),
                            'is_correct' => $schema->boolean()->description('Whether this choice is the correct answer.')->required(),
                        ])
                    )->description('Required for multiple_choice (4 choices) and true_false (True and False choices).'),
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
                    )->description('Required for enumeration questions: expected list of items. Add more items than the student must list to accept any combination.'),
                    'answer_count' => $schema->integer()->description('For enumeration: how many answers the student must list (defaults to the number of enumeration_items).'),
                    'matching_items' => $schema->array()->items(
                        $schema->object([
                            'prompt' => $schema->string()->description('Left-side prompt to match.')->required(),
                            'answer' => $schema->string()->description('Right-side correct match.')->required(),
                            'points' => $schema->integer()->description('Points for this matching pair (default 1).'),
                        ])
                    )->description('Required for matching questions: left prompt and right match pairs.'),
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
                    'grading_method' => $schema->string()->description('For essay questions: ai (default) or manual.'),
                ])
            )->description('Questions to attach directly to the exam draft so they appear in the Exam Preview sidebar. Populate all requested questions and answer keys here whenever the teacher asks to create or draft an exam/quiz with items.'),
        ];
    }
}
