<?php

namespace App\Services\GradingSheets;

use App\Models\ActivityTask;
use App\Models\ActivityTaskScore;
use App\Models\Assignment;
use App\Models\Exam;
use App\Models\ExamSubmission;
use App\Models\GradingSheet;
use App\Models\Section;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class PlatformScoreSyncService
{
    public function __construct(
        private readonly GradingFormulaEngine $engine,
    ) {}

    /**
     * Pull graded Exams, Assignments, and Performance Tasks (ActivityTasks) for this sheet's
     * section and term into the grading sheet as source-linked columns without duplicating.
     *
     * @param  array<string, mixed>  $formulaSpec
     * @param  list<array<string, mixed>>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @return array{
     *     columns: list<array<string, mixed>>,
     *     rows: list<array<string, mixed>>,
     *     exams_synced: int,
     *     assignments_synced: int,
     *     tasks_synced: int,
     * }
     */
    public function syncIntoSheet(
        GradingSheet $sheet,
        array $formulaSpec,
        array $columns,
        array $rows,
    ): array {
        $section = $sheet->section ?? Section::query()->find($sheet->section_id);
        if (! $section) {
            return [
                'columns' => $columns,
                'rows' => $rows,
                'exams_synced' => 0,
                'assignments_synced' => 0,
                'tasks_synced' => 0,
            ];
        }

        $isCollege = $sheet->school_level === Section::SCHOOL_LEVEL_COLLEGE;
        $componentKeys = collect($formulaSpec['components'] ?? [])->pluck('key')->all();
        $defaultActivityGroup = in_array('class_standing', $componentKeys, true)
            ? 'class_standing'
            : (in_array('written_work', $componentKeys, true) ? 'written_work' : ($componentKeys[0] ?? 'written_work'));
        $defaultPtGroup = in_array('performance_task', $componentKeys, true)
            ? 'performance_task'
            : $defaultActivityGroup;
        $defaultExamGroup = in_array('exam', $componentKeys, true)
            ? 'exam'
            : (in_array('quarterly_assessment', $componentKeys, true) ? 'quarterly_assessment' : $defaultActivityGroup);

        $examsSynced = 0;
        $assignmentsSynced = 0;
        $tasksSynced = 0;

        $candidateTerms = array_values(array_unique(array_filter([
            mb_strtolower(trim((string) $sheet->term)),
            Section::normalizeTermKey((string) $sheet->term),
        ])));

        // 1. Sync Exams matching this section & term
        $exams = Exam::query()
            ->with('parts:id,exam_id,points')
            ->where('section_id', $section->id)
            ->when(
                $candidateTerms !== [],
                fn ($q) => $this->whereTermMatches($q, $candidateTerms),
                fn ($q) => $q->whereRaw('1 = 0'),
            )
            ->orderBy('id')
            ->get();

        foreach ($exams as $exam) {
            $maxPoints = (float) $exam->parts->sum('points');
            if ($maxPoints <= 0) {
                $maxPoints = 100.0;
            }

            $colKey = $this->upsertLinkedColumn($columns, [
                'source_type' => 'exam',
                'source_id' => (int) $exam->id,
                'title' => $exam->title,
                'task_type' => $isCollege ? 'Major Exam' : 'Quarterly Assessment',
                'weight_group' => $defaultExamGroup,
                'max_points' => $maxPoints,
            ]);

            $scoresByUser = ExamSubmission::query()
                ->where('exam_id', $exam->id)
                ->whereNotNull('score')
                ->selectRaw('user_id, SUM(score) as total_score')
                ->groupBy('user_id')
                ->pluck('total_score', 'user_id')
                ->all();

            $this->applyScoresToRows($rows, $columns, $colKey, $scoresByUser);
            $examsSynced++;
        }

        // 2. Sync Assignments matching this section & term
        $assignments = Assignment::query()
            ->where(function ($q) use ($section): void {
                $q->whereHas('sections', fn ($sq) => $sq->where('sections.id', $section->id))
                    ->orWhereDoesntHave('sections');
            })
            ->when(
                $candidateTerms !== [],
                fn ($q) => $this->whereTermMatches($q, $candidateTerms),
                fn ($q) => $q->whereRaw('1 = 0'),
            )
            ->orderBy('id')
            ->get();

        $sectionUserIds = $section->users()->pluck('users.id')->all();

        foreach ($assignments as $assignment) {
            $maxPoints = max(1.0, (float) ($assignment->points_possible ?? 100));

            $colKey = $this->upsertLinkedColumn($columns, [
                'source_type' => 'assignment',
                'source_id' => (int) $assignment->id,
                'title' => $assignment->title,
                'task_type' => 'Assignment',
                'weight_group' => $defaultActivityGroup,
                'max_points' => $maxPoints,
            ]);

            $scoresByUser = Submission::query()
                ->where('assignment_id', $assignment->id)
                ->whereNotNull('points')
                ->when($sectionUserIds !== [], fn ($q) => $q->whereIn('user_id', $sectionUserIds))
                ->pluck('points', 'user_id')
                ->all();

            $this->applyScoresToRows($rows, $columns, $colKey, $scoresByUser);
            $assignmentsSynced++;
        }

        // 3. Sync ActivityTasks (Performance Tasks / Activities) for this section & term
        $existingTaskIdsOnSheet = collect($columns)
            ->filter(fn (array $c): bool => ($c['source_type'] ?? null) !== 'activity_task' && ! empty($c['activity_task_id']))
            ->pluck('activity_task_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $tasks = ActivityTask::query()
            ->where('section_id', $section->id)
            ->when(
                $candidateTerms !== [],
                fn ($q) => $this->whereTermMatches($q, $candidateTerms),
                fn ($q) => $q->whereRaw('1 = 0'),
            )
            ->when($existingTaskIdsOnSheet !== [], fn ($q) => $q->whereNotIn('id', $existingTaskIdsOnSheet))
            ->orderBy('id')
            ->get();

        foreach ($tasks as $task) {
            $isPt = str_contains(mb_strtolower((string) $task->task_type), 'performance')
                || str_contains(mb_strtolower((string) $task->task_type), 'lab')
                || str_contains(mb_strtolower((string) $task->task_type), 'project');

            $colKey = $this->upsertLinkedColumn($columns, [
                'source_type' => 'activity_task',
                'source_id' => (int) $task->id,
                'activity_task_id' => (int) $task->id,
                'title' => $task->title,
                'task_type' => (string) ($task->task_type ?: 'Performance Task'),
                'weight_group' => $isPt ? $defaultPtGroup : $defaultActivityGroup,
                'max_points' => max(1.0, (float) $task->max_points),
            ]);

            $scoresByUser = ActivityTaskScore::query()
                ->where('activity_task_id', $task->id)
                ->whereNotNull('score')
                ->pluck('score', 'user_id')
                ->all();

            $this->applyScoresToRows($rows, $columns, $colKey, $scoresByUser);
            $tasksSynced++;
        }

        $rows = $this->engine->recalculateRows($formulaSpec, $columns, $rows);

        return [
            'columns' => array_values($columns),
            'rows' => array_values($rows),
            'exams_synced' => $examsSynced,
            'assignments_synced' => $assignmentsSynced,
            'tasks_synced' => $tasksSynced,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $columns
     * @param  array<string, mixed>  $spec
     */
    private function upsertLinkedColumn(array &$columns, array $spec): string
    {
        foreach ($columns as $idx => $col) {
            if (
                ($col['source_type'] ?? null) === $spec['source_type']
                && (int) ($col['source_id'] ?? 0) === (int) $spec['source_id']
            ) {
                $columns[$idx]['title'] = $spec['title'];
                $columns[$idx]['max_points'] = $spec['max_points'];
                $columns[$idx]['task_type'] = $spec['task_type'];

                return (string) $col['key'];
            }
        }

        $key = $spec['source_type'].'_'.$spec['source_id'].'_'.Str::lower(Str::random(4));
        $columns[] = [
            'key' => $key,
            'col_letter' => '',
            'source_type' => $spec['source_type'],
            'source_id' => $spec['source_id'],
            'title' => $spec['title'],
            'task_type' => $spec['task_type'],
            'weight_group' => $spec['weight_group'],
            'max_points' => $spec['max_points'],
            'activity_task_id' => $spec['activity_task_id'] ?? null,
        ];

        return $key;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $columns
     * @param  array<int|string, mixed>  $scoresByUser
     */
    private function applyScoresToRows(array &$rows, array $columns, string $colKey, array $scoresByUser): void
    {
        $rowIndexByUserId = [];
        foreach ($rows as $idx => $row) {
            if (! array_key_exists($colKey, $row['scores'] ?? [])) {
                $rows[$idx]['scores'][$colKey] = null;
            }
            if (! empty($row['user_id'])) {
                $rowIndexByUserId[(int) $row['user_id']] = $idx;
            }
        }

        $missingUserIds = array_diff(
            array_map(fn ($id): int => (int) $id, array_keys($scoresByUser)),
            array_keys($rowIndexByUserId),
        );

        $usersById = $missingUserIds !== []
            ? User::query()->whereIn('id', $missingUserIds)->pluck('name', 'id')->all()
            : [];

        foreach ($scoresByUser as $userId => $score) {
            $uid = (int) $userId;
            if (! is_numeric($score)) {
                continue;
            }

            if (isset($rowIndexByUserId[$uid])) {
                $rows[$rowIndexByUserId[$uid]]['scores'][$colKey] = (float) $score;

                continue;
            }

            if (! isset($usersById[$uid])) {
                continue;
            }

            $blankScores = [];
            foreach ($columns as $col) {
                $blankScores[(string) $col['key']] = null;
            }
            $blankScores[$colKey] = (float) $score;

            $rows[] = [
                'row_id' => (string) Str::uuid(),
                'raw_name' => (string) $usersById[$uid],
                'student_id_code' => null,
                'user_id' => $uid,
                'matched_name' => (string) $usersById[$uid],
                'match_confidence' => 100,
                'scores' => $blankScores,
                'initial_grade' => null,
                'computed_grade' => null,
                'excel_cached_grade' => null,
                'delta_warning' => false,
            ];
            $rowIndexByUserId[$uid] = count($rows) - 1;
        }
    }

    /**
     * Match normalized term candidates against a query's `term` column.
     *
     * @param  Builder<Model>  $query
     * @param  list<string>  $candidateTerms
     */
    private function whereTermMatches(Builder $query, array $candidateTerms): void
    {
        $query->where(function (Builder $q) use ($candidateTerms): void {
            foreach ($candidateTerms as $index => $candidate) {
                if ($index === 0) {
                    $q->whereRaw('LOWER(TRIM(term)) = ?', [$candidate]);
                } else {
                    $q->orWhereRaw('LOWER(TRIM(term)) = ?', [$candidate]);
                }
            }
        });
    }
}
