<?php

namespace App\Services;

use App\Models\Assignment;
use App\Models\ChatMessage;
use App\Models\ChatSession;
use App\Models\CommunityComment;
use App\Models\CommunityPost;
use App\Models\CourseCertificate;
use App\Models\Exam;
use App\Models\ExamSubmission;
use App\Models\GamificationHistory;
use App\Models\Grade;
use App\Models\LessonUserProgress;
use App\Models\StudyReviewLog;
use App\Models\StudySession;
use App\Models\Submission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Computes a personalized Year in Review ("Wrap") strictly from each user's
 * own activity in the target calendar year.
 */
class YearWrapService
{
    public const DEFAULT_YEAR = 2026;

    public const TOUR_ID_PREFIX = 'year-wrap-';

    private const MONTH_LABELS = [
        1 => 'Jan',
        2 => 'Feb',
        3 => 'Mar',
        4 => 'Apr',
        5 => 'May',
        6 => 'Jun',
        7 => 'Jul',
        8 => 'Aug',
        9 => 'Sep',
        10 => 'Oct',
        11 => 'Nov',
        12 => 'Dec',
    ];

    public function activeYear(): ?int
    {
        $now = now();

        if ($now->month === 12) {
            return $now->year;
        }

        if ($now->month === 1) {
            return $now->year - 1;
        }

        return null;
    }

    public function tourId(?int $year = null): string
    {
        return self::TOUR_ID_PREFIX.($year ?? $this->activeYear() ?? self::DEFAULT_YEAR);
    }

    public function isAvailable(?int $year = null): bool
    {
        if ($year === null) {
            return $this->activeYear() !== null;
        }

        $windowStart = CarbonImmutable::create($year, 12, 1)->startOfDay();
        $windowEnd = CarbonImmutable::create($year + 1, 1, 31)->endOfDay();

        return now()->between($windowStart, $windowEnd);
    }

    public function isEligibleUser(User $user, int $year): bool
    {
        if ($user->created_at === null) {
            return false;
        }

        $cutoff = CarbonImmutable::create($year, 12, 1)->startOfDay();

        return $user->created_at->lt($cutoff);
    }

    /**
     * @return array<string, mixed>
     */
    public function forUser(User $user, int $year = self::DEFAULT_YEAR): array
    {
        $timezone = (string) config('app.timezone', 'UTC');
        $start = CarbonImmutable::create($year, 1, 1, 0, 0, 0, $timezone);
        $end = CarbonImmutable::create($year, 12, 31, 23, 59, 59, $timezone);

        $timestamps = collect();

        // ── Gamification / XP ───────────────────────────────────────
        $xpRows = GamificationHistory::query()
            ->where('user_id', $user->id)
            ->where('reason', '!=', 'Streak Restore')
            ->whereBetween('created_at', [$start, $end])
            ->get(['amount_xp', 'amount_points', 'created_at']);

        $xpEarned = (int) $xpRows->sum(fn (GamificationHistory $row): int => max(0, (int) $row->amount_xp));
        $pointsEarned = (int) $xpRows->sum(fn (GamificationHistory $row): int => max(0, (int) $row->amount_points));
        $timestamps = $timestamps->merge($xpRows->pluck('created_at')->filter());

        $currentLevel = (int) ($user->activeSeasonProgress()?->level ?? $user->level ?? 1);

        $badgesInYear = $user->badges()
            ->whereBetween('badge_user.created_at', [$start, $end])
            ->orderByDesc('badge_user.created_at')
            ->get(['badges.name']);

        $badgesEarned = $badgesInYear->count();
        $badgeNames = $badgesInYear->pluck('name')->filter()->take(3)->values()->all();

        // ── Courses & Mastery ───────────────────────────────────────
        $completedLessons = LessonUserProgress::query()
            ->where('user_id', $user->id)
            ->where('completed', true)
            ->where(function ($query) use ($start, $end): void {
                $query->whereBetween('completed_at', [$start, $end])
                    ->orWhere(function ($fallback) use ($start, $end): void {
                        $fallback->whereNull('completed_at')
                            ->whereBetween('updated_at', [$start, $end]);
                    });
            })
            ->get(['lesson_id', 'completed_at', 'updated_at']);

        $lessonsCompleted = $completedLessons->count();
        $timestamps = $timestamps->merge(
            $completedLessons->map(fn (LessonUserProgress $row) => $row->completed_at ?? $row->updated_at)->filter(),
        );

        $lessonIds = $completedLessons->pluck('lesson_id')->unique()->values()->all();
        $coursesTouched = 0;
        $topCourseName = null;

        if ($lessonIds !== []) {
            $courseCounts = DB::table('lesson_user_progress')
                ->join('lessons', 'lessons.id', '=', 'lesson_user_progress.lesson_id')
                ->join('course_modules', 'course_modules.id', '=', 'lessons.course_module_id')
                ->join('courses', 'courses.id', '=', 'course_modules.course_id')
                ->where('lesson_user_progress.user_id', $user->id)
                ->where('lesson_user_progress.completed', true)
                ->whereIn('lesson_user_progress.lesson_id', $lessonIds)
                ->groupBy('courses.id', 'courses.name')
                ->selectRaw('courses.id, courses.name, COUNT(*) as completed_count')
                ->orderByDesc('completed_count')
                ->get();

            $coursesTouched = $courseCounts->count();
            $topCourseName = $courseCounts->first()?->name;
        }

        $certificates = CourseCertificate::withoutGlobalScope('workspace')
            ->where('user_id', $user->id)
            ->whereBetween('issued_at', [$start, $end])
            ->with(['course' => fn ($query) => $query->withoutGlobalScope('workspace')->select('id', 'name')])
            ->orderByDesc('issued_at')
            ->get();

        $certificatesEarned = $certificates->count();
        $certificateTitles = $certificates
            ->map(fn (CourseCertificate $certificate): ?string => $certificate->course?->name)
            ->filter()
            ->unique()
            ->take(3)
            ->values()
            ->all();

        // ── Exams & Assignments ─────────────────────────────────────
        $examSubmissions = ExamSubmission::query()
            ->where('user_id', $user->id)
            ->whereBetween('created_at', [$start, $end])
            ->with(['exam' => fn ($query) => $query->withoutGlobalScope('workspace')->select('id', 'title')])
            ->get(['exam_id', 'score', 'created_at']);

        $examsTaken = $examSubmissions->count();
        $timestamps = $timestamps->merge($examSubmissions->pluck('created_at')->filter());

        $scoredExams = $examSubmissions->filter(fn (ExamSubmission $row): bool => $row->score !== null);
        $averageScore = $scoredExams->isNotEmpty()
            ? round((float) $scoredExams->avg(fn (ExamSubmission $row): float => (float) $row->score), 1)
            : null;

        $bestExamRow = $scoredExams->sortByDesc(fn (ExamSubmission $row): float => (float) $row->score)->first();
        $highestScore = $bestExamRow !== null
            ? [
                'score' => round((float) $bestExamRow->score, 1),
                'examTitle' => (string) ($bestExamRow->exam?->title ?? 'Exam'),
            ]
            : null;

        $submittedAssignments = Submission::query()
            ->where('user_id', $user->id)
            ->where('submitted', true)
            ->where(function ($query) use ($start, $end): void {
                $query->whereBetween('submitted_at', [$start, $end])
                    ->orWhere(function ($fallback) use ($start, $end): void {
                        $fallback->whereNull('submitted_at')
                            ->whereBetween('created_at', [$start, $end]);
                    });
            })
            ->get(['submitted_at', 'created_at']);

        $assignmentsSubmitted = $submittedAssignments->count();
        $timestamps = $timestamps->merge(
            $submittedAssignments->map(fn (Submission $row) => $row->submitted_at ?? $row->created_at)->filter(),
        );

        // ── Study & Spaced Recall ───────────────────────────────────
        $reviewQuery = StudyReviewLog::query()
            ->where('user_id', $user->id)
            ->whereBetween('reviewed_at', [$start, $end]);

        $cardsReviewed = (clone $reviewQuery)->count();
        $elapsedMsSum = (int) (clone $reviewQuery)->sum('elapsed_ms');
        $studyMinutes = (int) round($elapsedMsSum / 60000);
        if ($cardsReviewed > 0 && $studyMinutes === 0) {
            $studyMinutes = 1;
        }

        $reviewDates = (clone $reviewQuery)->pluck('reviewed_at')->filter();
        $timestamps = $timestamps->merge($reviewDates);

        $studySessions = StudySession::query()
            ->where('user_id', $user->id)
            ->where('status', 'completed')
            ->where(function ($query) use ($start, $end): void {
                $query->whereBetween('completed_at', [$start, $end])
                    ->orWhere(function ($fallback) use ($start, $end): void {
                        $fallback->whereNull('completed_at')
                            ->whereBetween('created_at', [$start, $end]);
                    });
            })
            ->get(['cards_completed', 'cards_correct']);

        $studySessionsCompleted = $studySessions->count();
        $totalCardsCompleted = (int) $studySessions->sum('cards_completed');
        $totalCardsCorrect = (int) $studySessions->sum('cards_correct');
        $accuracyRate = $totalCardsCompleted > 0
            ? (int) round(($totalCardsCorrect / $totalCardsCompleted) * 100)
            : null;

        // ── Community & Echo AI ─────────────────────────────────────
        $posts = CommunityPost::withoutGlobalScope('workspace')
            ->where('user_id', $user->id)
            ->whereBetween('created_at', [$start, $end])
            ->pluck('created_at')
            ->filter();
        $postsCount = $posts->count();
        $timestamps = $timestamps->merge($posts);

        $commentsCount = CommunityComment::query()
            ->where('user_id', $user->id)
            ->whereBetween('created_at', [$start, $end])
            ->count();

        $aiChatsCount = ChatSession::query()
            ->where('user_id', $user->id)
            ->whereBetween('created_at', [$start, $end])
            ->count();

        $aiMessages = ChatMessage::query()
            ->whereHas('session', fn ($query) => $query->where('user_id', $user->id))
            ->where('role', 'user')
            ->whereBetween('created_at', [$start, $end])
            ->pluck('created_at')
            ->filter();
        $aiMessagesCount = $aiMessages->count();
        $timestamps = $timestamps->merge($aiMessages);

        // ── Educator / Teaching Impact ──────────────────────────────
        $createdExamIds = Exam::withoutGlobalScope('workspace')
            ->where('admin_id', $user->id)
            ->whereBetween('created_at', [$start, $end])
            ->pluck('id');
        $examsCreated = $createdExamIds->count();

        $assignmentsCreated = Assignment::withoutGlobalScope('workspace')
            ->where('admin_id', $user->id)
            ->whereBetween('created_at', [$start, $end])
            ->count();

        $gradedSubmissionsQuery = Submission::query()
            ->where('graded_by', $user->id)
            ->whereBetween('graded_at', [$start, $end]);
        $submissionsGraded = (clone $gradedSubmissionsQuery)->count();

        $gradesRecorded = Grade::withoutGlobalScope('workspace')
            ->where('recorded_by', $user->id)
            ->whereBetween('created_at', [$start, $end])
            ->count();

        $examStudentIds = $createdExamIds->isNotEmpty()
            ? ExamSubmission::query()
                ->whereIn('exam_id', $createdExamIds)
                ->whereBetween('created_at', [$start, $end])
                ->distinct()
                ->pluck('user_id')
            : collect();

        $gradedStudentIds = $submissionsGraded > 0
            ? (clone $gradedSubmissionsQuery)->distinct()->pluck('user_id')
            : collect();

        $studentsReached = $examStudentIds
            ->merge($gradedStudentIds)
            ->filter()
            ->unique()
            ->count();

        $hasEducatorActivity = ($examsCreated + $assignmentsCreated + $submissionsGraded + $gradesRecorded + $studentsReached) > 0;

        // ── Activity Rhythm Calculations ────────────────────────────
        $localizedTimestamps = $this->normalizeTimestamps($timestamps, $timezone);
        $uniqueDates = $localizedTimestamps
            ->map(fn (CarbonImmutable $date): string => $date->toDateString())
            ->unique()
            ->sort()
            ->values();

        $activeDays = $uniqueDates->count();
        $computedStreak = $this->longestConsecutiveStreak($uniqueDates->all());
        $longestStreak = $user->created_at?->setTimezone($timezone)->year === $year
            ? max($computedStreak, (int) ($user->longest_streak ?? 0))
            : $computedStreak;

        $monthlyCounts = array_fill(1, 12, 0);
        foreach ($localizedTimestamps as $ts) {
            $monthlyCounts[$ts->month]++;
        }

        $monthlyBreakdown = [];
        $busiestMonth = null;
        foreach (self::MONTH_LABELS as $monthNum => $label) {
            $count = $monthlyCounts[$monthNum];
            $monthlyBreakdown[] = [
                'month' => $label,
                'count' => $count,
            ];

            if ($count > 0 && ($busiestMonth === null || $count > $busiestMonth['count'])) {
                $busiestMonth = [
                    'label' => CarbonImmutable::create($year, $monthNum, 1, 0, 0, 0, $timezone)->format('F'),
                    'count' => $count,
                ];
            }
        }

        $peakTimeOfDay = $this->computePeakTimeOfDay($localizedTimestamps);

        // ── Presence & Persona Detection ────────────────────────────
        $hasLearning = ($lessonsCompleted + $certificatesEarned) > 0;
        $hasAssessments = ($examsTaken + $assignmentsSubmitted) > 0;
        $hasStudy = ($cardsReviewed + $studySessionsCompleted) > 0;
        $hasCommunity = ($postsCount + $commentsCount + $aiChatsCount + $aiMessagesCount) > 0;
        $hasRhythm = $activeDays > 0;

        $hasActivity = $hasRhythm || $xpEarned > 0 || $hasLearning || $hasAssessments || $hasStudy || $hasCommunity || $hasEducatorActivity;

        $educatorScore = ($examsCreated * 3) + ($assignmentsCreated * 3) + $submissionsGraded + $gradesRecorded + $studentsReached;
        $learnerScore = ($lessonsCompleted * 2) + ($certificatesEarned * 10) + ($examsTaken * 4) + ($assignmentsSubmitted * 2) + (int) floor($cardsReviewed / 5) + (int) floor($xpEarned / 50);

        $persona = $this->resolvePersona(
            hasActivity: $hasActivity,
            hasEducatorActivity: $hasEducatorActivity,
            educatorScore: $educatorScore,
            learnerScore: $learnerScore,
            certificatesEarned: $certificatesEarned,
            lessonsCompleted: $lessonsCompleted,
            examsTaken: $examsTaken,
            cardsReviewed: $cardsReviewed,
            longestStreak: $longestStreak,
            activeDays: $activeDays,
            communityInteractions: $postsCount + $commentsCount + $aiChatsCount,
            year: $year,
        );

        $slides = ['cover'];
        if ($hasRhythm) {
            $slides[] = 'rhythm';
        }
        if ($hasLearning) {
            $slides[] = 'learning';
        }
        if ($hasAssessments) {
            $slides[] = 'assessments';
        }
        if ($hasStudy) {
            $slides[] = 'study';
        }
        if ($hasEducatorActivity) {
            $slides[] = 'educator';
        }
        if ($hasCommunity) {
            $slides[] = 'community';
        }
        $slides[] = 'summary';

        $highlights = $this->buildHighlights(
            activeDays: $activeDays,
            longestStreak: $longestStreak,
            xpEarned: $xpEarned,
            lessonsCompleted: $lessonsCompleted,
            certificatesEarned: $certificatesEarned,
            examsTaken: $examsTaken,
            cardsReviewed: $cardsReviewed,
            studentsReached: $studentsReached,
            submissionsGraded: $submissionsGraded,
            examsCreated: $examsCreated,
            postsCount: $postsCount,
            aiMessagesCount: $aiMessagesCount,
            educatorDominant: $hasEducatorActivity && $educatorScore >= $learnerScore,
        );

        $firstName = $this->extractFirstName($user);
        $proUnlockedInYear = (bool) $user->has_paid_course_access
            && $user->course_access_paid_at !== null
            && $user->course_access_paid_at->setTimezone($timezone)->year === $year;

        return [
            'year' => $year,
            'tourId' => $this->tourId($year),
            'hasActivity' => $hasActivity,
            'persona' => $persona,
            'slides' => $slides,
            'user' => [
                'name' => (string) $user->name,
                'firstName' => $firstName,
                'isPro' => (bool) $user->has_paid_course_access,
                'proUnlockedInYear' => $proUnlockedInYear,
                'joinedLabel' => $user->created_at?->setTimezone($timezone)->format('F Y'),
                'roleLabel' => ($user->is_admin || $user->is_super_admin) ? 'Educator' : 'Learner',
            ],
            'activity' => [
                'activeDays' => $activeDays,
                'longestStreak' => $longestStreak,
                'monthlyBreakdown' => $monthlyBreakdown,
                'busiestMonth' => $busiestMonth,
                'peakTimeOfDay' => $peakTimeOfDay,
            ],
            'learning' => [
                'lessonsCompleted' => $lessonsCompleted,
                'coursesTouched' => $coursesTouched,
                'topCourseName' => $topCourseName,
                'certificatesEarned' => $certificatesEarned,
                'certificateTitles' => $certificateTitles,
            ],
            'assessments' => [
                'examsTaken' => $examsTaken,
                'averageScore' => $averageScore,
                'highestScore' => $highestScore,
                'assignmentsSubmitted' => $assignmentsSubmitted,
            ],
            'study' => [
                'cardsReviewed' => $cardsReviewed,
                'studySessionsCompleted' => $studySessionsCompleted,
                'studyMinutes' => $studyMinutes,
                'accuracyRate' => $accuracyRate,
            ],
            'gamification' => [
                'xpEarned' => $xpEarned,
                'pointsEarned' => $pointsEarned,
                'currentLevel' => $currentLevel,
                'badgesEarned' => $badgesEarned,
                'badgeNames' => $badgeNames,
            ],
            'community' => [
                'postsCount' => $postsCount,
                'commentsCount' => $commentsCount,
                'aiChatsCount' => $aiChatsCount,
                'aiMessagesCount' => $aiMessagesCount,
            ],
            'educator' => [
                'examsCreated' => $examsCreated,
                'assignmentsCreated' => $assignmentsCreated,
                'submissionsGraded' => $submissionsGraded,
                'gradesRecorded' => $gradesRecorded,
                'studentsReached' => $studentsReached,
                'hasEducatorActivity' => $hasEducatorActivity,
            ],
            'highlights' => $highlights,
        ];
    }

    /**
     * @param  Collection<int, mixed>  $timestamps
     * @return Collection<int, CarbonImmutable>
     */
    private function normalizeTimestamps(Collection $timestamps, string $timezone): Collection
    {
        return $timestamps
            ->map(function (mixed $value) use ($timezone): ?CarbonImmutable {
                if ($value === null) {
                    return null;
                }

                return CarbonImmutable::parse($value)->setTimezone($timezone);
            })
            ->filter()
            ->values();
    }

    /**
     * @param  array<int, string>  $sortedDates
     */
    private function longestConsecutiveStreak(array $sortedDates): int
    {
        if ($sortedDates === []) {
            return 0;
        }

        $longest = 1;
        $current = 1;
        $previous = CarbonImmutable::parse($sortedDates[0]);

        for ($i = 1, $count = count($sortedDates); $i < $count; $i++) {
            $next = CarbonImmutable::parse($sortedDates[$i]);
            if ((int) $previous->diffInDays($next) === 1) {
                $current++;
                $longest = max($longest, $current);
            } else {
                $current = 1;
            }
            $previous = $next;
        }

        return $longest;
    }

    /**
     * @param  Collection<int, CarbonImmutable>  $timestamps
     * @return array{label: string, window: string}|null
     */
    private function computePeakTimeOfDay(Collection $timestamps): ?array
    {
        if ($timestamps->isEmpty()) {
            return null;
        }

        $buckets = [
            'early' => 0,
            'afternoon' => 0,
            'evening' => 0,
            'night' => 0,
        ];

        foreach ($timestamps as $ts) {
            $hour = $ts->hour;
            if ($hour >= 5 && $hour <= 11) {
                $buckets['early']++;
            } elseif ($hour >= 12 && $hour <= 17) {
                $buckets['afternoon']++;
            } elseif ($hour >= 18 && $hour <= 21) {
                $buckets['evening']++;
            } else {
                $buckets['night']++;
            }
        }

        arsort($buckets);
        $topKey = (string) array_key_first($buckets);

        return match ($topKey) {
            'early' => ['label' => 'Early Bird', 'window' => '5 AM – 12 PM'],
            'afternoon' => ['label' => 'Afternoon Focused', 'window' => '12 PM – 6 PM'],
            'evening' => ['label' => 'Evening Learner', 'window' => '6 PM – 10 PM'],
            default => ['label' => 'Night Owl', 'window' => '10 PM – 5 AM'],
        };
    }

    /**
     * @return array{title: string, subtitle: string, accent: string}
     */
    private function resolvePersona(
        bool $hasActivity,
        bool $hasEducatorActivity,
        int $educatorScore,
        int $learnerScore,
        int $certificatesEarned,
        int $lessonsCompleted,
        int $examsTaken,
        int $cardsReviewed,
        int $longestStreak,
        int $activeDays,
        int $communityInteractions,
        int $year,
    ): array {
        if (! $hasActivity) {
            return [
                'title' => 'Day One Explorer',
                'subtitle' => "Your {$year} chapter is just getting started.",
                'accent' => 'blue',
            ];
        }

        if ($hasEducatorActivity && $educatorScore >= $learnerScore) {
            return [
                'title' => 'Dedicated Mentor',
                'subtitle' => "You shaped classrooms and guided learners forward in {$year}.",
                'accent' => 'indigo',
            ];
        }

        if ($certificatesEarned > 0 || $lessonsCompleted >= 10) {
            return [
                'title' => 'Mastery Builder',
                'subtitle' => 'You turned lessons into lasting skill and verified milestones.',
                'accent' => 'blue',
            ];
        }

        if ($examsTaken >= 3) {
            return [
                'title' => 'Exam Strategist',
                'subtitle' => 'You showed up when it counted and put your knowledge to the test.',
                'accent' => 'emerald',
            ];
        }

        if ($cardsReviewed >= 30) {
            return [
                'title' => 'Memory Architect',
                'subtitle' => 'Consistent spaced repetition sharpened your long-term recall.',
                'accent' => 'violet',
            ];
        }

        if ($longestStreak >= 7 || $activeDays >= 14) {
            return [
                'title' => 'Unstoppable Streak',
                'subtitle' => "Showing up day after day was your signature move in {$year}.",
                'accent' => 'amber',
            ];
        }

        if ($communityInteractions >= 5) {
            return [
                'title' => 'Curious Connector',
                'subtitle' => 'You learned out loud with Echo AI and the LSI community.',
                'accent' => 'rose',
            ];
        }

        return [
            'title' => "{$year} Trailblazer",
            'subtitle' => "Every step you took in {$year} built momentum for what comes next.",
            'accent' => 'blue',
        ];
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    private function buildHighlights(
        int $activeDays,
        int $longestStreak,
        int $xpEarned,
        int $lessonsCompleted,
        int $certificatesEarned,
        int $examsTaken,
        int $cardsReviewed,
        int $studentsReached,
        int $submissionsGraded,
        int $examsCreated,
        int $postsCount,
        int $aiMessagesCount,
        bool $educatorDominant,
    ): array {
        $candidates = $educatorDominant
            ? [
                ['label' => 'Students reached', 'value' => number_format($studentsReached), 'raw' => $studentsReached],
                ['label' => 'Submissions graded', 'value' => number_format($submissionsGraded), 'raw' => $submissionsGraded],
                ['label' => 'Exams created', 'value' => number_format($examsCreated), 'raw' => $examsCreated],
                ['label' => 'Active days', 'value' => number_format($activeDays), 'raw' => $activeDays],
            ]
            : [
                ['label' => 'Active days', 'value' => number_format($activeDays), 'raw' => $activeDays],
                ['label' => 'XP earned', 'value' => number_format($xpEarned), 'raw' => $xpEarned],
                ['label' => 'Lessons finished', 'value' => number_format($lessonsCompleted), 'raw' => $lessonsCompleted],
                ['label' => 'Certificates', 'value' => number_format($certificatesEarned), 'raw' => $certificatesEarned],
                ['label' => 'Exams taken', 'value' => number_format($examsTaken), 'raw' => $examsTaken],
                ['label' => 'Cards reviewed', 'value' => number_format($cardsReviewed), 'raw' => $cardsReviewed],
                ['label' => 'Best streak', 'value' => "{$longestStreak}d", 'raw' => $activeDays > 0 ? $longestStreak : 0],
                ['label' => 'Posts shared', 'value' => number_format($postsCount), 'raw' => $postsCount],
                ['label' => 'Echo AI prompts', 'value' => number_format($aiMessagesCount), 'raw' => $aiMessagesCount],
            ];

        return collect($candidates)
            ->filter(fn (array $item): bool => $item['raw'] > 0)
            ->take(4)
            ->map(fn (array $item): array => [
                'label' => $item['label'],
                'value' => $item['value'],
            ])
            ->values()
            ->all();
    }

    private function extractFirstName(User $user): string
    {
        $raw = trim((string) ($user->first_name ?: $user->name));
        if ($raw === '') {
            return 'there';
        }

        $token = preg_split('/\s+/', $raw)[0] ?? $raw;

        return mb_convert_case($token, MB_CASE_TITLE, 'UTF-8');
    }
}
