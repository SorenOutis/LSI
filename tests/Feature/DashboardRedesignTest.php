<?php

use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Season;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Support\PaymentPricing;
use App\Support\StudyPreferences;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

it('shares courseCatalog, certificateSummary, and dailyGoal for a section student on dashboard', function (): void {
    Setting::setGlobal(PaymentPricing::KEY_SECTION_CERTIFICATE_PAID, '1');

    $workspace = Workspace::factory()->create();
    $season = Season::factory()->active()->create(['workspace_id' => $workspace->id]);
    $section = Section::factory()->forSeason($season)->create([
        'workspace_id' => $workspace->id,
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);

    $student = User::factory()->create([
        'current_workspace_id' => $workspace->id,
        'has_paid_course_access' => false,
    ]);
    $student->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_STUDENT]);
    $student->sections()->attach($section->id, ['season_id' => $season->id]);

    StudyPreferences::save($student, [
        'goals' => ['earn_certificate'],
        'subjects' => [],
        'level' => 'starting',
        'daily_minutes' => 20,
    ]);

    $paidCourse = Course::factory()->forWorkspace($workspace)->create([
        'name' => 'SQL Mastery',
        'is_published' => true,
    ]);
    $pendingCourse = Course::factory()->forWorkspace($workspace)->create([
        'name' => 'Git Workflows',
        'is_published' => true,
    ]);

    $student->courses()->attach([$paidCourse->id, $pendingCourse->id]);

    foreach ([$paidCourse, $pendingCourse] as $course) {
        $module = CourseModule::factory()->forCourse($course)->create(['sort_order' => 1]);
        Lesson::factory()->forModule($module)->create(['sort_order' => 1, 'is_published' => true]);
    }

    CourseCertificate::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $student->id,
        'course_id' => $paidCourse->id,
        'paid_at' => now(),
    ]);

    $pendingCert = CourseCertificate::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $student->id,
        'course_id' => $pendingCourse->id,
        'paid_at' => null,
        'issued_at' => now()->addSecond(),
    ]);

    $this->actingAs($student)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('courseCatalog', 2)
            ->where('dailyGoal.targetMinutes', 20)
            ->where('dailyGoal.targetCards', 20)
            ->where('dailyGoal.completedCards', 0)
            ->where('dailyGoal.progressPercent', 0)
            ->where('dailyGoal.met', false)
            ->where('certificateSummary.total', 2)
            ->where('certificateSummary.released', 1)
            ->where('certificateSummary.pendingPaymentCount', 1)
            ->where('certificateSummary.pendingCert.id', $pendingCert->id)
            ->where('certificateSummary.pendingCert.courseName', 'Git Workflows'));
});

it('shares courseCatalog, empty certificateSummary, and default dailyGoal for a self-study guest', function (): void {
    $workspace = Workspace::factory()->create();
    $guest = User::factory()->create([
        'current_workspace_id' => $workspace->id,
        'has_paid_course_access' => false,
    ]);
    $guest->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_STUDENT]);

    $course = Course::factory()->forWorkspace($workspace)->create([
        'name' => 'Foundations',
        'is_published' => true,
    ]);
    $guest->courses()->attach($course->id);
    $module = CourseModule::factory()->forCourse($course)->create(['sort_order' => 1]);
    Lesson::factory()->forModule($module)->create(['sort_order' => 1, 'is_published' => true]);

    $this->actingAs($guest)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('courseCatalog', 1)
            ->where('courseCatalog.0.name', 'Foundations')
            ->where('courseCatalog.0.isCompleted', false)
            ->where('dailyGoal.targetMinutes', 10)
            ->where('dailyGoal.targetCards', 10)
            ->where('certificateSummary.total', 0)
            ->where('certificateSummary.released', 0)
            ->where('certificateSummary.pendingPaymentCount', 0)
            ->where('certificateSummary.pendingCert', null));
});
