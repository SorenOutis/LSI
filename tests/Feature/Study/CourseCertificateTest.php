<?php

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Season;
use App\Models\Section;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);
    $this->section = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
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

it('automatically issues a certificate with account name and admin-uploaded template when a course reaches 100%', function (): void {
    $course = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Computer Science Foundations',
        'certificate_template_image' => 'course-certificates/cs-template.png',
        'certificate_config' => [
            'name_x' => 50,
            'name_y' => 48,
            'name_color' => '#0f172a',
            'name_size' => 'lg',
            'show_date' => true,
            'date_y' => 68,
            'show_code' => true,
        ],
        'learner_badge_name' => 'CS Foundations Graduate',
        'learner_badge_description' => 'Completed Computer Science Foundations.',
        'learner_badge_image' => 'course-learner-badges/cs-badge.png',
    ]);
    $this->student->courses()->attach($course->id);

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
        ->and($cert->certificate_code)->toStartWith('LSI-')
        ->and($cert->meta['student_name'])->toBe('Ada Lovelace');

    // /study exposes the earned certificate count and certificateId on the course card.
    $this->get(route('study.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Index')
            ->where('certificates_count', 1)
            ->where('courses.0.certificateId', $cert->id));

    // /study/certificates renders the uploaded template, account name, and course learner badge.
    $this->get(route('study.certificates', ['preview' => $cert->id]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Certificates')
            ->where('studentName', 'Ada Lovelace')
            ->where('previewCertificateId', $cert->id)
            ->has('certificates', 1)
            ->where('certificates.0.student_name', 'Ada Lovelace')
            ->where('certificates.0.course_name', 'Computer Science Foundations')
            ->where('certificates.0.config.name_y', 48)
            ->where('certificates.0.config.name_color', '#0f172a')
            ->where('certificates.0.learner_badge.name', 'CS Foundations Graduate')
            ->where('certificates.0.template_image_url', fn ($url) => is_string($url) && str_contains($url, 'course-certificates/cs-template.png'))
            ->where('certificates.0.learner_badge.image_url', fn ($url) => is_string($url) && str_contains($url, 'course-learner-badges/cs-badge.png'))
            ->has('inProgressCourses', 0));
});

it('keeps certificates private to the owning student and lists incomplete courses as in progress', function (): void {
    $course = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Algorithms Track',
    ]);
    $this->student->courses()->attach($course->id);

    $module = CourseModule::factory()->forCourse($course)->create();
    Lesson::factory()->forModule($module)->create(['sort_order' => 1]);

    $otherStudent = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
    CourseCertificate::factory()->create([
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
});

it('skips issuing certificates and exposes certificateStatus when a course certificate is coming_soon or disabled', function (string $status): void {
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
})->with([
    'coming soon' => Course::CERTIFICATE_COMING_SOON,
    'disabled' => Course::CERTIFICATE_DISABLED,
]);
