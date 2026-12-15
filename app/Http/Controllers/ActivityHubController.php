<?php

namespace App\Http\Controllers;

use App\Enums\AssignmentStatus;
use App\Models\ActivityTask;
use App\Models\ActivityTaskScore;
use App\Models\Assignment;
use App\Models\Exam;
use App\Models\ExamPart;
use App\Models\ExamSubmission;
use App\Models\GradingSheet;
use App\Models\Season;
use App\Models\Section;
use App\Models\Submission;
use App\Models\User;
use App\Services\ExamSetAssignmentService;
use App\Services\GradingSheets\GradingFormulaEngine;
use App\Services\StudentAssignmentService;
use App\Support\ExamPartSerializer;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Pagination\Cursor;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class ActivityHubController extends Controller
{
    public function __construct(
        protected ExamSetAssignmentService $examSets,
        protected GradingFormulaEngine $formulaEngine,
    ) {}

    public function index(Request $request, StudentAssignmentService $studentAssignments): Response
    {
        $user = $request->user();
        $examPage = $this->examPage($user, $request->query('cursor'));

        // The card grid is cursor-paginated, but the overview tiles and the
        // section tab bar describe the *whole* catalogue. Deriving them from
        // `$examPage` capped both at the first 24 exams: the counters froze at
        // 24 and any section whose exams all sat past the first page never got
        // a tab at all, so those exams were unreachable from the hub.
        $summary = $this->hubSummary($user);
        $activityScores = $this->activityScores($user);
        $userSections = $user->sections()->withoutGlobalScope('workspace')->get(['sections.id', 'sections.activity_record_enabled']);
        $matchedSheetSectionIds = $this->matchedPublishedSheetSectionIds($user, $userSections->pluck('id')->all());
        if ($matchedSheetSectionIds !== []) {
            $extraSections = Section::withoutGlobalScope('workspace')
                ->whereIn('id', $matchedSheetSectionIds)
                ->get(['id', 'activity_record_enabled']);
            $userSections = $userSections->concat($extraSections);
        }
        $activityRecordEnabled = $user->is_admin
            || ($userSections->isEmpty() ? true : $userSections->contains(fn ($s) => (bool) $s->activity_record_enabled));

        $sectionTabs = collect([
            ['key' => 'all', 'label' => 'All sections', 'count' => $summary['total']],
        ])->merge(collect($summary['sections'])->map(fn (int $count, string $name) => [
            'key' => $name,
            'label' => $name,
            'count' => $count,
        ])->values())->values()->all();

        return Inertia::render('Activities/Index', [
            'examsBySeason' => $examPage['data'],
            'examPagination' => $examPage['meta'],
            'sectionTabs' => $sectionTabs,
            'hubStats' => [
                'exams' => [
                    'total' => $summary['total'],
                    'pending' => $summary['pending'],
                    'completed' => $summary['completed'],
                ],
            ],
            'assignments' => $studentAssignments->forUser($user),
            'activityScores' => $activityScores,
            'activityRecordEnabled' => $activityRecordEnabled,
            'initialTab' => $request->query('tab', 'exams'),
        ]);
    }

    /**
     * Totals + per-section counts across every exam the student can see, not
     * just the page currently rendered.
     *
     * `is_locked` / `has_submissions` are recomputed here with the exact same
     * rule `examPage()` applies per card, so the overview tiles can never
     * disagree with the cards underneath them. That rule goes through
     * `isEffectivelyClosed()`, which needs `ends_at`: an exam whose scheduled
     * window has ended is closed on the card even if the teacher never
     * flipped the status, and must not be counted as "Pending" up top.
     *
     * @return array{total: int, pending: int, completed: int, sections: array<string, int>}
     */
    private function hubSummary(User $user): array
    {
        $exams = $this->visibleExams($user)
            ->select(['exams.id', 'exams.status', 'exams.section_id', 'exams.ends_at'])
            ->with('section:id,name')
            ->get();

        // An exam can ship as several interchangeable sets, so a student's
        // progress is measured against the set they were handed — not against
        // every set the teacher wrote.
        $summaries = $this->examSets->summariesFor($user, $exams->pluck('id')->all());

        // One row per exam the student has attempted. `submission_rows` mirrors
        // the `isNotEmpty()` check `examPage()` uses for `has_submissions`, and
        // `submitted_parts` mirrors its `unique('exam_part_id')->count()`, so
        // the tiles and the cards cannot disagree.
        $submissionTotals = ExamSubmission::query()
            ->where('user_id', $user->id)
            ->whereIn('exam_id', $exams->pluck('id'))
            ->groupBy('exam_id')
            ->selectRaw('exam_id, COUNT(*) as submission_rows, COUNT(DISTINCT exam_part_id) as submitted_parts')
            ->get()
            ->keyBy('exam_id');

        $pending = 0;
        $completed = 0;

        foreach ($exams as $exam) {
            $totalParts = (int) ($summaries[$exam->id]['total_parts'] ?? 0);
            $totals = $submissionTotals->get($exam->id);
            $submitted = (int) ($totals->submitted_parts ?? 0);
            $hasSubmissions = (int) ($totals->submission_rows ?? 0) > 0;
            $isLocked = ($submitted === $totalParts && $totalParts > 0) || $exam->isEffectivelyClosed();

            if (! $isLocked) {
                $pending++;
            }

            if ($isLocked && $hasSubmissions) {
                $completed++;
            }
        }

        return [
            'total' => $exams->count(),
            'pending' => $pending,
            'completed' => $completed,
            'sections' => $exams
                ->map(fn (Exam $exam) => $exam->section?->name)
                ->filter()
                ->countBy()
                ->sortKeys()
                ->all(),
        ];
    }

    /**
     * Find section IDs where the student has a matched row on a published GradingSheet
     * even if they are not yet attached in `section_user`.
     *
     * @param  array<int, int|string>  $excludeSectionIds
     * @return list<int>
     */
    private function matchedPublishedSheetSectionIds(User $user, array $excludeSectionIds = []): array
    {
        $excluded = array_values(array_unique(array_filter(array_map('intval', $excludeSectionIds), fn (int $id): bool => $id > 0)));
        $userId = (int) $user->id;

        return GradingSheet::withoutGlobalScope('workspace')
            ->where('status', GradingSheet::STATUS_PUBLISHED)
            ->whereNotNull('section_id')
            ->when($excluded !== [], fn (Builder $query) => $query->whereNotIn('section_id', $excluded))
            ->get(['section_id', 'rows'])
            ->filter(function (GradingSheet $sheet) use ($userId): bool {
                foreach (is_array($sheet->rows) ? $sheet->rows : [] as $row) {
                    if (is_array($row) && (int) ($row['user_id'] ?? 0) === $userId) {
                        return true;
                    }
                }

                return false;
            })
            ->pluck('section_id')
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Per-activity scores for the "My Scores" drawer.
     *
     * Spans the student's whole visible catalogue (not just the current
     * cursor page) and is grouped by season in the same order `examPage()`
     * renders the grid, so the drawer reads top-to-bottom like the cards.
     *
     * When a `(section, term)` has a published `GradingSheet` with activity sync
     * enabled, rows for that `(section, term)` are built directly from the
     * published GradingSheet (`columns`, `rows`, `formula_spec`) so student scores,
     * HPS, component groupings, and computed grades match the Grading Sheet 1:1.
     *
     * @return array<int, array{seasonName: string, exams: array<int, array<string, mixed>>}>
     */
    private function activityScores(User $user): array
    {
        $exams = $this->visibleExams($user)
            ->select(['exams.id', 'exams.title', 'exams.status', 'exams.section_id', 'exams.term', 'exams.created_at', 'exams.ends_at', 'exams.starts_at'])
            ->with([
                'section' => fn ($q) => $q->withoutGlobalScope('workspace')->select(['id', 'name', 'season_id', 'school_level', 'activity_record_enabled', 'activity_record_terms']),
                'section.season' => fn ($q) => $q->withoutGlobalScope('workspace')->select(['id', 'name', 'start_date']),
            ])
            ->get();

        $userSectionIds = DB::table('section_user')
            ->where('user_id', $user->id)
            ->pluck('section_id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        $matchedSheetSectionIds = $this->matchedPublishedSheetSectionIds($user, $userSectionIds);
        $relevantSheetSectionIds = array_values(array_unique(array_merge($userSectionIds, $matchedSheetSectionIds)));

        $tasks = ! empty($userSectionIds)
            ? ActivityTask::withoutGlobalScope('workspace')
                ->whereIn('section_id', $userSectionIds)
                ->with([
                    'section' => fn ($q) => $q->withoutGlobalScope('workspace'),
                    'section.season' => fn ($q) => $q->withoutGlobalScope('workspace'),
                    'scores' => fn ($q) => $q->where('user_id', $user->id),
                ])
                ->get()
            : collect();

        $assignments = ! empty($userSectionIds)
            ? Assignment::withoutGlobalScope('workspace')
                ->visibleToSections($userSectionIds)
                ->with([
                    'sections' => fn ($q) => $q->withoutGlobalScope('workspace')
                        ->whereIn('sections.id', $userSectionIds)
                        ->select(['sections.id', 'sections.name', 'sections.season_id', 'sections.school_level', 'sections.activity_record_enabled', 'sections.activity_record_terms']),
                    'sections.season' => fn ($q) => $q->withoutGlobalScope('workspace')->select(['id', 'name', 'start_date']),
                ])
                ->get()
            : collect();

        $allSheets = ! empty($relevantSheetSectionIds)
            ? GradingSheet::withoutGlobalScope('workspace')
                ->whereIn('section_id', $relevantSheetSectionIds)
                ->orderByRaw('CASE WHEN status = ? THEN 0 ELSE 1 END', [GradingSheet::STATUS_PUBLISHED])
                ->latest('published_at')
                ->latest('updated_at')
                ->latest('id')
                ->get(['id', 'section_id', 'school_level', 'term', 'status', 'formula_spec', 'columns', 'rows', 'publish_options', 'published_at'])
            : collect();

        if ($exams->isEmpty() && $tasks->isEmpty() && $assignments->isEmpty() && $allSheets->isEmpty()) {
            return [];
        }

        /** @var array<string, GradingSheet> $activePublishedSheetByScope */
        $activePublishedSheetByScope = [];
        /** @var array<string, list<int>> $draftTaskIdsByScope */
        $draftTaskIdsByScope = [];

        foreach ($allSheets as $sheet) {
            $normalizedTerm = Section::normalizeTermKey((string) $sheet->term);
            if (! $sheet->section_id || $normalizedTerm === '') {
                continue;
            }

            $scopeKey = $sheet->section_id.'|'.$normalizedTerm;
            if ($sheet->isPublished() && ($sheet->publish_options['sync_activities'] ?? true)) {
                if (! isset($activePublishedSheetByScope[$scopeKey])) {
                    $activePublishedSheetByScope[$scopeKey] = $sheet;
                }
            } elseif (! isset($activePublishedSheetByScope[$scopeKey])) {
                foreach (is_array($sheet->columns) ? $sheet->columns : [] as $col) {
                    if (! empty($col['activity_task_id']) && is_numeric($col['activity_task_id'])) {
                        $draftTaskIdsByScope[$scopeKey][] = (int) $col['activity_task_id'];
                    }
                }
            }
        }

        $managedScopes = array_fill_keys(array_keys($activePublishedSheetByScope), true);
        $sheetRows = $this->buildSheetActivityRows($user, $activePublishedSheetByScope);

        $isManagedScope = static function (?int $sectionId, ?string $term) use ($managedScopes): bool {
            $termKey = Section::normalizeTermKey($term);
            if (! $sectionId || $termKey === '') {
                return false;
            }

            return isset($managedScopes[$sectionId.'|'.$termKey]);
        };

        $isHiddenDraftTask = static function (ActivityTask $task) use ($draftTaskIdsByScope): bool {
            $termKey = Section::normalizeTermKey($task->term);
            if (! $task->section_id || $termKey === '') {
                return false;
            }

            $draftIds = $draftTaskIdsByScope[$task->section_id.'|'.$termKey] ?? [];

            return in_array((int) $task->id, $draftIds, true);
        };

        $allSubmissions = $exams->isNotEmpty()
            ? ExamSubmission::query()
                ->where('user_id', $user->id)
                ->whereIn('exam_id', $exams->pluck('id'))
                ->get(['id', 'exam_id', 'exam_part_id', 'status', 'score', 'is_late', 'grading_failed'])
                ->groupBy('exam_id')
            : collect();

        $allParts = $exams->isNotEmpty()
            ? ExamPart::query()
                ->whereIn('exam_id', $exams->pluck('id'))
                ->get(['id', 'exam_id', 'exam_set_id', 'points', 'questions', 'sort_order'])
                ->groupBy('exam_id')
            : collect();

        $summaries = $exams->isNotEmpty()
            ? $this->examSets->summariesFor($user, $exams->pluck('id')->all())
            : [];

        $examRows = $exams
            ->filter(function (Exam $exam) use ($isManagedScope) {
                if (! $exam->section) {
                    return true;
                }

                if (! $exam->section->isTermAllowedForActivityRecord($exam->term)) {
                    return false;
                }

                return ! $isManagedScope($exam->section_id, $exam->term);
            })
            ->map(function (Exam $exam) use ($allSubmissions, $allParts, $summaries) {
                $submissions = $allSubmissions->get($exam->id, collect());
                $submittedPartsCount = $submissions->unique('exam_part_id')->count();
                $totalParts = (int) ($summaries[$exam->id]['total_parts'] ?? 0);
                $allDone = $totalParts > 0 && $submittedPartsCount >= $totalParts;

                $closedNow = $exam->isEffectivelyClosed();
                $hasSubmissions = $submissions->isNotEmpty();
                $hasLate = $submissions->contains(fn ($s) => (bool) $s->is_late);
                $isPendingReview = $submissions->contains(fn ($s) => in_array($s->status, ['pending_review', 'pending_ai'], true));

                $set = $summaries[$exam->id]['set'] ?? null;
                $parts = $this->examSets->filterParts($exam, $allParts->get($exam->id, collect()), $set);
                $totalPoints = round((float) $parts->sum(fn (ExamPart $part) => $part->totalPoints()), 2);

                $rawTotalScore = $hasSubmissions ? $submissions->sum('score') : null;
                $score = $hasSubmissions && $rawTotalScore !== null ? round((float) $rawTotalScore, 2) : null;

                if ($allDone) {
                    $state = 'completed';
                } elseif ($closedNow) {
                    $state = 'closed';
                } elseif ($hasSubmissions) {
                    $state = 'in_progress';
                } else {
                    $state = $exam->status === 'published' ? 'open' : 'draft';
                }

                $percentage = null;
                if ($totalPoints > 0 && $score !== null) {
                    $percentage = round(($score / $totalPoints) * 100, 1);
                }

                return [
                    'id' => $exam->id,
                    'title' => $exam->title,
                    'activity_type' => 'Written Work',
                    'category' => 'written',
                    'term' => $exam->term ?: 'General',
                    'section_id' => $exam->section_id,
                    'section_name' => $exam->section?->name,
                    'school_level' => $exam->section?->school_level ?? Section::SCHOOL_LEVEL_COLLEGE,
                    'season_name' => $exam->section?->season?->name ?? 'Other',
                    'season_start' => $exam->section?->season?->start_date?->getTimestamp() ?? 0,
                    'created_at' => $exam->created_at?->getTimestamp() ?? 0,
                    'sheet_order' => null,
                    'ends_at_iso' => $exam->ends_at?->toIso8601String(),
                    'score' => $score,
                    'total_points' => $totalPoints,
                    'percentage' => $percentage,
                    'submitted' => $hasSubmissions,
                    'is_missed' => $closedNow && ! $hasSubmissions,
                    'is_incomplete' => $closedNow && $hasSubmissions && ! $allDone,
                    'is_pending_review' => $hasSubmissions && $isPendingReview,
                    'submitted_parts' => $submittedPartsCount,
                    'total_parts' => $totalParts,
                    'is_late' => $hasLate,
                    'state' => $state,
                ];
            });

        $taskRows = $tasks
            ->filter(function (ActivityTask $task) use ($isManagedScope, $isHiddenDraftTask) {
                if (! $task->section) {
                    return true;
                }

                if (! $task->section->isTermAllowedForActivityRecord($task->term)) {
                    return false;
                }

                if ($isManagedScope($task->section_id, $task->term)) {
                    return false;
                }

                return ! $isHiddenDraftTask($task);
            })
            ->map(function (ActivityTask $task) {
                $userScore = $task->scores->first();
                $hasScore = $userScore !== null && $userScore->score !== null;
                $score = $hasScore ? (float) $userScore->score : null;
                $isMissed = (bool) ($userScore?->is_missed ?? false);
                $totalPoints = round((float) $task->max_points, 2);
                $pct = ($score !== null && $totalPoints > 0) ? round(($score / $totalPoints) * 100, 1) : null;

                $state = $hasScore ? 'completed' : ($isMissed ? 'closed' : 'open');

                return [
                    'id' => 'task_'.$task->id,
                    'title' => $task->title,
                    'activity_type' => $task->task_type ?: 'Performance Task',
                    'category' => 'performance',
                    'term' => $task->term ?: 'General',
                    'section_id' => $task->section_id,
                    'section_name' => $task->section?->name,
                    'school_level' => $task->section?->school_level ?? Section::SCHOOL_LEVEL_COLLEGE,
                    'season_name' => $task->section?->season?->name ?? 'Other',
                    'season_start' => $task->section?->season?->start_date?->getTimestamp() ?? 0,
                    'created_at' => $task->created_at?->getTimestamp() ?? 0,
                    'sheet_order' => null,
                    'ends_at_iso' => $task->due_date?->toIso8601String(),
                    'score' => $score,
                    'total_points' => $totalPoints,
                    'percentage' => $pct,
                    'submitted' => $hasScore,
                    'is_missed' => $isMissed,
                    'is_incomplete' => false,
                    'is_pending_review' => false,
                    'submitted_parts' => $hasScore ? 1 : 0,
                    'total_parts' => 1,
                    'is_late' => false,
                    'state' => $state,
                ];
            });

        $assignmentSubmissions = $assignments->isNotEmpty()
            ? Submission::query()
                ->where('user_id', $user->id)
                ->whereIn('assignment_id', $assignments->pluck('id'))
                ->get(['id', 'assignment_id', 'status', 'submitted', 'points', 'submitted_at', 'graded_at'])
                ->keyBy('assignment_id')
            : collect();

        $assignmentRows = $assignments->flatMap(function (Assignment $assignment) use ($assignmentSubmissions, $isManagedScope) {
            $submission = $assignmentSubmissions->get($assignment->id);
            $isSubmitted = (bool) ($submission?->submitted ?? false);
            $isGraded = $submission !== null && $submission->status === 'Graded';
            $isClosed = $assignment->status()?->value === AssignmentStatus::Closed->value;
            $isOverdue = $assignment->due_date && $assignment->due_date->isPast();
            $isMissed = ($isClosed || $isOverdue) && ! $isSubmitted;
            $score = $isGraded && $submission->points !== null ? round((float) $submission->points, 2) : null;
            $totalPoints = round((float) ($assignment->points_possible ?? 0), 2);
            $pct = ($score !== null && $totalPoints > 0) ? round(($score / $totalPoints) * 100, 1) : null;
            $isPendingReview = $isSubmitted && ! $isGraded;
            $state = $isGraded ? 'completed' : ($isSubmitted ? 'in_progress' : (($isClosed || $isOverdue) ? 'closed' : 'open'));

            return $assignment->sections
                ->filter(function (Section $section) use ($assignment, $isManagedScope): bool {
                    if (! $section->isTermAllowedForActivityRecord($assignment->term)) {
                        return false;
                    }

                    return ! $isManagedScope($section->id, $assignment->term);
                })
                ->map(function (Section $section) use (
                    $assignment,
                    $isSubmitted,
                    $isMissed,
                    $isPendingReview,
                    $score,
                    $totalPoints,
                    $pct,
                    $state
                ) {
                    return [
                        'id' => 'assignment_'.$assignment->id.'_'.$section->id,
                        'title' => $assignment->title,
                        'activity_type' => 'Assignment',
                        'category' => 'performance',
                        'term' => $assignment->term ?: 'General',
                        'section_id' => $section->id,
                        'section_name' => $section->name,
                        'school_level' => $section->school_level ?? Section::SCHOOL_LEVEL_COLLEGE,
                        'season_name' => $section->season?->name ?? 'Other',
                        'season_start' => $section->season?->start_date?->getTimestamp() ?? 0,
                        'created_at' => $assignment->created_at?->getTimestamp() ?? 0,
                        'sheet_order' => null,
                        'ends_at_iso' => $assignment->due_date?->toIso8601String(),
                        'score' => $score,
                        'total_points' => $totalPoints,
                        'percentage' => $pct,
                        'submitted' => $isSubmitted,
                        'is_missed' => $isMissed,
                        'is_incomplete' => false,
                        'is_pending_review' => $isPendingReview,
                        'submitted_parts' => $isSubmitted ? 1 : 0,
                        'total_parts' => 1,
                        'is_late' => false,
                        'state' => $state,
                    ];
                });
        });

        $rows = $sheetRows->concat($examRows)->concat($taskRows)->concat($assignmentRows);

        $seasonStarts = $rows
            ->groupBy('season_name')
            ->map(fn ($group) => $group->max('season_start'));

        return $rows
            ->groupBy('season_name')
            ->map(fn ($group, $seasonName) => [
                'seasonName' => (string) $seasonName,
                'exams' => $group
                    ->sort(function (array $a, array $b): int {
                        $aHasOrder = $a['sheet_order'] !== null;
                        $bHasOrder = $b['sheet_order'] !== null;
                        if ($aHasOrder !== $bHasOrder) {
                            return $aHasOrder ? -1 : 1;
                        }

                        if ($aHasOrder && $bHasOrder) {
                            $orderCmp = (int) $a['sheet_order'] <=> (int) $b['sheet_order'];
                            if ($orderCmp !== 0) {
                                return $orderCmp;
                            }
                        }

                        return (int) $b['created_at'] <=> (int) $a['created_at'];
                    })
                    ->values()
                    ->map(fn (array $row) => Arr::except($row, ['season_start', 'created_at', 'sheet_order']))
                    ->all(),
            ])
            ->sortByDesc(fn (array $group) => $seasonStarts[$group['seasonName']] ?? PHP_INT_MIN)
            ->values()
            ->all();
    }

    /**
     * Build Activity Record rows directly from published GradingSheets so titles, HPS,
     * student scores, component groupings, weights, and computed grades match the sheet 1:1.
     *
     * @param  array<string, GradingSheet>  $activePublishedSheetByScope
     * @return Collection<int, array<string, mixed>>
     */
    private function buildSheetActivityRows(User $user, array $activePublishedSheetByScope): Collection
    {
        if ($activePublishedSheetByScope === []) {
            return collect();
        }

        $sectionIds = collect($activePublishedSheetByScope)
            ->pluck('section_id')
            ->filter()
            ->map(fn ($id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $sectionsById = Section::withoutGlobalScope('workspace')
            ->whereIn('id', $sectionIds)
            ->with([
                'season' => fn ($q) => $q->withoutGlobalScope('workspace')->select(['id', 'name', 'start_date']),
            ])
            ->get(['id', 'name', 'season_id', 'school_level', 'activity_record_enabled', 'activity_record_terms'])
            ->keyBy('id');

        $linkedExamIds = [];
        $linkedAssignmentIds = [];
        $linkedTaskIds = [];

        foreach ($activePublishedSheetByScope as $sheet) {
            foreach (is_array($sheet->columns) ? $sheet->columns : [] as $col) {
                $sourceType = $col['source_type'] ?? null;
                $sourceId = isset($col['source_id']) && is_numeric($col['source_id']) ? (int) $col['source_id'] : null;

                if ($sourceType === 'exam' && $sourceId) {
                    $linkedExamIds[] = $sourceId;
                } elseif ($sourceType === 'assignment' && $sourceId) {
                    $linkedAssignmentIds[] = $sourceId;
                } elseif (! empty($col['activity_task_id']) && is_numeric($col['activity_task_id'])) {
                    $linkedTaskIds[] = (int) $col['activity_task_id'];
                }
            }
        }

        $linkedExamIds = array_values(array_unique($linkedExamIds));
        $linkedAssignmentIds = array_values(array_unique($linkedAssignmentIds));
        $linkedTaskIds = array_values(array_unique($linkedTaskIds));

        $linkedExamsById = $linkedExamIds !== []
            ? Exam::withoutGlobalScope('workspace')
                ->whereIn('id', $linkedExamIds)
                ->get(['id', 'title', 'status', 'section_id', 'term', 'created_at', 'ends_at', 'starts_at'])
                ->keyBy('id')
            : collect();

        $examSubmissionsByExamId = $linkedExamIds !== []
            ? ExamSubmission::query()
                ->where('user_id', $user->id)
                ->whereIn('exam_id', $linkedExamIds)
                ->get(['id', 'exam_id', 'exam_part_id', 'status', 'score', 'is_late'])
                ->groupBy('exam_id')
            : collect();

        $examSummaries = $linkedExamIds !== []
            ? $this->examSets->summariesFor($user, $linkedExamIds)
            : [];

        $linkedAssignmentsById = $linkedAssignmentIds !== []
            ? Assignment::withoutGlobalScope('workspace')
                ->whereIn('id', $linkedAssignmentIds)
                ->get(['id', 'title', 'status', 'due_date', 'points_possible', 'created_at'])
                ->keyBy('id')
            : collect();

        $assignmentSubmissionsById = $linkedAssignmentIds !== []
            ? Submission::query()
                ->where('user_id', $user->id)
                ->whereIn('assignment_id', $linkedAssignmentIds)
                ->get(['id', 'assignment_id', 'status', 'submitted', 'points'])
                ->keyBy('assignment_id')
            : collect();

        $taskScoresByTaskId = $linkedTaskIds !== []
            ? ActivityTaskScore::query()
                ->where('user_id', $user->id)
                ->whereIn('activity_task_id', $linkedTaskIds)
                ->get(['id', 'activity_task_id', 'is_missed'])
                ->keyBy('activity_task_id')
            : collect();

        $rows = collect();

        foreach ($activePublishedSheetByScope as $sheet) {
            /** @var Section|null $section */
            $section = $sectionsById->get((int) $sheet->section_id);
            if (! $section || ! $section->isTermAllowedForActivityRecord($sheet->term)) {
                continue;
            }

            $studentRow = null;
            foreach (is_array($sheet->rows) ? $sheet->rows : [] as $candidateRow) {
                if (is_array($candidateRow) && (int) ($candidateRow['user_id'] ?? 0) === (int) $user->id) {
                    $studentRow = $candidateRow;
                    break;
                }
            }

            if ($studentRow === null) {
                continue;
            }

            $formulaSpec = is_array($sheet->formula_spec) ? $sheet->formula_spec : [];
            $columns = is_array($sheet->columns) ? array_values($sheet->columns) : [];
            $recalculatedRow = $this->formulaEngine->recalculateRow($formulaSpec, $columns, $studentRow);

            $componentsByKey = [];
            foreach (array_values(is_array($formulaSpec['components'] ?? null) ? $formulaSpec['components'] : []) as $compOrder => $comp) {
                $compKey = trim((string) ($comp['key'] ?? ''));
                if ($compKey === '') {
                    continue;
                }

                $componentsByKey[$compKey] = [
                    'key' => $compKey,
                    'label' => trim((string) ($comp['label'] ?? '')) ?: ucfirst(str_replace('_', ' ', $compKey)),
                    'task_type' => trim((string) ($comp['task_type'] ?? '')),
                    'weight_percent' => isset($comp['weight_percent']) && is_numeric($comp['weight_percent'])
                        ? round((float) $comp['weight_percent'], 2)
                        : null,
                    'order' => $compOrder,
                ];
            }

            $displayTerm = Section::activityTermForPeriod((string) $sheet->term) ?: trim((string) $sheet->term);
            $initialGrade = isset($recalculatedRow['initial_grade']) && is_numeric($recalculatedRow['initial_grade'])
                ? round((float) $recalculatedRow['initial_grade'], 2)
                : null;
            $computedGrade = isset($recalculatedRow['computed_grade']) && is_numeric($recalculatedRow['computed_grade'])
                ? round((float) $recalculatedRow['computed_grade'], 2)
                : null;
            $transmutation = (string) ($formulaSpec['transmutation'] ?? 'none');
            $seasonName = $section->season?->name ?? 'Other';
            $seasonStart = $section->season?->start_date?->getTimestamp() ?? 0;

            foreach ($columns as $colIndex => $col) {
                $colKey = (string) ($col['key'] ?? '');
                $rawCell = $recalculatedRow['scores'][$colKey] ?? null;
                $hasSheetScore = $rawCell !== null && $rawCell !== '' && is_numeric($rawCell);
                $sheetScore = $hasSheetScore ? round((float) $rawCell, 2) : null;
                $totalPoints = round(max(0.0, (float) ($col['max_points'] ?? 0)), 2);
                $pct = ($sheetScore !== null && $totalPoints > 0) ? round(($sheetScore / $totalPoints) * 100, 1) : null;

                $weightGroup = trim((string) ($col['weight_group'] ?? ''));
                $compMeta = $componentsByKey[$weightGroup] ?? reset($componentsByKey) ?: [
                    'key' => $weightGroup !== '' ? $weightGroup : 'activities',
                    'label' => $weightGroup !== '' ? ucwords(str_replace('_', ' ', $weightGroup)) : 'Activities',
                    'task_type' => 'Activity',
                    'weight_percent' => null,
                    'order' => 999,
                ];

                $activityType = trim((string) ($col['task_type'] ?? '')) ?: ($compMeta['task_type'] ?: $compMeta['label']);
                $category = in_array($compMeta['key'], ['written_work', 'exam', 'quarterly_assessment'], true)
                    ? 'written'
                    : 'performance';

                $sourceType = $col['source_type'] ?? null;
                $sourceId = isset($col['source_id']) && is_numeric($col['source_id']) ? (int) $col['source_id'] : null;

                $rowId = ! empty($col['activity_task_id']) && is_numeric($col['activity_task_id'])
                    ? 'task_'.(int) $col['activity_task_id']
                    : 'sheet_'.$sheet->id.'_'.($colKey !== '' ? $colKey : $colIndex);
                $endsAtIso = null;
                $submitted = $hasSheetScore;
                $isMissed = false;
                $isIncomplete = false;
                $isPendingReview = false;
                $submittedParts = $hasSheetScore ? 1 : 0;
                $totalParts = 1;
                $isLate = false;
                $state = $hasSheetScore ? 'completed' : 'open';

                if ($sourceType === 'exam' && $sourceId) {
                    /** @var Exam|null $linkedExam */
                    $linkedExam = $linkedExamsById->get($sourceId);
                    if ($linkedExam) {
                        $rowId = (int) $linkedExam->id;
                        $endsAtIso = $linkedExam->ends_at?->toIso8601String();
                        $submissions = $examSubmissionsByExamId->get($linkedExam->id, collect());
                        $submittedPartsCount = $submissions->unique('exam_part_id')->count();
                        $examTotalParts = (int) ($examSummaries[$linkedExam->id]['total_parts'] ?? 0);
                        $hasSubmissions = $submissions->isNotEmpty();
                        $allDone = $examTotalParts > 0 && $submittedPartsCount >= $examTotalParts;
                        $closedNow = $linkedExam->isEffectivelyClosed();
                        $hasPending = $submissions->contains(fn ($s) => in_array($s->status, ['pending_review', 'pending_ai'], true));

                        $totalParts = $examTotalParts > 0 ? $examTotalParts : 1;
                        $submittedParts = $hasSheetScore ? max($submittedPartsCount, $totalParts) : $submittedPartsCount;
                        $isLate = $submissions->contains(fn ($s) => (bool) $s->is_late);

                        if ($hasSheetScore) {
                            $submitted = true;
                            $state = 'completed';
                        } elseif ($allDone && $hasPending) {
                            $submitted = true;
                            $isPendingReview = true;
                            $state = 'completed';
                        } elseif ($closedNow) {
                            $submitted = $hasSubmissions;
                            $isMissed = ! $hasSubmissions;
                            $isIncomplete = $hasSubmissions && ! $allDone;
                            $isPendingReview = $hasSubmissions && $hasPending;
                            $state = 'closed';
                        } elseif ($hasSubmissions) {
                            $submitted = true;
                            $isPendingReview = $hasPending;
                            $state = 'in_progress';
                        } else {
                            $submitted = false;
                            $state = $linkedExam->status === 'published' ? 'open' : 'closed';
                        }
                    }
                } elseif ($sourceType === 'assignment' && $sourceId) {
                    $rowId = 'assignment_'.$sourceId.'_'.$section->id;
                    /** @var Assignment|null $linkedAssignment */
                    $linkedAssignment = $linkedAssignmentsById->get($sourceId);
                    if ($linkedAssignment) {
                        $endsAtIso = $linkedAssignment->due_date?->toIso8601String();
                        $submission = $assignmentSubmissionsById->get($linkedAssignment->id);
                        $isSubmitted = (bool) ($submission?->submitted ?? false);
                        $isClosed = $linkedAssignment->status()?->value === AssignmentStatus::Closed->value;
                        $isOverdue = $linkedAssignment->due_date && $linkedAssignment->due_date->isPast();

                        if ($hasSheetScore) {
                            $submitted = true;
                            $state = 'completed';
                        } elseif ($isSubmitted) {
                            $submitted = true;
                            $isPendingReview = true;
                            $state = 'in_progress';
                        } elseif ($isClosed || $isOverdue) {
                            $submitted = false;
                            $isMissed = true;
                            $state = 'closed';
                        } else {
                            $submitted = false;
                            $state = 'open';
                        }
                    }
                } elseif (! empty($col['activity_task_id']) && is_numeric($col['activity_task_id'])) {
                    $taskScore = $taskScoresByTaskId->get((int) $col['activity_task_id']);
                    $isTaskMissed = (bool) ($taskScore?->is_missed ?? false);
                    if (! $hasSheetScore && $isTaskMissed) {
                        $isMissed = true;
                        $state = 'closed';
                    }
                }

                $rows->push([
                    'id' => $rowId,
                    'title' => trim((string) ($col['title'] ?? '')) ?: 'Activity '.($colIndex + 1),
                    'activity_type' => $activityType,
                    'category' => $category,
                    'term' => $displayTerm ?: 'General',
                    'section_id' => (int) $section->id,
                    'section_name' => $section->name,
                    'school_level' => $section->school_level ?? Section::SCHOOL_LEVEL_COLLEGE,
                    'season_name' => $seasonName,
                    'season_start' => $seasonStart,
                    'created_at' => $sheet->published_at?->getTimestamp() ?? 0,
                    'sheet_order' => $colIndex,
                    'ends_at_iso' => $endsAtIso,
                    'score' => $sheetScore,
                    'total_points' => $totalPoints,
                    'percentage' => $pct,
                    'submitted' => $submitted,
                    'is_missed' => $isMissed,
                    'is_incomplete' => $isIncomplete,
                    'is_pending_review' => $isPendingReview,
                    'submitted_parts' => $submittedParts,
                    'total_parts' => $totalParts,
                    'is_late' => $isLate,
                    'state' => $state,
                    'from_grading_sheet' => true,
                    'sheet_id' => (int) $sheet->id,
                    'sheet_component_key' => $compMeta['key'],
                    'sheet_component_label' => $compMeta['label'],
                    'sheet_component_order' => $compMeta['order'],
                    'sheet_weight_percent' => $compMeta['weight_percent'],
                    'sheet_initial_grade' => $initialGrade,
                    'sheet_computed_grade' => $computedGrade,
                    'sheet_transmutation' => $transmutation,
                ]);
            }
        }

        return $rows;
    }

    /**
     * Shared visibility filter for the paginated grid and the hub totals, so
     * the two can never drift apart.
     *
     * @return Builder<Exam>
     */
    private function visibleExams(User $user): Builder
    {
        return Exam::query()
            ->where('status', '!=', 'draft')
            ->visibleTo($user);
    }

    /**
     * @return array{data: array<int, array<string, mixed>>, meta: array{hasMore: bool, nextCursor: string|null}}
     */
    private function examPage(User $user, ?string $cursor = null): array
    {
        $paginator = $this->visibleExams($user)
            ->with([
                'section.season',
                'sets',
                'parts' => fn ($query) => $query
                    ->select(['id', 'exam_id', 'exam_set_id', 'title', 'instructions', 'type', 'sort_order', 'points', 'questions'])
                    ->orderBy('sort_order'),
            ])
            ->latest('created_at')
            ->latest('id')
            ->cursorPaginate(24, ['*'], 'cursor', Cursor::fromEncoded($cursor));

        $exams = collect($paginator->items());
        $examIds = $exams->pluck('id');

        $allSubmissions = ExamSubmission::query()
            ->where('user_id', $user->id)
            ->whereIn('exam_id', $examIds)
            ->get(['id', 'exam_id', 'exam_part_id', 'status', 'score', 'is_late', 'grading_failed'])
            ->groupBy('exam_id');

        $summaries = $this->examSets->summariesFor($user, $examIds->all());

        $examsData = $exams->map(function (Exam $exam) use ($allSubmissions, $summaries) {
            $submissions = $allSubmissions->get($exam->id, collect());
            $submittedPartsCount = $submissions->unique('exam_part_id')->count();

            // Cards describe the set this student will actually take: the set
            // they were handed, or the first set until they open the exam.
            $set = $summaries[$exam->id]['set'] ?? null;
            $parts = $this->examSets->filterParts($exam, $exam->parts, $set);

            $closedNow = $exam->isEffectivelyClosed();
            $scheduleState = $exam->scheduleState();

            return array_merge($exam->withoutRelations()->toArray(), [
                'parts' => ExamPartSerializer::many($parts, false, false),
                // The card shows "score / max points" but the payload above
                // deliberately omits the questions that carry the points, so
                // the total has to be computed here, before they are dropped.
                'max_points' => round((float) $parts->sum(
                    fn (ExamPart $part): float => $part->totalPoints(),
                ), 2),
                'submitted_parts_count' => $submittedPartsCount,
                'total_parts' => $parts->count(),
                'set' => $set !== null ? ['id' => $set->id, 'title' => $set->title] : null,
                'is_locked' => ($submittedPartsCount === $parts->count() && $parts->isNotEmpty())
                    || $closedNow,
                'has_submissions' => $submissions->isNotEmpty(),
                'results_available' => $closedNow && $submissions->isNotEmpty(),
                'submissions' => $submissions->values()->all(),
                'section_name' => $exam->section?->name,
                'season_name' => $exam->section?->season?->name,
                'exam_date_iso' => $exam->exam_date?->toIso8601String(),
                'starts_at_iso' => $exam->starts_at?->toIso8601String(),
                'ends_at_iso' => $exam->ends_at?->toIso8601String(),
                'is_open_now' => $exam->acceptsSubmissions(),
                'is_upcoming' => $scheduleState === 'upcoming',
                'has_ended' => $scheduleState === 'ended',
            ]);
        });

        // Newest season first. Read the ordering off the seasons already
        // eager-loaded on the exams instead of a fresh `Season::query()`: that
        // query is workspace-scoped, so a student with no active tenant got an
        // empty rank map and — because `Collection::search()` returns `false`,
        // not null, so `?? 999` never fired — every group sorted by `false`.
        $seasonStarts = $exams
            ->map(fn (Exam $exam) => $exam->section?->season)
            ->filter()
            ->unique('id')
            ->mapWithKeys(fn (Season $season) => [
                $season->name => $season->start_date?->getTimestamp() ?? 0,
            ]);

        $groups = $examsData
            ->groupBy(fn ($exam) => $exam['season_name'] ?? 'Other')
            ->map(fn ($group, $seasonName) => [
                'seasonName' => $seasonName,
                'exams' => $group
                    ->sortBy(function (array $exam): array {
                        $total = (int) ($exam['total_parts'] ?? 0);
                        $submitted = (int) ($exam['submitted_parts_count'] ?? 0);
                        $completed = $total > 0 && $submitted >= $total;
                        $closed = ($exam['status'] ?? null) === 'closed' || (bool) ($exam['has_ended'] ?? false);

                        $priority = match (true) {
                            $completed => 3,
                            $closed => 4,
                            (bool) ($exam['is_upcoming'] ?? false) => 2,
                            $submitted > 0 => 0,
                            default => 1,
                        };

                        $deadline = $exam['ends_at_iso'] ?? $exam['exam_date_iso'] ?? null;
                        $deadlineTs = is_string($deadline) ? (strtotime($deadline) ?: PHP_INT_MAX) : PHP_INT_MAX;

                        return [$priority, $deadlineTs];
                    })
                    ->values()
                    ->all(),
            ])
            ->sortByDesc(fn ($group) => $seasonStarts[$group['seasonName']] ?? PHP_INT_MIN)
            ->values()
            ->all();

        return [
            'data' => $groups,
            'meta' => [
                'hasMore' => $paginator->hasMorePages(),
                'nextCursor' => $paginator->nextCursor()?->encode(),
            ],
        ];
    }

    public function listing(Request $request): JsonResponse
    {
        return response()->json($this->examPage(
            $request->user(),
            $request->query('cursor'),
        ));
    }
}
