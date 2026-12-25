<?php

use App\Enums\StudyDeckStatus;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyDeck;
use App\Models\User;
use App\Models\Workspace;
use App\Study\StudyDeckPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config()->set('services.stripe.secret', null);

    $this->workspace = Workspace::factory()->create();
    $this->season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);
    $this->section = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'BSCS-1A',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);

    $this->guest = User::factory()->create([
        'current_workspace_id' => $this->workspace->id,
        'has_paid_course_access' => false,
    ]);
    $this->guest->workspaces()->attach($this->workspace->id, ['role' => Workspace::ROLE_STUDENT]);

    $this->course = Course::factory()->forWorkspace($this->workspace)->create([
        'name' => 'SQL Mastery',
        'is_published' => true,
        'enforce_sequence' => false,
    ]);

    $this->module1 = CourseModule::factory()->forCourse($this->course)->create(['sort_order' => 1, 'title' => 'Module 1']);
    $this->module2 = CourseModule::factory()->forCourse($this->course)->create(['sort_order' => 2, 'title' => 'Module 2']);

    $this->lesson1 = Lesson::factory()->forModule($this->module1)->create(['sort_order' => 1, 'is_published' => true, 'title' => 'Free Lesson']);
    $this->lesson2 = Lesson::factory()->forModule($this->module2)->create(['sort_order' => 1, 'is_published' => true, 'title' => 'Paid Lesson']);

    // Make the course visible to the guest via published study decks.
    $this->module1Deck = StudyDeck::factory()->forWorkspace($this->workspace)->create([
        'source_lesson_id' => $this->lesson1->id,
        'status' => StudyDeckStatus::Published,
    ]);
    $this->module2Deck = StudyDeck::factory()->forWorkspace($this->workspace)->create([
        'source_lesson_id' => $this->lesson2->id,
        'status' => StudyDeckStatus::Published,
    ]);

    $this->actingAs($this->guest);
    $this->withoutVite();
});

it('allows registered guests to access Module 1 for free while locking Modules 2+', function (): void {
    expect($this->guest->isGuestLearner())->toBeTrue()
        ->and($this->guest->hasFullCourseAccess())->toBeFalse();

    $this->get(route('courses.show', $this->course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Show')
            ->where('paywall.locked', true)
            ->where('paywall.isGuest', true)
            ->where('paywall.freeModulesCount', 1)
            ->where('paywall.lockedModulesCount', 1)
            ->where('modules.0.lessons.0.paywallLocked', false)
            ->where('modules.0.lessons.0.locked', false)
            ->where('modules.1.lessons.0.paywallLocked', true)
            ->where('modules.1.lessons.0.locked', true));

    // Module 1 is accessible and completable.
    $this->get(route('courses.lesson', [$this->course, $this->lesson1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Lesson')
            ->where('nextLessonPaywalled', true)
            ->where('paywall.locked', true));

    $this->post(route('courses.lesson.complete', [$this->course, $this->lesson1]))
        ->assertRedirect();

    // Module 2+ direct access redirects to syllabus with openPaywall flash.
    $this->get(route('courses.lesson', [$this->course, $this->lesson2]))
        ->assertRedirect(route('courses.show', $this->course))
        ->assertSessionHas('openPaywall', true);

    // Module 2+ completion endpoint returns 403.
    $this->post(route('courses.lesson.complete', [$this->course, $this->lesson2]))
        ->assertForbidden();

    // Practice start on a Module 2 deck redirects to syllabus with openPaywall flash.
    $this->post(route('study.practice.start', $this->module2Deck))
        ->assertRedirect(route('courses.show', $this->course))
        ->assertSessionHas('openPaywall', true);
});

it('unlocks Modules 2+ immediately after completing the demo checkout', function (): void {
    $this->post(route('courses.access.checkout'), [
        'payment_method' => 'gcash',
        'billing_name' => 'Guest Learner',
    ])->assertRedirect()->assertSessionHas('success');

    $this->guest->refresh();

    expect($this->guest->has_paid_course_access)->toBeTrue()
        ->and($this->guest->course_access_paid_at)->not->toBeNull()
        ->and($this->guest->course_access_payment_reference)->toMatch('/^PAY-\d{4}-[A-Z0-9]{8}$/')
        ->and($this->guest->hasFullCourseAccess())->toBeTrue();

    $this->get(route('courses.show', $this->course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('paywall.locked', false)
            ->where('modules.1.lessons.0.paywallLocked', false));

    $this->get(route('courses.lesson', [$this->course, $this->lesson2]))
        ->assertOk();
});

it('unlocks Modules 2+ for free when a guest joins a class section', function (): void {
    $this->guest->sections()->attach($this->section->id, ['season_id' => $this->season->id]);

    expect($this->guest->fresh()->isGuestLearner())->toBeFalse()
        ->and($this->guest->fresh()->hasFullCourseAccess())->toBeTrue();

    $this->get(route('courses.show', $this->course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('paywall.locked', false)
            ->where('modules.1.lessons.0.paywallLocked', false));

    $this->get(route('courses.lesson', [$this->course, $this->lesson2]))
        ->assertOk();
});

it('unlocks Modules 2+ when an admin grants paid course access', function (): void {
    $this->guest->update(['has_paid_course_access' => true]);

    $this->get(route('courses.show', $this->course))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('paywall.locked', false)
            ->where('modules.1.lessons.0.paywallLocked', false));

    $this->get(route('courses.lesson', [$this->course, $this->lesson2]))
        ->assertOk();
});

it('locks the post-Module-1 continue step and opens the paywall modal via ?unlock=1', function (): void {
    $this->get(route('courses.show', ['course' => $this->course, 'unlock' => 1]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Courses/Show')
            ->where('openPaywall', true)
            ->where('paywall.locked', true));

    // Complete Module 1 as an unpaid guest.
    $this->post(route('courses.lesson.complete', [$this->course, $this->lesson1]))
        ->assertRedirect();

    $path = app(StudyDeckPath::class);
    $nextStep = $path->nextStep($this->module1Deck, $this->guest, 'practice');

    expect($nextStep['label'])->toBe('Unlock Module 2+')
        ->and($nextStep['url'])->toContain('?unlock=1');

    // Once paid, the same step switches back to Continue course.
    $this->guest->update(['has_paid_course_access' => true]);
    $paidNextStep = $path->nextStep($this->module1Deck, $this->guest->fresh(), 'practice');

    expect($paidNextStep['label'])->toBe('Continue course')
        ->and($paidNextStep['url'])->not->toContain('?unlock=1');
});
