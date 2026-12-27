<?php

use App\Filament\Resources\CourseCertificates\Pages\CreateCourseCertificate;
use App\Filament\Resources\CourseCertificates\Pages\EditCourseCertificate;
use App\Filament\Resources\CourseCertificates\Pages\ListCourseCertificates;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseModule;
use App\Models\Exam;
use App\Models\Lesson;
use App\Models\Season;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Services\CertificateImageRenderer;
use App\Support\PaymentPricing;
use App\Support\WorkspaceContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Setting::setGlobal(PaymentPricing::KEY_SECTION_CERTIFICATE_PAID, '0');

    $this->workspace = Workspace::factory()->create();
    $this->season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);
    $this->section = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'BSCS-3A',
    ]);

    $this->student = User::factory()->create([
        'first_name' => 'Ada',
        'middle_name' => null,
        'last_name' => 'Lovelace',
        'current_workspace_id' => $this->workspace->id,
    ]);
    $this->student->workspaces()->attach($this->workspace->id, ['role' => Workspace::ROLE_STUDENT]);
    $this->student->sections()->attach($this->section->id, ['season_id' => $this->season->id]);

    $this->actingAs($this->student);
    $this->withoutVite();
});

function makeTinyPngBytes(int $width = 400, int $height = 280): string
{
    $img = imagecreatetruecolor($width, $height);
    $dark = imagecolorallocate($img, 18, 24, 38);
    imagefilledrectangle($img, 0, 0, $width, $height, $dark);
    ob_start();
    imagepng($img);
    $bytes = (string) ob_get_clean();
    imagedestroy($img);

    return $bytes;
}

it('issues a certificate with mixed alphanumeric IDs, hides blank templates, and renders personalized PNGs server-side', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('course-certificates/cs-template.png', makeTinyPngBytes(800, 560));
    Storage::disk('local')->put('course-certificate-signatures/director-sign.png', makeTinyPngBytes(200, 80));

    $course = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Computer Science Foundations',
        'certificate_template_image' => 'course-certificates/cs-template.png',
        'certificate_signature_image' => 'course-certificate-signatures/director-sign.png',
        'certificate_signatory_name' => 'Dr. Maria Santos',
        'certificate_signatory_title' => 'Course Director',
        'learner_badge_name' => 'CS Foundations Graduate',
        'learner_badge_description' => 'Completed Computer Science Foundations.',
        'learner_badge_image' => 'course-learner-badges/cs-badge.png',
    ]);
    $this->student->courses()->attach($course->id);

    // Default text color is dark charcoal for the cream certificate template.
    expect($course->normalizedCertificateConfig()['name_color'])->toBe('#252A2E');

    $module = CourseModule::factory()->forCourse($course)->create();
    $lesson1 = Lesson::factory()->forModule($module)->create(['sort_order' => 1]);
    $lesson2 = Lesson::factory()->forModule($module)->create(['sort_order' => 2]);

    // Completing 1 of 2 lessons does not issue a certificate yet.
    $this->post(route('courses.lesson.complete', [$course, $lesson1]))->assertRedirect();
    expect(CourseCertificate::count())->toBe(0);

    // Completing the final lesson automatically issues the certificate (idempotently).
    $this->post(route('courses.lesson.complete', [$course, $lesson2]))->assertRedirect();
    $this->post(route('courses.lesson.complete', [$course, $lesson2]))->assertRedirect();

    expect(CourseCertificate::count())->toBe(1);
    $cert = CourseCertificate::firstOrFail();

    expect($cert->user_id)->toBe($this->student->id)
        ->and($cert->course_id)->toBe($course->id)
        ->and($cert->certificate_code)->toMatch('/^LSI-\d{4}-[A-Z0-9]{8}$/')
        ->and($cert->certificate_code)->toMatch('/[A-Z]/')
        ->and($cert->certificate_code)->toMatch('/\d/')
        ->and($cert->verification_code)->toMatch('/^VRF-[A-Z0-9]{8}$/')
        ->and($cert->verification_code)->toMatch('/[A-Z]/')
        ->and($cert->verification_code)->toMatch('/\d/')
        ->and($cert->meta['student_name'])->toBe('Ada Lovelace');

    // /study exposes the earned certificate count and certificateId on the course card.
    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Index')
            ->where('certificates_count', 1)
            ->where('courses.0.certificateId', $cert->id));

    // /study/certificates never exposes the raw blank template URL; only authenticated render/download URLs.
    $this->get(route('study.certificates', ['preview' => $cert->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Certificates')
            ->where('studentName', 'Ada Lovelace')
            ->where('previewCertificateId', $cert->id)
            ->has('certificates', 1)
            ->where('certificates.0.student_name', 'Ada Lovelace')
            ->where('certificates.0.course_name', 'Computer Science Foundations')
            ->where('certificates.0.verification_code', $cert->verification_code)
            ->where('certificates.0.signatory_name', 'Dr. Maria Santos')
            ->where('certificates.0.config.name_color', '#252A2E')
            ->missing('certificates.0.template_image_url')
            ->where('certificates.0.uuid', $cert->uuid)
            ->where('certificates.0.public_url', route('certificate.public', ['uuid' => $cert->uuid]))
            ->where('certificates.0.render_url', route('study.certificates.render', ['certificate' => $cert->uuid]).'?v=released')
            ->where('certificates.0.download_url', route('study.certificates.download', ['certificate' => $cert->uuid]))
            ->where('certificates.0.learner_badge.name', 'CS Foundations Graduate')
            ->where('certificates.0.learner_badge.image_url', fn ($url) => is_string($url) && str_contains($url, 'course-learner-badges/cs-badge.png'))
            ->has('inProgressCourses', 0));

    // Server-side render and download use UUIDs and return valid PNG binaries (with lower-center QR code).
    $renderResponse = $this->get(route('study.certificates.render', ['certificate' => $cert->uuid]))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');
    expect(substr($renderResponse->getContent(), 0, 8))->toBe("\x89PNG\r\n\x1a\n");

    // Numeric ID is rejected on certificate render/download.
    $this->get('/study/certificates/'.$cert->id.'/render')->assertNotFound();

    $downloadResponse = $this->get(route('study.certificates.download', ['certificate' => $cert->uuid]))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');
    expect($downloadResponse->headers->get('Content-Disposition'))->toContain('attachment;');

    // Public QR scan URL /certificate/{uuid} verifies the certificate.
    $this->get(route('certificate.public', ['uuid' => $cert->uuid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Certificates/Verify')
            ->where('valid', true)
            ->where('certificate.uuid', $cert->uuid)
            ->where('certificate.student_name', 'Ada Lovelace')
            ->where('certificate.course_name', 'Computer Science Foundations')
            ->where('certificate.certificate_code', $cert->certificate_code)
            ->where('certificate.verification_code', $cert->verification_code)
            ->where('certificate.signatory_name', 'Dr. Maria Santos')
            ->where('certificate.sections.0', 'BSCS-3A'));

    // Public verification endpoint also validates verification_code.
    $this->get(route('certificates.verify', ['code' => $cert->verification_code]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Certificates/Verify')
            ->where('valid', true)
            ->where('certificate.student_name', 'Ada Lovelace'));

    // Courses, lessons, and exams all use UUIDs in generated URLs and reject sequential numeric IDs.
    $exam = Exam::factory()->create([
        'workspace_id' => $this->workspace->id,
        'section_id' => $this->section->id,
        'status' => 'published',
    ]);
    expect(Str::isUuid($course->uuid))->toBeTrue()
        ->and(Str::isUuid($lesson1->uuid))->toBeTrue()
        ->and(Str::isUuid($exam->uuid))->toBeTrue()
        ->and(Str::isUuid($cert->uuid))->toBeTrue()
        ->and(route('courses.lesson', [$course, $lesson1]))->toContain($course->uuid)->toContain($lesson1->uuid)
        ->and(route('exams.show', $exam))->toContain($exam->uuid)
        ->and(route('certificate.public', ['uuid' => $cert->uuid]))->toContain('/certificate/'.$cert->uuid);

    $this->get('/courses/'.$course->id)->assertNotFound();
    $this->get('/exams/'.$exam->id)->assertNotFound();

    $this->get(route('certificates.verify', ['code' => 'VRF-DOESNOTEXIST']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Certificates/Verify')
            ->where('valid', false)
            ->where('certificate', null));
});

it('draws each course title on the shared certificate template', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('course-certificates/shared.png', makeTinyPngBytes(800, 560));

    app(WorkspaceContext::class)->set($this->workspace);

    $courses = collect([
        'SQL & Relational Database Engineering',
        'Git, GitHub & Collaborative Engineering',
    ])->map(fn (string $name): Course => Course::factory()->forWorkspace($this->workspace)->create([
        'name' => $name,
        'certificate_template_image' => 'course-certificates/shared.png',
    ]));

    $certificates = $courses->map(fn (Course $course): CourseCertificate => CourseCertificate::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->student->id,
        'course_id' => $course->id,
    ]));

    $renderer = app(CertificateImageRenderer::class);
    $first = $renderer->renderPng($certificates[0], 'Ada Lovelace');
    $second = $renderer->renderPng($certificates[1], 'Ada Lovelace');

    expect(substr($first, 0, 8))->toBe("\x89PNG\r\n\x1a\n")
        ->and($first)->not->toBe($second)
        ->and($courses[0]->normalizedCertificateConfig())
        ->toHaveKeys(['title_x', 'title_y', 'title_color', 'title_size'])
        ->and($courses[0]->normalizedCertificateConfig()['date_x'])->toBe(35)
        ->and($courses[0]->normalizedCertificateConfig()['date_y'])->toBe(79)
        ->and($courses[0]->normalizedCertificateConfig()['show_verify'])->toBeFalse()
        ->and($courses[0]->normalizedCertificateConfig())
        ->toHaveKeys(['code_x', 'code_y', 'verify_x', 'verify_y'])
        ->and($courses[0]->normalizedCertificateConfig()['code_size'])->toBe('md');

    $courses[0]->update(['certificate_config' => ['code_size' => 'xl']]);
    expect($courses[0]->fresh()->normalizedCertificateConfig()['code_size'])->toBe('xl');

    $courses[0]->update(['certificate_config' => ['code_size' => 'huge']]);
    expect($courses[0]->fresh()->normalizedCertificateConfig()['code_size'])->toBe('md');
});

it('uses one text size for the completion date, Certificate ID and Verify ID', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('course-certificates/shared.png', makeTinyPngBytes(2000, 1403));

    app(WorkspaceContext::class)->set($this->workspace);

    $course = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'SQL & Relational Database Engineering',
        'certificate_template_image' => 'course-certificates/shared.png',
    ]);

    $certificate = CourseCertificate::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->student->id,
        'course_id' => $course->id,
        'certificate_code' => 'LSI-2026-K7M4P9X2',
        'verification_code' => 'VRF-9X4B2N7Q',
    ]);

    $renderer = app(CertificateImageRenderer::class);

    $regionHashes = function (string $size) use ($course, $certificate, $renderer): array {
        $course->update(['certificate_config' => ['code_size' => $size, 'show_verify' => true, 'name_color' => '#FFFFFF']]);
        $image = imagecreatefromstring($renderer->renderPng($certificate->fresh(), 'Ada Lovelace'));

        $hashes = [];

        foreach ([
            'date' => [0.35, 0.79],
            'code' => [0.65, 0.79],
            'verify' => [0.84, 0.84],
        ] as $key => [$centerXRatio, $centerYRatio]) {
            $centerX = (int) round(2000 * $centerXRatio);
            $centerY = (int) round(1403 * $centerYRatio);
            $crop = imagecrop($image, ['x' => $centerX - 180, 'y' => $centerY - 35, 'width' => 360, 'height' => 70]);
            ob_start();
            imagepng($crop);
            $hashes[$key] = md5((string) ob_get_clean());
        }

        return $hashes;
    };

    $small = $regionHashes('sm');
    $large = $regionHashes('xl');

    expect($small['date'])->not->toBe($large['date'])
        ->and($small['code'])->not->toBe($large['code'])
        ->and($small['verify'])->not->toBe($large['verify']);
});

it('prints the signatory name and title above the line and clear of the QR code', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('course-certificates/shared.png', makeTinyPngBytes(800, 560));

    app(WorkspaceContext::class)->set($this->workspace);

    $course = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'SQL & Relational Database Engineering',
        'certificate_template_image' => 'course-certificates/shared.png',
    ]);

    $certificate = CourseCertificate::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->student->id,
        'course_id' => $course->id,
    ]);

    $renderer = app(CertificateImageRenderer::class);

    $cropHash = function (array $box, ?string $name, ?string $title) use ($course, $certificate, $renderer): string {
        $course->update([
            'certificate_signatory_name' => $name,
            'certificate_signatory_title' => $title,
        ]);

        $image = imagecreatefromstring($renderer->renderPng($certificate->fresh(), 'Ada Lovelace'));
        $crop = imagecrop($image, $box);

        ob_start();
        imagepng($crop);

        return md5((string) ob_get_clean());
    };

    $signatureBox = ['x' => 180, 'y' => 420, 'width' => 170, 'height' => 80];
    $qrBox = ['x' => 368, 'y' => 435, 'width' => 60, 'height' => 60];

    $blankSignature = $cropHash($signatureBox, null, null);
    $blankQr = $cropHash($qrBox, null, null);

    $signedSignature = $cropHash($signatureBox, 'Soren Outis', 'Full Stack Developer & AI Engineer');
    $signedQr = $cropHash($qrBox, 'Soren Outis', 'Full Stack Developer & AI Engineer');

    expect($signedSignature)->not->toBe($blankSignature)
        ->and($signedQr)->toBe($blankQr);
});

it('keeps certificates and rendered PNGs private to the owning student', function (): void {
    $course = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Algorithms Track',
    ]);
    $this->student->courses()->attach($course->id);

    $module = CourseModule::factory()->forCourse($course)->create();
    Lesson::factory()->forModule($module)->create(['sort_order' => 1]);

    $otherStudent = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    $otherCert = CourseCertificate::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $otherStudent->id,
        'course_id' => $course->id,
    ]);

    $this->get(route('study.certificates'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Certificates')
            ->has('certificates', 0)
            ->has('inProgressCourses', 1)
            ->where('inProgressCourses.0.name', 'Algorithms Track'));

    // Another student cannot access the render or download endpoints.
    $this->get(route('study.certificates.render', ['certificate' => $otherCert->uuid]))->assertForbidden();
    $this->get(route('study.certificates.download', ['certificate' => $otherCert->uuid]))->assertForbidden();
});

it('skips issuing certificates and blocks rendering when a course certificate is coming_soon or disabled', function (string $status): void {
    $course = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Draft Cert Course',
        'certificate_status' => $status,
    ]);
    $this->student->courses()->attach($course->id);

    $module = CourseModule::factory()->forCourse($course)->create();
    $lesson = Lesson::factory()->forModule($module)->create(['sort_order' => 1]);

    $this->post(route('courses.lesson.complete', [$course, $lesson]))->assertRedirect();

    expect(CourseCertificate::count())->toBe(0);

    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('courses.0.certificateStatus', $status)
            ->where('courses.0.certificateId', null));

    $this->get(route('courses.show', $course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('course.certificateStatus', $status)
            ->where('course.certificateId', null));

    $manualCert = CourseCertificate::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->student->id,
        'course_id' => $course->id,
    ]);

    $this->get(route('study.certificates.render', ['certificate' => $manualCert->uuid]))->assertForbidden();
})->with([
    'coming soon' => Course::CERTIFICATE_COMING_SOON,
    'disabled' => Course::CERTIFICATE_DISABLED,
]);

it('provides full admin CRUD for issued certificates with student, section, and IDs', function (): void {
    $admin = User::factory()->create([
        'is_admin' => true,
        'is_super_admin' => true,
        'current_workspace_id' => $this->workspace->id,
    ]);
    $admin->workspaces()->attach($this->workspace->id, ['role' => Workspace::ROLE_ADMIN]);

    $course = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Web Development Essentials',
    ]);

    $this->actingAs($admin);
    app(WorkspaceContext::class)->set($this->workspace);

    // Create via Filament admin page
    Livewire::test(CreateCourseCertificate::class)
        ->fillForm([
            'user_id' => $this->student->id,
            'course_id' => $course->id,
            'issued_at' => '2026-12-08 10:00:00',
            'certificate_code' => 'LSI-2026-K7M4P9X2',
            'verification_code' => 'VRF-9X4B2N7Q',
            'meta' => [
                'student_name' => 'Ada Lovelace',
            ],
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    assertDatabaseHas(CourseCertificate::class, [
        'user_id' => $this->student->id,
        'course_id' => $course->id,
        'certificate_code' => 'LSI-2026-K7M4P9X2',
        'verification_code' => 'VRF-9X4B2N7Q',
    ]);

    $cert = CourseCertificate::where('certificate_code', 'LSI-2026-K7M4P9X2')->firstOrFail();

    // List table shows student, section, course, and IDs
    Livewire::test(ListCourseCertificates::class)
        ->assertCanSeeTableRecords([$cert])
        ->assertSee('Ada Lovelace')
        ->assertSee('BSCS-3A')
        ->assertSee('LSI-2026-K7M4P9X2')
        ->assertSee('VRF-9X4B2N7Q');

    // Edit record
    Livewire::test(EditCourseCertificate::class, ['record' => $cert->getRouteKey()])
        ->fillForm([
            'certificate_code' => 'LSI-2026-Z8W3Q5R4',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    assertDatabaseHas(CourseCertificate::class, [
        'id' => $cert->id,
        'certificate_code' => 'LSI-2026-Z8W3Q5R4',
    ]);
});

it('permanently removes revoked certificates from the student account and invalidates QR/verify URLs until restored', function (): void {
    $course = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Revocation Test Course',
    ]);
    $this->student->courses()->attach($course->id);

    $module = CourseModule::factory()->forCourse($course)->create();
    $lesson = Lesson::factory()->forModule($module)->create(['sort_order' => 1]);

    // Student finishes the course and earns the certificate.
    $this->post(route('courses.lesson.complete', [$course, $lesson]))->assertRedirect();
    $cert = CourseCertificate::firstOrFail();

    // QR public URL is valid before revocation.
    $this->get(route('certificate.public', ['uuid' => $cert->uuid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('valid', true));

    // Admin revokes (soft-deletes) the certificate.
    $cert->delete();

    // Revisiting /study/certificates does NOT auto-reissue it.
    $this->get(route('study.certificates'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('certificates', 0));

    // Re-completing the lesson does NOT auto-reissue it either.
    $this->post(route('courses.lesson.complete', [$course, $lesson]))->assertRedirect();
    expect(CourseCertificate::count())->toBe(0);

    // Render, download, QR scan URL, and Verify ID are all invalidated.
    $this->get(route('study.certificates.render', ['certificate' => $cert->uuid]))->assertNotFound();
    $this->get(route('study.certificates.download', ['certificate' => $cert->uuid]))->assertNotFound();
    $this->get(route('certificate.public', ['uuid' => $cert->uuid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('valid', false)->where('certificate', null));
    $this->get(route('certificates.verify', ['code' => $cert->verification_code]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('valid', false)->where('certificate', null));

    // Restoring in Admin makes it valid again on both student account and QR URL.
    $cert->restore();

    $this->get(route('study.certificates'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('certificates', 1));
    $this->get(route('certificate.public', ['uuid' => $cert->uuid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('valid', true));
});

it('resolves the certificate course and renders the template even without an active workspace context', function (): void {
    Storage::fake('local');
    Storage::disk('local')->put('course-certificates/ctx-template.png', makeTinyPngBytes(800, 560));

    $course = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Cross Context Course',
        'certificate_template_image' => 'course-certificates/ctx-template.png',
        'certificate_signatory_name' => 'Registrar Name',
    ]);

    $cert = CourseCertificate::factory()->create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->student->id,
        'course_id' => $course->id,
    ]);

    auth()->logout();
    app(WorkspaceContext::class)->clear();

    $loaded = CourseCertificate::withoutGlobalScope('workspace')
        ->with('course')
        ->findOrFail($cert->id);

    expect($loaded->course)->not->toBeNull()
        ->and($loaded->course->id)->toBe($course->id);

    $this->get(route('certificate.public', ['uuid' => $cert->uuid]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('valid', true)
            ->where('certificate.signatory_name', 'Registrar Name')
            ->where('certificate.course_name', 'Cross Context Course'));

    $png = app(CertificateImageRenderer::class)->renderPng($loaded, 'Ada Lovelace');
    $image = imagecreatefromstring($png);

    expect(imagesx($image))->toBe(800)
        ->and(imagesy($image))->toBe(560);
});
