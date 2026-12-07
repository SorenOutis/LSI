<?php

namespace App\Study;

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\LessonUserProgress;
use App\Models\StudyCardState;
use App\Models\StudyDeck;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Turns a deck page from a launcher into a learning path: where the student
 * currently stands (mastery buckets), which course a lesson-sourced deck
 * belongs to, and the single next step after a session ends.
 */
final class StudyDeckPath
{
    public function __construct(
        private readonly StudyPracticeService $practice,
    ) {}

    /**
     * Progress buckets for the deck page mastery bar.
     *
     * New = cards the student has never seen (no state row). Learning counts
     * learning/relearning state rows; review rows split into young/mature at
     * the SRS mastery interval.
     *
     * @return array{new: int, learning: int, young: int, mature: int, total: int, seen: int}
     */
    public function mastery(StudyDeck $deck, User $user): array
    {
        $total = (int) (clone $deck->cards())->count();

        $states = StudyCardState::query()
            ->where('user_id', $user->id)
            ->whereHas('card', fn (Builder $card) => $card->where('study_deck_id', $deck->id))
            ->get(['state', 'interval_days']);

        $buckets = ['learning' => 0, 'young' => 0, 'mature' => 0];

        foreach ($states as $state) {
            $bucket = $this->bucket($state->state, (int) $state->interval_days);
            $buckets[$bucket]++;
        }

        $seen = (int) $states->count();

        return [
            'new' => max(0, $total - $seen),
            'learning' => $buckets['learning'],
            'young' => $buckets['young'],
            'mature' => $buckets['mature'],
            'total' => $total,
            'seen' => $seen,
        ];
    }

    /**
     * Classify one card state into a mastery bucket.
     *
     * @return 'learning'|'young'|'mature'
     */
    public function bucket(string $state, int $intervalDays): string
    {
        if ($state === StudyCardState::STATE_REVIEW) {
            $threshold = (int) config('study.srs.mastery_interval_days', 21);

            return $intervalDays >= $threshold ? 'mature' : 'young';
        }

        return 'learning';
    }

    /**
     * The course breadcrumb context for a lesson-sourced deck, including
     * whether the student has completed the source lesson (which drives the
     * "read the lesson first" step of the path).
     *
     * @return array{course: array{id: int, name: string}, module: array{id: int, title: string}, lesson: array{id: int, title: string}, lesson_completed: bool, lesson_url: string}|null
     */
    public function courseContext(StudyDeck $deck, User $user): ?array
    {
        $lesson = $deck->sourceLesson;

        if ($lesson === null) {
            return null;
        }

        $module = $lesson->module;
        /** @var Course|null $course */
        $course = $module?->course;

        if ($module === null || $course === null || ! $course->isVisibleTo($user)) {
            return null;
        }

        $completed = LessonUserProgress::query()
            ->where('user_id', $user->id)
            ->where('lesson_id', $lesson->id)
            ->where('completed', true)
            ->exists();

        return [
            'course' => ['id' => (int) $course->id, 'name' => (string) $course->name],
            'module' => ['id' => (int) $module->id, 'title' => (string) $module->title],
            'lesson' => ['id' => (int) $lesson->id, 'title' => (string) $lesson->title],
            'lesson_completed' => $completed,
            'lesson_url' => route('courses.lesson', ['course' => $course->id, 'lesson' => $lesson->id]),
        ];
    }

    /**
     * The single next step after a session (or from the deck hero).
     *
     * After a review session, practice comes before the course; after
     * practice, the student goes back to the course when the deck belongs
     * to one.
     *
     * @return array{kind: 'practice'|'continue_course', label: string, url: string}
     */
    public function nextStep(StudyDeck $deck, User $user, string $context = 'review'): array
    {
        if ($context === 'review' && $this->practiceCount($deck) > 0) {
            return [
                'kind' => 'practice',
                'label' => 'Answer cards',
                'url' => route('study.practice.start', $deck),
            ];
        }

        $lesson = $deck->sourceLesson;
        $course = $lesson?->module?->course;
        $lessonUrl = $course !== null && $course->isVisibleTo($user)
            ? route('courses.lesson', [
                'course' => $course->id,
                'lesson' => $lesson->id,
            ])
            : null;

        if ($lessonUrl !== null) {
            if ($context === 'practice' && $course !== null) {
                $certificate = CourseCertificate::query()
                    ->where('user_id', $user->id)
                    ->where('course_id', $course->id)
                    ->first();

                if ($certificate !== null) {
                    return [
                        'kind' => 'continue_course',
                        'label' => 'View certificate',
                        'url' => route('study.certificates', ['preview' => $certificate->id]),
                    ];
                }
            }

            return ['kind' => 'continue_course', 'label' => 'Continue course', 'url' => $lessonUrl];
        }

        return ['kind' => 'continue_course', 'label' => 'Back to Study', 'url' => route('study.index')];
    }

    public function practiceCount(StudyDeck $deck): int
    {
        return $this->practice->answerableCount($deck);
    }
}
