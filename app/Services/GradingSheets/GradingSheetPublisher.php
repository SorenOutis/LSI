<?php

namespace App\Services\GradingSheets;

use App\Models\ActivityTask;
use App\Models\ActivityTaskScore;
use App\Models\Grade;
use App\Models\GradingSheet;
use App\Models\Section;
use Illuminate\Support\Facades\DB;

class GradingSheetPublisher
{
    public function __construct(
        private readonly GradingFormulaEngine $engine,
    ) {}

    /**
     * Publish a draft (or re-publish an updated) grading sheet into live student grades
     * and/or per-activity ActivityTask / ActivityTaskScore records.
     *
     * @return array{
     *     grades_synced: int,
     *     tasks_synced: int,
     *     scores_synced: int,
     *     skipped_unmatched: int,
     * }
     */
    public function publish(
        GradingSheet $sheet,
        bool $syncGrades = true,
        bool $syncActivities = true,
    ): array {
        $section = $sheet->section_id
            ? Section::withoutGlobalScope('workspace')->find($sheet->section_id)
            : null;
        $subjectName = $section?->name ?? $sheet->title;
        $activityTerm = Section::activityTermForPeriod($sheet->term) ?: (string) $sheet->term;
        $formulaSpec = is_array($sheet->formula_spec) ? $sheet->formula_spec : [];
        $columns = is_array($sheet->columns) ? $sheet->columns : [];
        $rows = $this->engine->recalculateRows(
            $formulaSpec,
            $columns,
            is_array($sheet->rows) ? $sheet->rows : [],
        );

        $gradesSynced = 0;
        $tasksSynced = 0;
        $scoresSynced = 0;
        $skippedUnmatched = 0;
        $activeUserIds = collect($rows)
            ->pluck('user_id')
            ->filter(fn (mixed $id): bool => is_numeric($id) && (int) $id > 0)
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
        $previouslyTrackedUserIds = array_merge(
            (array) ($sheet->publish_options['pending_removed_user_ids'] ?? []),
            (array) ($sheet->publish_options['synced_user_ids'] ?? []),
        );
        $removedUserIds = array_values(array_diff(
            array_values(array_unique(array_filter(array_map('intval', $previouslyTrackedUserIds), fn (int $id): bool => $id > 0))),
            $activeUserIds,
        ));
        $originalColumns = is_array($sheet->getOriginal('columns')) ? $sheet->getOriginal('columns') : [];
        $previousTaskIds = array_values(array_unique(array_filter(array_map(
            'intval',
            array_merge(
                (array) ($sheet->publish_options['pending_removed_task_ids'] ?? []),
                (array) ($sheet->publish_options['synced_task_ids'] ?? []),
                collect($originalColumns)->pluck('activity_task_id')->all(),
            ),
        ), fn (int $id): bool => $id > 0)));

        DB::transaction(function () use (
            $sheet,
            $section,
            $subjectName,
            $activityTerm,
            $syncGrades,
            $syncActivities,
            &$columns,
            $rows,
            $activeUserIds,
            $removedUserIds,
            $previousTaskIds,
            &$gradesSynced,
            &$tasksSynced,
            &$scoresSynced,
            &$skippedUnmatched,
        ): void {
            $taskIdsByColKey = [];

            if ($syncActivities) {
                $termCandidates = array_values(array_unique(array_filter([
                    $activityTerm,
                    (string) $sheet->term,
                ])));

                foreach ($columns as $idx => $col) {
                    // Columns pulled directly from Exams or Assignments already live in those tables — don't duplicate them into ActivityTask.
                    if (in_array($col['source_type'] ?? null, ['exam', 'assignment'], true)) {
                        continue;
                    }

                    $colTitle = (string) ($col['title'] ?? 'Activity '.($idx + 1));
                    $existingId = $col['activity_task_id'] ?? null;
                    $task = $existingId
                        ? ActivityTask::query()->find($existingId)
                        : null;

                    if (! $task) {
                        $task = ActivityTask::query()
                            ->where('section_id', $sheet->section_id)
                            ->where('title', $colTitle)
                            ->whereIn('term', $termCandidates)
                            ->first();
                    }

                    if (! $task) {
                        $task = new ActivityTask([
                            'section_id' => $sheet->section_id,
                            'term' => $activityTerm,
                            'title' => $colTitle,
                        ]);
                    }

                    $task->workspace_id = $sheet->workspace_id;
                    $task->admin_id = $sheet->admin_id ?? auth()->id();
                    $task->section_id = $sheet->section_id;
                    $task->term = $activityTerm;
                    $task->title = $colTitle;
                    $task->task_type = (string) ($col['task_type'] ?? 'Activity');
                    $task->max_points = max(1.0, (float) ($col['max_points'] ?? 100));
                    $task->save();

                    $columns[$idx]['activity_task_id'] = (int) $task->id;
                    $taskIdsByColKey[(string) $col['key']] = (int) $task->id;
                    $tasksSynced++;
                }
            }

            foreach ($rows as $row) {
                $userId = $row['user_id'] ?? null;
                if (! $userId) {
                    $skippedUnmatched++;

                    continue;
                }

                // Ensure manually linked student accounts are enrolled in this section so their grades/activities appear.
                if ($section) {
                    $section->users()->syncWithoutDetaching(
                        $section->season_id ? [(int) $userId => ['season_id' => $section->season_id]] : [(int) $userId]
                    );
                }

                if ($syncGrades && isset($row['computed_grade']) && is_numeric($row['computed_grade'])) {
                    Grade::query()->updateOrCreate(
                        [
                            'user_id' => (int) $userId,
                            'section_id' => $sheet->section_id,
                            'period' => $sheet->term,
                        ],
                        [
                            'workspace_id' => $sheet->workspace_id,
                            'admin_id' => $sheet->admin_id ?? auth()->id(),
                            'subject' => $subjectName,
                            'score' => (float) $row['computed_grade'],
                            'max_score' => 100,
                        ],
                    );
                    $gradesSynced++;
                }

                if ($syncActivities) {
                    $scores = is_array($row['scores'] ?? null) ? $row['scores'] : [];
                    foreach ($taskIdsByColKey as $colKey => $taskId) {
                        $rawScore = $scores[$colKey] ?? null;
                        if ($rawScore === null || $rawScore === '' || ! is_numeric($rawScore)) {
                            ActivityTaskScore::query()
                                ->where('activity_task_id', $taskId)
                                ->where('user_id', (int) $userId)
                                ->delete();

                            continue;
                        }

                        ActivityTaskScore::query()->updateOrCreate(
                            [
                                'activity_task_id' => $taskId,
                                'user_id' => (int) $userId,
                            ],
                            [
                                'score' => (float) $rawScore,
                                'is_missed' => false,
                                'graded_by' => $sheet->admin_id ?? auth()->id(),
                            ],
                        );
                        $scoresSynced++;
                    }
                }
            }

            if ($syncActivities && $taskIdsByColKey !== []) {
                $syncedTaskIds = array_values($taskIdsByColKey);
                $staleScoresQuery = ActivityTaskScore::query()->whereIn('activity_task_id', $syncedTaskIds);
                if ($activeUserIds !== []) {
                    $staleScoresQuery->whereNotIn('user_id', $activeUserIds);
                }
                $staleScoresQuery->delete();
            }

            if ($syncActivities) {
                $removedTaskIds = array_values(array_diff($previousTaskIds, array_values($taskIdsByColKey)));
                if ($removedTaskIds !== []) {
                    ActivityTaskScore::query()->whereIn('activity_task_id', $removedTaskIds)->delete();
                    ActivityTask::query()->whereIn('id', $removedTaskIds)->delete();
                }
            }

            if ($syncGrades && $removedUserIds !== [] && $sheet->section_id) {
                Grade::query()
                    ->where('section_id', $sheet->section_id)
                    ->where('period', $sheet->term)
                    ->whereIn('user_id', $removedUserIds)
                    ->delete();

                $recorderId = $sheet->admin_id ?? auth()->id();
                if ($sheet->school_level === Section::SCHOOL_LEVEL_COLLEGE) {
                    $ffgSync = app(CollegeFfgSyncService::class);
                    foreach ($removedUserIds as $removedUid) {
                        $ffgSync->syncForStudent($removedUid, (int) $sheet->section_id, $recorderId);
                    }
                } elseif ($sheet->school_level === Section::SCHOOL_LEVEL_SENIOR_HIGH) {
                    $semKey = str_starts_with(Section::normalizeTermKey((string) $sheet->term), 'second semester')
                        ? 'second_semester'
                        : 'first_semester';
                    $shsSync = app(ShsSemestralSyncService::class);
                    foreach ($removedUserIds as $removedUid) {
                        $shsSync->syncForStudent($removedUid, (int) $sheet->section_id, $semKey, $recorderId);
                    }
                }
            }

            $sheet->columns = $columns;
            $sheet->rows = $rows;
            $sheet->status = GradingSheet::STATUS_PUBLISHED;
            $sheet->publish_options = [
                'sync_grades' => $syncGrades,
                'sync_activities' => $syncActivities,
                'synced_user_ids' => $activeUserIds,
                'pending_removed_user_ids' => [],
                'synced_task_ids' => array_values($taskIdsByColKey),
                'pending_removed_task_ids' => [],
            ];
            $sheet->published_at = now();
            $sheet->save();
        });

        return [
            'grades_synced' => $gradesSynced,
            'tasks_synced' => $tasksSynced,
            'scores_synced' => $scoresSynced,
            'skipped_unmatched' => $skippedUnmatched,
        ];
    }

    /**
     * Revert a published grading sheet back to Draft, optionally removing previously synced records.
     */
    public function unpublish(GradingSheet $sheet, bool $removeSyncedRecords = false): void
    {
        DB::transaction(function () use ($sheet, $removeSyncedRecords): void {
            if ($removeSyncedRecords) {
                $columns = is_array($sheet->columns) ? $sheet->columns : [];
                $taskIds = collect($columns)
                    ->pluck('activity_task_id')
                    ->filter()
                    ->map(fn ($id): int => (int) $id)
                    ->values()
                    ->all();

                if ($taskIds !== []) {
                    ActivityTaskScore::query()->whereIn('activity_task_id', $taskIds)->delete();
                    ActivityTask::query()->whereIn('id', $taskIds)->delete();
                }

                $columns = array_map(function (array $col): array {
                    $col['activity_task_id'] = null;

                    return $col;
                }, $columns);
                $sheet->columns = $columns;

                $userIds = collect($sheet->rows ?? [])
                    ->pluck('user_id')
                    ->filter()
                    ->map(fn ($id): int => (int) $id)
                    ->values()
                    ->all();

                if ($userIds !== []) {
                    Grade::query()
                        ->where('section_id', $sheet->section_id)
                        ->where('period', $sheet->term)
                        ->whereIn('user_id', $userIds)
                        ->delete();
                }
            }

            $sheet->status = GradingSheet::STATUS_DRAFT;
            $sheet->published_at = null;
            $sheet->save();
        });
    }

    /**
     * Restore a single student's Grade record back to the calculated score from its section's Grading Sheet.
     */
    public function restoreStudentGrade(Grade $grade): ?float
    {
        if (! $grade->section_id || blank($grade->period)) {
            return null;
        }

        $sheet = GradingSheet::query()
            ->where('section_id', $grade->section_id)
            ->where('term', $grade->period)
            ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [GradingSheet::STATUS_PUBLISHED])
            ->latest('updated_at')
            ->first();

        if (! $sheet) {
            return null;
        }

        $formulaSpec = is_array($sheet->formula_spec) ? $sheet->formula_spec : [];
        $columns = is_array($sheet->columns) ? $sheet->columns : [];
        $rows = is_array($sheet->rows) ? $sheet->rows : [];

        foreach ($rows as $row) {
            if ((int) ($row['user_id'] ?? 0) !== (int) $grade->user_id) {
                continue;
            }

            $recalculated = $this->engine->recalculateRow($formulaSpec, $columns, $row);
            if (! isset($recalculated['computed_grade']) || ! is_numeric($recalculated['computed_grade'])) {
                return null;
            }

            $restoredScore = (float) $recalculated['computed_grade'];
            $grade->update([
                'score' => $restoredScore,
                'max_score' => 100,
            ]);

            return $restoredScore;
        }

        return null;
    }
}
