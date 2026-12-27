<?php

use App\Filament\Pages\StudentCourseProgress;
use App\Filament\Resources\CourseCertificates\Pages\CreateCourseCertificate;
use App\Filament\Resources\CourseCertificates\Pages\ListCourseCertificates;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\LessonUserProgress;
use App\Models\Season;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Support\PaymentPricing;
use App\Support\WorkspaceContext;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);
    $this->section = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'BSCS-2A',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);

    $this->admin = User::factory()->create([
        'is_admin' => true,
        'is_super_admin' => true,
        'current_workspace_id' => $this->workspace->id,
    ]);
    $this->admin->workspaces()->attach($this->workspace->id, ['role' => Workspace::ROLE_ADMIN]);

    $this->student = User::factory()->create([
        'first_name' => 'Carlo',
        'last_name' => 'Mendoza',
        'current_workspace_id' => $this->workspace->id,
        'has_paid_course_access' => false,
    ]);
    $this->student->workspaces()->attach($this->workspace->id, ['role' => Workspace::ROLE_STUDENT]);
    $this->student->sections()->attach($this->section->id, ['season_id' => $this->season->id]);

    $this->course = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Algorithms 101',
        'is_published' => true,
    ]);
    $this->module = CourseModule::factory()->forCourse($this->course)->create(['sort_order' => 1]);
    $this->lesson1 = Lesson::factory()->forModule($this->module)->create(['sort_order' => 1, 'is_published' => true]);
    $this->lesson2 = Lesson::factory()->forModule($this->module)->create(['sort_order' => 2, 'is_published' => true]);

    Setting::setGlobal(PaymentPricing::KEY_SECTION_CERTIFICATE_PAID, '1');
    Setting::setGlobal(PaymentPricing::KEY_CERTIFICATE_RELEASE_PRICE_PHP, '199');

    app(WorkspaceContext::class)->set($this->workspace->id);
    $this->actingAs($this->admin);
});

it('shows student progress and lets admin finish a course requiring payment, release free, or require payment again', function (): void {
    Livewire::test(StudentCourseProgress::class)
        ->assertOk()
        ->assertSee('0 / 2 lessons (0%)')
        ->assertSee('Not Earned')
        ->callAction(
            TestAction::make('finishAndIssue')->table($this->student),
            ['payment_mode' => 'require_payment'],
        )
        ->assertNotified()
        ->assertSee('2 / 2 lessons (100%)')
        ->assertSee('Pending Payment');

    expect(LessonUserProgress::where('user_id', $this->student->id)->where('completed', true)->count())->toBe(2);

    $cert = CourseCertificate::withoutGlobalScope('workspace')->firstOrFail();
    expect($cert->isReleasedFor($this->student))->toBeFalse();

    // Student cannot download while pending payment.
    $this->actingAs($this->student)
        ->get(route('study.certificates.download', $cert->uuid))
        ->assertForbidden();

    // Admin releases the certificate for free.
    $this->actingAs($this->admin);
    Livewire::test(StudentCourseProgress::class)
        ->callAction(TestAction::make('releaseFree')->table($this->student))
        ->assertNotified()
        ->assertSee('Released');

    $cert->refresh();
    expect($cert->isReleasedFor($this->student))->toBeTrue()
        ->and($cert->paid_at)->not->toBeNull()
        ->and($this->student->notifications()->where('data->type', 'certificate_released')->count())->toBe(1);

    // Student can now download.
    $this->actingAs($this->student)
        ->get(route('study.certificates.download', $cert->uuid))
        ->assertOk();

    // Admin flips it back to require payment.
    $this->actingAs($this->admin);
    Livewire::test(StudentCourseProgress::class)
        ->callAction(TestAction::make('requirePayment')->table($this->student))
        ->assertNotified()
        ->assertSee('Pending Payment');

    $cert->refresh();
    expect($cert->isReleasedFor($this->student))->toBeFalse()
        ->and($cert->paid_at)->toBeNull();

    $this->actingAs($this->student)
        ->get(route('study.certificates.download', $cert->uuid))
        ->assertForbidden();
});

it('lets admin finish a course and release the certificate immediately without payment', function (): void {
    Livewire::test(StudentCourseProgress::class)
        ->callAction(
            TestAction::make('finishAndIssue')->table($this->student),
            ['payment_mode' => 'waive_payment'],
        )
        ->assertNotified()
        ->assertSee('2 / 2 lessons (100%)')
        ->assertSee('Released');

    $cert = CourseCertificate::withoutGlobalScope('workspace')->firstOrFail();
    expect($cert->isReleasedFor($this->student))->toBeTrue();

    $this->actingAs($this->student)
        ->get(route('study.certificates.download', $cert->uuid))
        ->assertOk();
});

it('supports paid/free toggle when issuing via CreateCourseCertificate and row actions on ListCourseCertificates', function (): void {
    // Issue requiring payment (default toggle off).
    Livewire::test(CreateCourseCertificate::class)
        ->fillForm([
            'user_id' => $this->student->id,
            'course_id' => $this->course->id,
            'release_without_payment' => false,
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertRedirect();

    $cert = CourseCertificate::withoutGlobalScope('workspace')->firstOrFail();
    expect($cert->isReleasedFor($this->student))->toBeFalse();

    // Release Free via Issued Certificates table action.
    Livewire::test(ListCourseCertificates::class)
        ->assertSee('Pending Payment')
        ->callAction(TestAction::make('releaseFree')->table($cert))
        ->assertNotified()
        ->assertSee('Released');

    expect($cert->fresh()->isReleasedFor($this->student))->toBeTrue();

    // Require Payment via Issued Certificates table action.
    Livewire::test(ListCourseCertificates::class)
        ->callAction(TestAction::make('requirePayment')->table($cert))
        ->assertNotified()
        ->assertSee('Pending Payment');

    expect($cert->fresh()->isReleasedFor($this->student))->toBeFalse();
});
