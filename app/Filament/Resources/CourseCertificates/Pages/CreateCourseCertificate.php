<?php

namespace App\Filament\Resources\CourseCertificates\Pages;

use App\Filament\Resources\CourseCertificates\CourseCertificateResource;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\User;
use App\Services\CourseCertificateService;
use Carbon\CarbonImmutable;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Support\Str;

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

        $releaseFree = (bool) ($data['release_without_payment'] ?? false);
        unset($data['release_without_payment']);

        $meta = is_array($data['meta'] ?? null) ? $data['meta'] : [];
        $meta['require_payment'] = ! $releaseFree;

        if (blank($meta['student_name'] ?? null) && $user !== null) {
            $meta['student_name'] = $service->resolveStudentName($user);
        }

        if (blank($meta['course_name'] ?? null) && $course !== null) {
            $meta['course_name'] = (string) $course->name;
        }

        $data['meta'] = $meta;

        if ($releaseFree) {
            $data['paid_at'] = CarbonImmutable::now();
            $data['payment_reference'] = 'ADMIN-WAIVED-'.strtoupper(Str::random(6));
            $data['payment_amount_centavos'] = 0;
        } else {
            $data['paid_at'] = null;
            $data['payment_reference'] = null;
            $data['payment_amount_centavos'] = null;
        }

        return $data;
    }
}
