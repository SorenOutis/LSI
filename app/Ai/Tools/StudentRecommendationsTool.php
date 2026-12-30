<?php

namespace App\Ai\Tools;

use App\Models\Assignment;
use App\Models\Course;
use App\Models\Exam;
use App\Models\ExamSubmission;
use App\Models\LessonUserProgress;
use App\Services\CourseCatalogService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Stringable;

class StudentRecommendationsTool implements Tool
{
    public function description(): Stringable|string
    {
        return 'Get prioritized, actionable study recommendations for the current student based on unsubmitted assignments, open/upcoming exams, incomplete courses (including section-unlocked courses), and daily XP claim eligibility.';
    }

    public function handle(Request $request): Stringable|string
    {
        $user = auth()->user();

        if (! $user) {
            return 'No user is currently authenticated.';
        }

        $now = CarbonImmutable::now();
        $recommendations = [];
        $sectionIds = $user->sections()->pluck('sections.id');

        // 1. Unsubmitted published assignments for the student's sections.
        $interacted = $user->assignments()->get()->keyBy('id');
        $assignments = Assignment::query()
            ->visibleToStudents()
            ->with(['course:id,name'])
            ->where(fn ($query) => $query
                ->whereHas('sections', fn ($sections) => $sections->whereIn('sections.id', $sectionIds))
                ->orWhereIn('id', $interacted->keys()))
            ->orderByRaw('due_date IS NULL')
            ->orderBy('due_date')
            ->limit(10)
            ->get();

        foreach ($assignments as $assignment) {
            $pivot = $interacted->get($assignment->id)?->pivot;
            if ((bool) ($pivot?->submitted ?? false)) {
                continue;
            }

            $dueAt = $assignment->due_date ? CarbonImmutable::instance($assignment->due_date) : null;
            $isUrgent = $dueAt !== null && $dueAt->lte($now->addHours(72));
            $isOverdue = $dueAt !== null && $dueAt->isPast();

            $recommendations[] = [
                'priority' => $isOverdue || $isUrgent ? 'high' : 'medium',
                'category' => 'assignment',
                'title' => $assignment->title,
                'reason' => match (true) {
                    $isOverdue => 'Overdue — submit as soon as possible.',
                    $dueAt !== null => 'Due '.$dueAt->diffForHumans().' ('.$dueAt->format('M j, g:i A').').',
                    default => 'Not submitted yet.',
                },
                'action_label' => 'Open Assignments',
                'action_url' => '/assignments',
            ];
        }

        // 2. Open or upcoming published exams not yet completed.
        if ($sectionIds->isNotEmpty()) {
            $completedExamIds = ExamSubmission::query()
                ->where('user_id', $user->id)
                ->pluck('exam_id')
                ->unique()
                ->all();

            $exams = Exam::query()
                ->whereIn('section_id', $sectionIds)
                ->where('status', 'published')
                ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $now))
                ->whereNotIn('id', $completedExamIds)
                ->orderByRaw('starts_at IS NULL')
                ->orderBy('starts_at')
                ->limit(5)
                ->get(['id', 'uuid', 'title', 'starts_at', 'ends_at']);

            foreach ($exams as $exam) {
                $startsAt = $exam->starts_at ? CarbonImmutable::instance($exam->starts_at) : null;
                $isOpen = $startsAt === null || $startsAt->isPast();

                $recommendations[] = [
                    'priority' => $isOpen ? 'high' : 'medium',
                    'category' => 'exam',
                    'title' => $exam->title,
                    'reason' => $isOpen
                        ? 'Open now — ready to take.'
                        : 'Starts '.$startsAt->diffForHumans().' ('.$startsAt->format('M j, g:i A').').',
                    'action_label' => $isOpen ? 'Take Exam' : 'View Exam',
                    'action_url' => '/exams/'.($exam->uuid ?: $exam->id),
                ];
            }
        }

        // 3. Incomplete courses (including section-unlocked courses).
        $courseIds = app(CourseCatalogService::class)->visibleCourseIds($user);
        if ($courseIds->isNotEmpty()) {
            $courses = Course::query()
                ->whereIn('courses.id', $courseIds)
                ->with([
                    'modules' => fn ($query) => $query->orderBy('sort_order'),
                    'modules.lessons' => fn ($query) => $query->when(! $user->is_admin, fn ($q) => $q->published())->orderBy('sort_order'),
                ])
                ->get()
                ->filter(fn (Course $course): bool => $course->isVisibleTo($user));

            foreach ($courses as $course) {
                $lessons = $course->modules->flatMap->lessons->values();
                $totalLessons = $lessons->count();
                if ($totalLessons === 0) {
                    continue;
                }

                $completedIds = LessonUserProgress::query()
                    ->where('user_id', $user->id)
                    ->whereIn('lesson_id', $lessons->pluck('id'))
                    ->where('completed', true)
                    ->pluck('lesson_id');

                $completedCount = $completedIds->count();
                if ($completedCount >= $totalLessons) {
                    continue;
                }

                $nextLesson = $lessons->first(fn ($lesson) => ! $completedIds->contains($lesson->id));
                $percent = round(($completedCount * 100.0) / $totalLessons, 1);

                $recommendations[] = [
                    'priority' => $completedCount > 0 ? 'medium' : 'low',
                    'category' => 'course',
                    'title' => $course->name,
                    'reason' => "{$percent}% complete ({$completedCount} of {$totalLessons} lessons). Next: ".($nextLesson?->title ?? 'Next lesson').'.',
                    'action_label' => 'Continue Course',
                    'action_url' => '/courses/'.($course->uuid ?: $course->id),
                ];
            }
        }

        // 4. Daily XP claim opportunity.
        $lastClaimed = $user->last_claimed_at ? CarbonImmutable::instance($user->last_claimed_at) : null;
        if ($lastClaimed === null || ! $lastClaimed->isToday()) {
            $recommendations[] = [
                'priority' => 'low',
                'category' => 'daily_xp',
                'title' => 'Claim your Daily XP reward',
                'reason' => 'You have not claimed your daily XP bonus yet today.',
                'action_label' => 'Claim Daily XP',
                'action_url' => '/dashboard',
            ];
        }

        $priorityOrder = ['high' => 0, 'medium' => 1, 'low' => 2];
        usort($recommendations, fn (array $a, array $b): int => ($priorityOrder[$a['priority']] ?? 3) <=> ($priorityOrder[$b['priority']] ?? 3));

        return json_encode([
            'summary' => count($recommendations) === 0
                ? 'You are all caught up — no pending assignments, exams, or incomplete lessons right now.'
                : 'Found '.count($recommendations).' prioritized action'.(count($recommendations) === 1 ? '' : 's').' for you.',
            'total_recommendations' => count($recommendations),
            'recommendations' => array_slice($recommendations, 0, 8),
        ]);
    }

    public function schema(JsonSchema $schema): array
    {
        return [];
    }
}
