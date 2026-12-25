<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\User;
use App\Services\CertificateImageRenderer;
use App\Services\CourseCatalogService;
use App\Services\CourseCertificateService;
use App\Support\PaymentPricing;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class StudyCertificateController extends Controller
{
    public function index(
        Request $request,
        CourseCatalogService $catalog,
        CourseCertificateService $certificateService,
    ): Response {
        $user = $request->user();
        $now = CarbonImmutable::now();

        $visibleCourseIds = $catalog->visibleCourseIds($user);

        if ($visibleCourseIds->isNotEmpty()) {
            $visibleCourses = Course::query()
                ->whereIn('id', $visibleCourseIds)
                ->get()
                ->filter(fn (Course $course): bool => $course->isVisibleTo($user))
                ->values();

            $certificateService->backfillForUser($user, $visibleCourses, $now);
        }

        $earnedCertificates = CourseCertificate::query()
            ->where('user_id', $user->id)
            ->with('course')
            ->latest('issued_at')
            ->get();

        $earnedCourseIds = $earnedCertificates->pluck('course_id')->flip();

        $certificates = $earnedCertificates
            ->map(fn (CourseCertificate $certificate): array => $certificateService->serialize($certificate, $user))
            ->values()
            ->all();

        $inProgressCourses = $catalog->forUser($user)
            ->filter(fn (array $course): bool => ! $earnedCourseIds->has($course['id']))
            ->map(fn (array $course): array => [
                'id' => $course['id'],
                'name' => $course['name'],
                'description' => $course['description'],
                'cover_photo' => $course['cover_photo'],
                'totalLessons' => $course['totalLessons'],
                'completedLessons' => $course['completedLessons'],
                'progress' => $course['progress'],
                'url' => $course['nextLesson']['url'] ?? route('courses.show', $course['uuid'] ?? $course['id']),
                'learner_badge_name' => $course['learnerBadgeName'] ?? null,
                'learner_badge_image_url' => $course['learnerBadgeImageUrl'] ?? null,
            ])
            ->values()
            ->all();

        $previewId = $request->integer('preview') ?: null;

        return Inertia::render('Study/Certificates', [
            'certificates' => $certificates,
            'inProgressCourses' => $inProgressCourses,
            'previewCertificateId' => $previewId,
            'studentName' => $certificateService->resolveStudentName($user),
        ]);
    }

    public function render(
        Request $request,
        string $certificate,
        CourseCertificateService $certificateService,
        CertificateImageRenderer $renderer,
    ): HttpResponse {
        $record = $this->resolveAuthorizedCertificate($request->user(), $certificate);
        $studentName = $certificateService->resolveDisplayStudentName($record);
        $isReleased = $record->isReleasedFor($request->user());
        $png = $renderer->renderPng(
            $record,
            $studentName,
            watermarked: ! $isReleased,
            watermarkText: PaymentPricing::watermarkText(),
        );

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'inline; filename="certificate-'.$record->certificate_code.'.png"',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function download(
        Request $request,
        string $certificate,
        CourseCertificateService $certificateService,
        CertificateImageRenderer $renderer,
    ): HttpResponse {
        $record = $this->resolveAuthorizedCertificate($request->user(), $certificate);

        if (! $record->isReleasedFor($request->user())) {
            abort(403, 'Complete payment to release and download this certificate.');
        }

        $studentName = $certificateService->resolveDisplayStudentName($record);
        $png = $renderer->renderPng($record, $studentName);
        $slug = Str::slug((string) ($record->course?->name ?? 'certificate')) ?: 'certificate';
        $filename = "certificate-{$slug}-{$record->certificate_code}.png";

        return response($png, 200, [
            'Content-Type' => 'image/png',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store, no-cache, must-revalidate',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    public function publicShow(string $uuid, CourseCertificateService $certificateService): Response
    {
        $trimmed = trim($uuid);

        $certificate = Str::isUuid($trimmed)
            ? CourseCertificate::withoutGlobalScope('workspace')
                ->with(['user.sections', 'course'])
                ->where('uuid', $trimmed)
                ->first()
            : null;

        return $this->renderVerificationPage($trimmed, $certificate, $certificateService);
    }

    public function verify(string $code, CourseCertificateService $certificateService): Response
    {
        $trimmed = trim($code);
        $normalized = strtoupper($trimmed);

        $certificate = CourseCertificate::withoutGlobalScope('workspace')
            ->with(['user.sections', 'course'])
            ->where(function ($query) use ($trimmed, $normalized): void {
                $query->where('verification_code', $normalized)
                    ->orWhere('certificate_code', $normalized);

                if (Str::isUuid($trimmed)) {
                    $query->orWhere('uuid', $trimmed);
                }
            })
            ->first();

        return $this->renderVerificationPage($normalized, $certificate, $certificateService);
    }

    private function renderVerificationPage(
        string $queryCode,
        ?CourseCertificate $certificate,
        CourseCertificateService $certificateService,
    ): Response {
        return Inertia::render('Certificates/Verify', [
            'queryCode' => $queryCode,
            'valid' => $certificate !== null,
            'released' => $certificate !== null ? $certificate->isReleasedFor($certificate->user) : false,
            'certificate' => $certificate !== null ? [
                'uuid' => (string) $certificate->uuid,
                'certificate_code' => (string) $certificate->certificate_code,
                'verification_code' => (string) $certificate->verification_code,
                'student_name' => $certificateService->resolveDisplayStudentName($certificate),
                'course_name' => (string) ($certificate->course?->name ?? ($certificate->meta['course_name'] ?? 'Course')),
                'issued_date_label' => $certificate->issued_at->format('F j, Y'),
                'signatory_name' => $certificate->course?->certificate_signatory_name,
                'signatory_title' => $certificate->course?->certificate_signatory_title,
                'sections' => $certificate->user?->sections->pluck('name')->values()->all() ?? [],
            ] : null,
        ]);
    }

    private function resolveAuthorizedCertificate(User $user, string $certificateKey): CourseCertificate
    {
        if (! Str::isUuid($certificateKey)) {
            abort(404);
        }

        $record = CourseCertificate::withoutGlobalScope('workspace')
            ->with(['course', 'user'])
            ->where('uuid', $certificateKey)
            ->firstOrFail();

        if ($user->is_admin) {
            if ($record->workspace_id !== null && $user->current_workspace_id !== null && (int) $record->workspace_id !== (int) $user->current_workspace_id) {
                abort(403);
            }

            return $record;
        }

        if ((int) $record->user_id !== (int) $user->id) {
            abort(403);
        }

        if ($record->course !== null && ! $record->course->certificatesEnabled()) {
            abort(403);
        }

        return $record;
    }
}
