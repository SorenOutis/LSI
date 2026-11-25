<?php

namespace App\Services\GradingSheets;

use App\Models\Assignment;
use App\Models\Exam;
use App\Models\ExamSubmission;
use App\Models\Grade;
use App\Models\GradingSheet;
use App\Models\Section;
use App\Models\Submission;
use App\Models\User;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GradingSheetAutoSyncService
{
    public function __construct(
        private readonly GradingFormulaEngine $engine,
        private readonly PlatformScoreSyncService $platformSync,
    ) {}

    /**
     * Automatically sync a student's total Exam score into matching Grading Sheets
     * and recalculate live `/grades` if the sheet is already Published.
     */
    public function syncExamSubmission(ExamSubmission $submission): void
    {
        if (! $submission->exam_id || ! $submission->user_id) {
            return;
        }

        $exam = Exam::withoutGlobalScope('workspace')
            ->with([
                'parts' => fn ($query) => $query->select(['id', 'exam_id', 'exam_set_id', 'points', 'questions']),
            ])
            ->find($submission->exam_id);

        if (
            ! $exam
            || ! $exam->section_id
            || blank($exam->term)
            || $exam->status === 'draft'
            || $exam->grading_component === 'exclude'
        ) {
            return;
        }

        $scoredParts = ExamSubmission::query()
            ->where('exam_id', $exam->id)
            ->where('user_id', $submission->user_id)
            ->whereNotNull('score')
            ->get(['score']);

        $score = $scoredParts->isNotEmpty()
            ? round((float) $scoredParts->sum('score'), 2)
            : null;

        $this->syncSourceScoreIntoMatchingSheets(
            sectionId: (int) $exam->section_id,
            term: (string) $exam->term,
            sourceType: 'exam',
            sourceId: (int) $exam->id,
            title: (string) $exam->title,
            userId: (int) $submission->user_id,
            score: $score,
            resolveColumnSpec: fn (array $formulaSpec, bool $isCollege): array => $this->platformSync->resolveExamColumnSpec(
                $exam,
                $formulaSpec,
                $isCollege,
                (int) $submission->user_id,
            ),
        );
    }

    /**
     * Automatically sync a graded Assignment score into matching Grading Sheets
     * and recalculate live `/grades` if the sheet is already Published.
     */
    public function syncAssignmentSubmission(Submission $submission, bool $deleted = false): void
    {
        if (! $submission->assignment_id || ! $submission->user_id) {
            return;
        }

        $isGraded = $submission->status === 'Graded'
            || (is_numeric($submission->points) && (float) $submission->points > 0);

        if (! $deleted && ! $isGraded && ! $submission->wasChanged('points') && ! $submission->wasChanged('status')) {
            return;
        }

        $score = ($deleted || ! $isGraded || $submission->points === null)
            ? null
            : round((float) $submission->points, 2);

        $assignment = Assignment::withoutGlobalScope('workspace')
            ->with([
                'sections' => fn ($query) => $query->withoutGlobalScope('workspace')->select(['sections.id']),
            ])
            ->find($submission->assignment_id);

        if (! $assignment || blank($assignment->term) || $assignment->grading_component === 'exclude') {
            return;
        }

        $assignedSectionIds = $assignment->sections
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

        if ($assignedSectionIds === []) {
            return;
        }

        $enrolledIds = DB::table('section_user')
            ->where('user_id', (int) $submission->user_id)
            ->whereIn('section_id', $assignedSectionIds)
            ->pluck('section_id')
            ->map(fn ($id): int => (int) $id)
            ->values()
            ->all();

        $targetSectionIds = $enrolledIds !== []
            ? $enrolledIds
            : (count($assignedSectionIds) === 1 ? $assignedSectionIds : []);

        if ($targetSectionIds === []) {
            return;
        }

        foreach ($targetSectionIds as $sectionId) {
            $this->syncSourceScoreIntoMatchingSheets(
                sectionId: $sectionId,
                term: (string) $assignment->term,
                sourceType: 'assignment',
                sourceId: (int) $assignment->id,
                title: (string) $assignment->title,
                userId: (int) $submission->user_id,
                score: $score,
                resolveColumnSpec: fn (array $formulaSpec, bool $isCollege): array => $this->platformSync->resolveAssignmentColumnSpec(
                    $assignment,
                    $formulaSpec,
                    $isCollege,
                ),
            );
        }
    }

    /**
     * Atomically upsert the source-linked column and student score on every matching
     * GradingSheet (Draft or Published), recalculating and cascading live grades on Published sheets.
     *
     * @param  Closure(array<string, mixed>, bool): array{task_type: string, weight_group: string, max_points: float}  $resolveColumnSpec
     */
    private function syncSourceScoreIntoMatchingSheets(
        int $sectionId,
        string $term,
        string $sourceType,
        int $sourceId,
        string $title,
        int $userId,
        ?float $score,
        Closure $resolveColumnSpec,
    ): void {
        $normalizedTerm = Section::normalizeTermKey($term);
        if ($normalizedTerm === '') {
            return;
        }

        DB::transaction(function () use (
            $sectionId,
            $normalizedTerm,
            $sourceType,
            $sourceId,
            $title,
            $userId,
            $score,
            $resolveColumnSpec,
        ): void {
            $sheets = GradingSheet::withoutGlobalScope('workspace')
                ->with('section')
                ->where('section_id', $sectionId)
                ->lockForUpdate()
                ->get()
                ->filter(fn (GradingSheet $sheet): bool => Section::normalizeTermKey((string) $sheet->term) === $normalizedTerm);

            if ($sheets->isEmpty()) {
                return;
            }

            foreach ($sheets as $sheet) {
                $formulaSpec = is_array($sheet->formula_spec) ? $sheet->formula_spec : [];
                $columns = is_array($sheet->columns) ? array_values($sheet->columns) : [];
                $rows = is_array($sheet->rows) ? array_values($sheet->rows) : [];
                $isCollege = $sheet->school_level === Section::SCHOOL_LEVEL_COLLEGE;

                $colIndex = null;
                foreach ($columns as $idx => $col) {
                    if (
                        ($col['source_type'] ?? null) === $sourceType
                        && (int) ($col['source_id'] ?? 0) === $sourceId
                    ) {
                        $colIndex = $idx;
                        break;
                    }
                }

                $colSpec = $resolveColumnSpec($formulaSpec, $isCollege);

                if ($colIndex === null) {
                    if ($score === null) {
                        continue;
                    }

                    $colKey = $sourceType.'_'.$sourceId.'_'.Str::lower(Str::random(4));
                    $columns[] = [
                        'key' => $colKey,
                        'col_letter' => '',
                        'source_type' => $sourceType,
                        'source_id' => $sourceId,
                        'title' => $title,
                        'task_type' => $colSpec['task_type'],
                        'weight_group' => $colSpec['weight_group'],
                        'max_points' => $colSpec['max_points'],
                        'activity_task_id' => null,
                    ];

                    foreach ($rows as $rIdx => $row) {
                        if (! is_array($row['scores'] ?? null)) {
                            $rows[$rIdx]['scores'] = [];
                        }
                        if (! array_key_exists($colKey, $rows[$rIdx]['scores'])) {
                            $rows[$rIdx]['scores'][$colKey] = null;
                        }
                    }
                } else {
                    $colKey = (string) $columns[$colIndex]['key'];
                    $columns[$colIndex]['title'] = $title;
                    $columns[$colIndex]['max_points'] = $colSpec['max_points'];
                }

                $rowIndex = null;
                foreach ($rows as $rIdx => $row) {
                    if ((int) ($row['user_id'] ?? 0) === $userId) {
                        $rowIndex = $rIdx;
                        break;
                    }
                }

                if ($rowIndex !== null) {
                    $rows[$rowIndex]['scores'][$colKey] = $score;
                } elseif ($score !== null) {
                    $user = User::query()->find($userId, ['id', 'name']);
                    if ($user) {
                        $blankScores = [];
                        foreach ($columns as $col) {
                            $blankScores[(string) $col['key']] = null;
                        }
                        $blankScores[$colKey] = $score;

                        $rows[] = [
                            'row_id' => (string) Str::uuid(),
                            'raw_name' => (string) $user->name,
                            'student_id_code' => null,
                            'user_id' => (int) $user->id,
                            'matched_name' => (string) $user->name,
                            'match_confidence' => 100,
                            'scores' => $blankScores,
                            'initial_grade' => null,
                            'computed_grade' => null,
                            'excel_cached_grade' => null,
                            'delta_warning' => false,
                        ];
                    }
                }

                $recalculated = $this->engine->recalculateRows($formulaSpec, $columns, $rows);

                $sheet->columns = array_values($columns);
                $sheet->rows = array_values($recalculated);
                $sheet->save();

                if ($sheet->isPublished() && ($sheet->publish_options['sync_grades'] ?? true)) {
                    $studentRow = collect($recalculated)->first(
                        fn (array $row): bool => (int) ($row['user_id'] ?? 0) === $userId
                    );

                    if (
                        is_array($studentRow)
                        && isset($studentRow['computed_grade'])
                        && is_numeric($studentRow['computed_grade'])
                    ) {
                        Grade::withoutGlobalScope('workspace')->updateOrCreate(
                            [
                                'user_id' => $userId,
                                'section_id' => $sheet->section_id,
                                'period' => $sheet->term,
                            ],
                            [
                                'workspace_id' => $sheet->workspace_id,
                                'admin_id' => $sheet->admin_id,
                                'subject' => $sheet->section?->name ?? $sheet->title,
                                'score' => (float) $studentRow['computed_grade'],
                                'max_score' => 100,
                            ],
                        );
                    }
                }
            }
        });
    }
}
