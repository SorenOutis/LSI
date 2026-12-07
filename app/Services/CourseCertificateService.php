<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\Lesson;
use App\Models\LessonUserProgress;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Issues and serializes Course Certificates and Course Learner Badges
 * (kept intentionally separate from XP Level Badges).
 */
class CourseCertificateService
{
    public function resolveStudentName(User $user): string
    {
        $parts = array_filter([
            trim((string) ($user->first_name ?? '')),
            trim((string) ($user->middle_name ?? '')),
            trim((string) ($user->last_name ?? '')),
        ], static fn (string $part): bool => $part !== '');

        if ($parts !== []) {
            return implode(' ', $parts);
        }

        $name = trim((string) ($user->name ?? ''));

        return $name !== '' ? $name : (string) $user->email;
    }

    /**
     * Issue a CourseCertificate once the student has completed 100% of the
     * course's lessons. Idempotent per (user, course).
     */
    public function issueIfEligible(User $user, Course $course, ?CarbonImmutable $now = null): ?CourseCertificate
    {
        if (! $course->certificatesEnabled()) {
            return null;
        }

        $now ??= CarbonImmutable::now();

        $lessonIds = Lesson::query()
            ->published()
            ->whereIn('course_module_id', $course->modules()->select('id'))
            ->pluck('id');

        $totalLessons = $lessonIds->count();

        if ($totalLessons === 0) {
            return null;
        }

        $completedLessons = LessonUserProgress::query()
            ->where('user_id', $user->id)
            ->whereIn('lesson_id', $lessonIds)
            ->where('completed', true)
            ->count();

        if ($completedLessons < $totalLessons) {
            return null;
        }

        $existing = CourseCertificate::withoutGlobalScopes()
            ->where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        return CourseCertificate::withoutGlobalScopes()->create([
            'workspace_id' => $course->workspace_id,
            'user_id' => $user->id,
            'course_id' => $course->id,
            'certificate_code' => $this->generateUniqueCode($now),
            'issued_at' => $now,
            'meta' => [
                'student_name' => $this->resolveStudentName($user),
                'course_name' => (string) $course->name,
                'total_lessons' => $totalLessons,
            ],
        ]);
    }

    /**
     * Ensure any already-completed visible courses for this user have their
     * certificate record generated.
     *
     * @param  Collection<int, Course>  $courses
     */
    public function backfillForUser(User $user, Collection $courses, ?CarbonImmutable $now = null): void
    {
        $now ??= CarbonImmutable::now();

        foreach ($courses as $course) {
            $this->issueIfEligible($user, $course, $now);
        }
    }

    /**
     * @return array{
     *     id: int,
     *     certificate_code: string,
     *     issued_at: string,
     *     issued_date_label: string,
     *     student_name: string,
     *     course_id: int,
     *     course_name: string,
     *     course_description: string|null,
     *     total_lessons: int,
     *     template_image_url: string|null,
     *     config: array{name_x: int, name_y: int, name_color: string, name_size: string, show_date: bool, date_y: int, show_code: bool},
     *     learner_badge: array{name: string, description: string|null, image_url: string|null}
     * }
     */
    public function serialize(CourseCertificate $certificate, User $user): array
    {
        $course = $certificate->course;
        $meta = is_array($certificate->meta) ? $certificate->meta : [];
        $studentName = $this->resolveStudentName($user);
        $courseName = (string) ($course?->name ?? $meta['course_name'] ?? 'Course');

        return [
            'id' => (int) $certificate->id,
            'certificate_code' => (string) $certificate->certificate_code,
            'issued_at' => $certificate->issued_at->toIso8601String(),
            'issued_date_label' => $certificate->issued_at->format('F j, Y'),
            'student_name' => $studentName,
            'course_id' => (int) $certificate->course_id,
            'course_name' => $courseName,
            'course_description' => $course?->description,
            'certificate_status' => $course?->certificateStatus() ?? Course::CERTIFICATE_ENABLED,
            'total_lessons' => (int) ($meta['total_lessons'] ?? $course?->total_lessons ?? 0),
            'template_image_url' => $course?->certificate_template_image_url,
            'config' => $course !== null
                ? $course->normalizedCertificateConfig()
                : [
                    'name_x' => 50,
                    'name_y' => 50,
                    'name_color' => '#111827',
                    'name_size' => 'md',
                    'show_date' => true,
                    'date_y' => 66,
                    'show_code' => true,
                ],
            'learner_badge' => [
                'name' => filled($course?->learner_badge_name)
                    ? (string) $course->learner_badge_name
                    : "{$courseName} Graduate",
                'description' => filled($course?->learner_badge_description)
                    ? (string) $course->learner_badge_description
                    : "Awarded for completing all lessons in {$courseName}.",
                'image_url' => $course?->learner_badge_image_url,
            ],
        ];
    }

    private function generateUniqueCode(CarbonImmutable $now): string
    {
        do {
            $code = 'LSI-'.$now->format('Y').'-'.strtoupper(Str::random(6));
        } while (CourseCertificate::withoutGlobalScopes()->where('certificate_code', $code)->exists());

        return $code;
    }
}
