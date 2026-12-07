<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Services\CourseCatalogService;
use App\Services\CourseCertificateService;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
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
                'url' => $course['nextLesson']['url'] ?? route('courses.show', $course['id']),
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
}
