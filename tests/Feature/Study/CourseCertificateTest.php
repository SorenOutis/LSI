<?php

use App\Filament\Resources\CourseCertificates\Pages\CreateCourseCertificate;
use App\Filament\Resources\CourseCertificates\Pages\EditCourseCertificate;
use App\Filament\Resources\CourseCertificates\Pages\ListCourseCertificates;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Season;
use App\Models\Section;
use App\Models\User;
use App\Models\Workspace;
use App\Support\WorkspaceContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

use function Pest\Laravel\assertDatabaseHas;

uses(RefreshDatabase::class);

beforeEach(function (): void {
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

    // Default text color is white for dark templates.
    expect($course->normalizedCertificateConfig()['name_color'])->toBe('#FFFFFF');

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
            ->where('certificates.0.config.name_color', '#FFFFFF')
            ->missing('certificates.0.template_image_url')
            ->where('certificates.0.render_url', route('study.certificates.render', ['certificate' => $cert->id]))
            ->where('certificates.0.download_url', route('study.certificates.download', ['certificate' => $cert->id]))
            ->where('certificates.0.learner_badge.name', 'CS Foundations Graduate')
            ->where('certificates.0.learner_badge.image_url', fn ($url) => is_string($url) && str_contains($url, 'course-learner-badges/cs-badge.png'))
            ->has('inProgressCourses', 0));

    // Server-side render and download return valid PNG binaries.
    $renderResponse = $this->get(route('study.certificates.render', ['certificate' => $cert->id]))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');
    expect(substr($renderResponse->getContent(), 0, 8))->toBe("\x89PNG\r\n\x1a\n");

    $downloadResponse = $this->get(route('study.certificates.download', ['certificate' => $cert->id]))
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png');
    expect($downloadResponse->headers->get('Content-Disposition'))->toContain('attachment;');

    // Public verification endpoint validates both verification_code and certificate_code.
    $this->get(route('certificates.verify', ['code' => $cert->verification_code]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Certificates/Verify')
            ->where('valid', true)
            ->where('certificate.student_name', 'Ada Lovelace')
            ->where('certificate.course_name', 'Computer Science Foundations')
            ->where('certificate.certificate_code', $cert->certificate_code)
            ->where('certificate.verification_code', $cert->verification_code)
            ->where('certificate.signatory_name', 'Dr. Maria Santos')
            ->where('certificate.sections.0', 'BSCS-3A'));

    $this->get(route('certificates.verify', ['code' => 'VRF-DOESNOTEXIST']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Certificates/Verify')
            ->where('valid', false)
            ->where('certificate', null));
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
    $this->get(route('study.certificates.render', ['certificate' => $otherCert->id]))->assertForbidden();
    $this->get(route('study.certificates.download', ['certificate' => $otherCert->id]))->assertForbidden();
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

    $this->get(route('study.certificates.render', ['certificate' => $manualCert->id]))->assertForbidden();
})->with([
    'coming soon' => Course::CERTIFICATE_COMING_SOON,
    'disabled' => Course::CERTIFICATE_DISABLED,
]);

it('provides full admin CRUD for issued certificates with student, section, and IDs', function (): void {
    $admin = User::factory()->create([
        'is_admin' => true,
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
    Livewire::test(EditCourseCertificate::class, ['record' => $cert->id])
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
