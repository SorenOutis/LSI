<?php

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\Workspace;
use App\Services\CertificateImageRenderer;
use Database\Seeders\CourseCertificateSeeder;
use Illuminate\Support\Facades\Storage;

it('seeds the shared certificate template and overlay positions for every course', function (): void {
    Storage::fake('local');

    $workspace = Workspace::factory()->create();
    $courses = Course::factory()->count(2)->forWorkspace($workspace)->create();

    $this->seed(CourseCertificateSeeder::class);

    $template = Storage::disk('local')->get(CourseCertificateSeeder::TEMPLATE_PATH);

    expect($template)->not->toBeNull()
        ->and(substr((string) $template, 0, 8))->toBe("\x89PNG\r\n\x1a\n");

    foreach ($courses as $course) {
        $fresh = $course->fresh();

        expect($fresh->certificateStatus())->toBe(Course::CERTIFICATE_ENABLED)
            ->and($fresh->certificate_template_image)->toBe(CourseCertificateSeeder::TEMPLATE_PATH)
            ->and($fresh->certificate_signatory_name)->toBeNull()
            ->and($fresh->certificate_signatory_title)->toBeNull()
            ->and($fresh->normalizedCertificateConfig())->toBe(Course::defaultCertificateConfig());
    }

    $certificate = CourseCertificate::factory()->create([
        'workspace_id' => $workspace->id,
        'course_id' => $courses->first()->id,
    ]);

    $png = app(CertificateImageRenderer::class)->renderPng($certificate, 'Ada Lovelace');

    expect(substr($png, 0, 8))->toBe("\x89PNG\r\n\x1a\n");
});

it('clears the legacy signatory name and role on courses using the shared template', function (): void {
    Storage::fake('local');

    $workspace = Workspace::factory()->create();
    $course = Course::factory()->forWorkspace($workspace)->create([
        'certificate_signatory_name' => CourseCertificateSeeder::SIGNATORY_NAME,
        'certificate_signatory_title' => CourseCertificateSeeder::LEGACY_SIGNATORY_TITLE,
    ]);

    $this->seed(CourseCertificateSeeder::class);

    expect($course->fresh()->certificate_signatory_name)->toBeNull()
        ->and($course->fresh()->certificate_signatory_title)->toBeNull();
});

it('replaces an outdated shared template file when re-seeded', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put(CourseCertificateSeeder::TEMPLATE_PATH, 'outdated-template-bytes');

    $this->seed(CourseCertificateSeeder::class);

    $template = Storage::disk('local')->get(CourseCertificateSeeder::TEMPLATE_PATH);

    expect($template)->not->toBe('outdated-template-bytes')
        ->and(substr((string) $template, 0, 8))->toBe("\x89PNG\r\n\x1a\n");
});

it('keeps certificate positions and a custom template that already exist', function (): void {
    Storage::fake('local');

    $workspace = Workspace::factory()->create();
    $course = Course::factory()->forWorkspace($workspace)->create([
        'certificate_template_image' => 'course-certificates/custom.png',
        'certificate_signatory_name' => 'Jane Signer',
        'certificate_signatory_title' => 'Registrar',
        'certificate_config' => ['name_y' => 40, 'code_size' => 'lg'],
    ]);

    $this->seed(CourseCertificateSeeder::class);

    $config = $course->fresh()->normalizedCertificateConfig();

    expect($config['name_y'])->toBe(40)
        ->and($config['code_size'])->toBe('lg')
        ->and($config['date_x'])->toBe(35)
        ->and($config['date_y'])->toBe(79)
        ->and($config['code_x'])->toBe(65)
        ->and($config['code_y'])->toBe(79)
        ->and($config['show_verify'])->toBeFalse()
        ->and($config['verify_x'])->toBe(84)
        ->and($course->fresh()->certificate_template_image)->toBe('course-certificates/custom.png')
        ->and($course->fresh()->certificate_signatory_name)->toBe('Jane Signer')
        ->and($course->fresh()->certificate_signatory_title)->toBe('Registrar');
});
