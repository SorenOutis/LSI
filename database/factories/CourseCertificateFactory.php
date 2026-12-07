<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<CourseCertificate>
 */
class CourseCertificateFactory extends Factory
{
    protected $model = CourseCertificate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'user_id' => User::factory(),
            'course_id' => Course::factory(),
            'certificate_code' => 'LSI-'.now()->format('Y').'-'.strtoupper(Str::random(6)),
            'issued_at' => CarbonImmutable::now(),
            'meta' => [
                'student_name' => fake()->name(),
                'course_name' => fake()->sentence(3),
                'total_lessons' => 4,
            ],
        ];
    }
}
