<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonUserProgress;
use App\Models\User;
use App\Support\PaymentPricing;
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

    public function resolveDisplayStudentName(CourseCertificate $certificate, ?User $fallbackUser = null): string
    {
        $meta = is_array($certificate->meta) ? $certificate->meta : [];
        $override = trim((string) ($meta['student_name'] ?? ''));

        if ($override !== '') {
            return $override;
        }

        $user = $fallbackUser ?? $certificate->user;

        return $user !== null ? $this->resolveStudentName($user) : 'Student';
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

        $moduleIds = CourseModule::withoutGlobalScope('workspace')
            ->where('course_id', $course->id)
            ->pluck('id');

        $lessonIds = Lesson::withoutGlobalScope('workspace')
            ->where('is_published', true)
            ->whereIn('course_module_id', $moduleIds)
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

        $existing = CourseCertificate::withoutGlobalScope('workspace')
            ->withTrashed()
            ->where('user_id', $user->id)
            ->where('course_id', $course->id)
            ->first();

        if ($existing !== null) {
            if ($existing->trashed()) {
                return null;
            }

            if (blank($existing->verification_code)) {
                $existing->forceFill([
                    'verification_code' => $this->generateUniqueVerificationCode(),
                ])->save();
            }

            return $existing;
        }

        return CourseCertificate::withoutGlobalScope('workspace')->create([
            'workspace_id' => $course->workspace_id,
            'user_id' => $user->id,
            'course_id' => $course->id,
            'certificate_code' => $this->generateUniqueCode($now),
            'verification_code' => $this->generateUniqueVerificationCode(),
            'issued_at' => $now,
            'meta' => [
                'student_name' => $this->resolveStudentName($user),
                'course_name' => (string) $course->name,
                'total_lessons' => $totalLessons,
            ],
        ]);
    }

    /**
     * Mark every published lesson in a course completed for the given student,
     * issue (or restore) their certificate, and apply the chosen payment mode.
     */
    public function completeCourseForStudent(
        User $student,
        Course $course,
        bool $requirePayment = true,
        ?CarbonImmutable $now = null,
    ): ?CourseCertificate {
        $now ??= CarbonImmutable::now();

        $moduleIds = CourseModule::withoutGlobalScope('workspace')
            ->where('course_id', $course->id)
            ->pluck('id');

        $lessonIds = Lesson::withoutGlobalScope('workspace')
            ->where('is_published', true)
            ->whereIn('course_module_id', $moduleIds)
            ->pluck('id');

        foreach ($lessonIds as $lessonId) {
            $progress = LessonUserProgress::query()->firstOrNew([
                'user_id' => $student->id,
                'lesson_id' => $lessonId,
            ]);

            $progress->completed = true;
            $progress->completed_at ??= $now;

            if ($progress->quiz_score === null) {
                $progress->quiz_score = 100;
            }

            $progress->save();
        }

        if (! $course->certificatesEnabled()) {
            return null;
        }

        $existing = CourseCertificate::withoutGlobalScope('workspace')
            ->withTrashed()
            ->where('user_id', $student->id)
            ->where('course_id', $course->id)
            ->first();

        if ($existing !== null && $existing->trashed()) {
            $existing->restore();
        }

        $certificate = $existing ?? $this->issueIfEligible($student, $course, $now);

        if ($certificate === null) {
            return null;
        }

        return $this->applyReleaseMode($certificate, $requirePayment);
    }

    /**
     * Explicitly set whether a certificate requires payment before download
     * or is waived/released immediately for free.
     */
    public function applyReleaseMode(CourseCertificate $certificate, bool $requirePayment): CourseCertificate
    {
        $meta = is_array($certificate->meta) ? $certificate->meta : [];
        $meta['require_payment'] = $requirePayment;

        if (! $requirePayment) {
            $certificate->forceFill(['meta' => $meta])->save();

            if ($certificate->paid_at === null) {
                $reference = 'ADMIN-WAIVED-'.strtoupper(Str::random(6));
                app(PolarCheckoutService::class)->grantCertificateRelease($certificate, $reference, 0);
            }
        } else {
            $certificate->forceFill([
                'paid_at' => null,
                'payment_reference' => null,
                'payment_amount_centavos' => null,
                'meta' => $meta,
            ])->save();
        }

        return $certificate->refresh();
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
     * Serialize an earned certificate for the student UI.
     *
     * Note: Raw blank template and signature paths/URLs are intentionally never
     * exposed here; the client only receives authenticated server-rendered
     * endpoints (`render_url` and `download_url`).
     *
     * @return array<string, mixed>
     */
    public function serialize(CourseCertificate $certificate, User $user): array
    {
        if (blank($certificate->verification_code)) {
            $certificate->forceFill([
                'verification_code' => $this->generateUniqueVerificationCode(),
            ])->save();
        }

        $course = $certificate->course;
        $meta = is_array($certificate->meta) ? $certificate->meta : [];
        $studentName = $this->resolveDisplayStudentName($certificate, $user);
        $courseName = (string) ($course?->name ?? $meta['course_name'] ?? 'Course');
        $verificationCode = (string) $certificate->verification_code;
        $certificateUuid = (string) $certificate->uuid;
        $isReleased = $certificate->isReleasedFor($user);
        $renderUrl = route('study.certificates.render', ['certificate' => $certificateUuid])
            .'?v='.($isReleased ? 'released' : 'preview');

        return [
            'id' => (int) $certificate->id,
            'uuid' => $certificateUuid,
            'certificate_code' => (string) $certificate->certificate_code,
            'verification_code' => $verificationCode,
            'public_url' => route('certificate.public', ['uuid' => $certificateUuid]),
            'verify_url' => route('certificate.public', ['uuid' => $certificateUuid]),
            'render_url' => $renderUrl,
            'download_url' => route('study.certificates.download', ['certificate' => $certificateUuid]),
            'is_released' => $isReleased,
            'requires_payment' => ! $isReleased,
            'release_price_label' => PaymentPricing::certificateReleasePriceLabel($course),
            'checkout_url' => route('study.certificates.checkout', ['certificate' => $certificateUuid]),
            'stripe_enabled' => app(PolarCheckoutService::class)->isConfigured(),
            'polar_enabled' => app(PolarCheckoutService::class)->isConfigured(),
            'watermark_text' => PaymentPricing::watermarkText(),
            'issued_at' => $certificate->issued_at->toIso8601String(),
            'issued_date_label' => $certificate->issued_at->format('F j, Y'),
            'student_name' => $studentName,
            'course_id' => (int) $certificate->course_id,
            'course_name' => $courseName,
            'course_description' => $course?->description,
            'certificate_status' => $course?->certificateStatus() ?? Course::CERTIFICATE_ENABLED,
            'total_lessons' => (int) ($meta['total_lessons'] ?? $course?->total_lessons ?? 0),
            'has_template' => filled($course?->certificate_template_image),
            'signatory_name' => $course?->certificate_signatory_name,
            'signatory_title' => $course?->certificate_signatory_title,
            'config' => $course !== null
                ? $course->normalizedCertificateConfig()
                : Course::defaultCertificateConfig(),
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

    public function generateUniqueCode(?CarbonImmutable $now = null): string
    {
        $now ??= CarbonImmutable::now();

        do {
            $code = 'LSI-'.$now->format('Y').'-'.self::generateMixedAlphanumeric(8);
        } while (CourseCertificate::withoutGlobalScope('workspace')->withTrashed()->where('certificate_code', $code)->exists());

        return $code;
    }

    public function generateUniqueVerificationCode(): string
    {
        do {
            $code = 'VRF-'.self::generateMixedAlphanumeric(8);
        } while (CourseCertificate::withoutGlobalScope('workspace')->withTrashed()->where('verification_code', $code)->exists());

        return $code;
    }

    /**
     * Generate an uppercase mixed alphanumeric string guaranteed to contain
     * both letters and digits (omitting visually ambiguous 0/O/1/I).
     */
    public static function generateMixedAlphanumeric(int $length = 8): string
    {
        $letters = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $digits = '23456789';
        $all = $letters.$digits;
        $chars = [];

        $guaranteedLetters = min(3, max(1, (int) floor($length / 3)));
        $guaranteedDigits = min(3, max(1, (int) floor($length / 3)));

        for ($i = 0; $i < $guaranteedLetters; $i++) {
            $chars[] = $letters[random_int(0, strlen($letters) - 1)];
        }

        for ($i = 0; $i < $guaranteedDigits; $i++) {
            $chars[] = $digits[random_int(0, strlen($digits) - 1)];
        }

        while (count($chars) < $length) {
            $chars[] = $all[random_int(0, strlen($all) - 1)];
        }

        for ($i = count($chars) - 1; $i > 0; $i--) {
            $j = random_int(0, $i);
            [$chars[$i], $chars[$j]] = [$chars[$j], $chars[$i]];
        }

        return implode('', $chars);
    }
}
