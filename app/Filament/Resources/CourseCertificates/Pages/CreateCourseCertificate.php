<?php

namespace App\Filament\Resources\CourseCertificates\Pages;

use App\Filament\Resources\CourseCertificates\CourseCertificateResource;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\User;
use App\Services\CourseCertificateService;
use Filament\Resources\Pages\CreateRecord;

class CreateCourseCertificate extends CreateRecord
{
    protected static string $resource = CourseCertificateResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $service = app(CourseCertificateService::class);
        $course = Course::query()->find($data['course_id'] ?? null);
        $user = User::query()->find($data['user_id'] ?? null);

        if ($user !== null && $course !== null) {
            CourseCertificate::withoutGlobalScope('workspace')
                ->onlyTrashed()
                ->where('user_id', $user->id)
                ->where('course_id', $course->id)
                ->forceDelete();
        }

        $data['workspace_id'] = $course?->workspace_id ?? auth()->user()?->current_workspace_id;

        if (blank($data['certificate_code'] ?? null)) {
            $data['certificate_code'] = $service->generateUniqueCode();
        }

        if (blank($data['verification_code'] ?? null)) {
            $data['verification_code'] = $service->generateUniqueVerificationCode();
        }

        $meta = is_array($data['meta'] ?? null) ? $data['meta'] : [];

        if (blank($meta['student_name'] ?? null) && $user !== null) {
            $meta['student_name'] = $service->resolveStudentName($user);
        }

        if (blank($meta['course_name'] ?? null) && $course !== null) {
            $meta['course_name'] = (string) $course->name;
        }

        $data['meta'] = $meta;

        return $data;
    }
}
