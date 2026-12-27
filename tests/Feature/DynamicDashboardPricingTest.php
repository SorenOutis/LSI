<?php

use App\Filament\Pages\AiSettings;
use App\Filament\Pages\PricingSettings;
use App\Filament\Widgets\WorkspacePricingWidget;
use App\Models\Course;
use App\Models\CourseModule;
use App\Models\Lesson;
use App\Models\Season;
use App\Models\Section;
use App\Models\Setting;
use App\Models\StudyDeck;
use App\Models\User;
use App\Models\Workspace;
use App\Services\StripeCourseCheckoutService;
use App\Support\PaymentPricing;
use App\Support\StudyPreferences;
use App\Support\WorkspaceContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Setting::flushAllCaches();
    config()->set('services.stripe.secret', null);
});

it('computes default and updated dynamic pricing for students and workspaces', function (): void {
    expect(PaymentPricing::courseAccessPricePhp())->toBe(499)
        ->and(PaymentPricing::certificateReleasePricePhp())->toBe(199)
        ->and(PaymentPricing::workspaceSeatMonthlyPricePhp())->toBe(49)
        ->and(PaymentPricing::workspaceSeatSemesterPricePhp())->toBe(199)
        ->and(PaymentPricing::workspaceSeatMonthlyPriceLabel())->toBe('₱49')
        ->and(PaymentPricing::workspaceSeatSemesterPriceLabel())->toBe('₱199')
        ->and(PaymentPricing::workspaceSeatTotalPhp(10, 'monthly'))->toBe(490)
        ->and(PaymentPricing::workspaceSeatTotalPhp(10, 'semester'))->toBe(1990)
        ->and(PaymentPricing::workspaceSeatSemesterSavingsPercent())->toBe(19);

    Setting::setGlobal(PaymentPricing::KEY_COURSE_ACCESS_PRICE_PHP, '799');
    Setting::setGlobal(PaymentPricing::KEY_CERTIFICATE_RELEASE_PRICE_PHP, '249');
    Setting::setGlobal(PaymentPricing::KEY_WORKSPACE_SEAT_MONTHLY_PRICE_PHP, '60');
    Setting::setGlobal(PaymentPricing::KEY_WORKSPACE_SEAT_SEMESTER_PRICE_PHP, '240');

    expect(PaymentPricing::courseAccessPricePhp())->toBe(799)
        ->and(PaymentPricing::courseAccessPriceLabel())->toBe('₱799')
        ->and(PaymentPricing::certificateReleasePricePhp())->toBe(249)
        ->and(PaymentPricing::certificateReleasePriceLabel())->toBe('₱249')
        ->and(PaymentPricing::workspaceSeatMonthlyPricePhp())->toBe(60)
        ->and(PaymentPricing::workspaceSeatSemesterPricePhp())->toBe(240)
        ->and(PaymentPricing::workspaceSeatTotalPhp(5, 'monthly'))->toBe(300)
        ->and(PaymentPricing::workspaceSeatTotalPhp(5, 'semester'))->toBe(1200)
        ->and(PaymentPricing::workspaceSeatSemesterSavingsPercent())->toBe(20);
});

it('allows super admin to update all global pricing settings via PricingSettings', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $this->actingAs($superAdmin);

    Livewire::test(PricingSettings::class)
        ->set('data.'.PaymentPricing::KEY_COURSE_ACCESS_PRICE_PHP, 899)
        ->set('data.'.PaymentPricing::KEY_CERTIFICATE_RELEASE_PRICE_PHP, 299)
        ->set('data.'.PaymentPricing::KEY_WORKSPACE_SEAT_MONTHLY_PRICE_PHP, 75)
        ->set('data.'.PaymentPricing::KEY_WORKSPACE_SEAT_SEMESTER_PRICE_PHP, 275)
        ->call('save')
        ->assertNotified('Pricing & trial settings saved');

    Setting::flushAllCaches();

    expect(PaymentPricing::courseAccessPricePhp())->toBe(899)
        ->and(PaymentPricing::certificateReleasePricePhp())->toBe(299)
        ->and(PaymentPricing::workspaceSeatMonthlyPricePhp())->toBe(75)
        ->and(PaymentPricing::workspaceSeatSemesterPricePhp())->toBe(275);
});

it('prevents non-super admin from accessing PricingSettings or AiSettings', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    expect(PricingSettings::canAccess())->toBeFalse()
        ->and(AiSettings::canAccess())->toBeFalse();
});

it('shows WorkspacePricingWidget only to non-super-admin accounts', function (): void {
    $student = User::factory()->create(['is_admin' => false, 'is_super_admin' => false]);
    $admin = User::factory()->admin()->create();
    $superAdmin = User::factory()->superAdmin()->create();

    $this->actingAs($student);
    expect(WorkspacePricingWidget::canView())->toBeFalse();

    $this->actingAs($superAdmin);
    expect(WorkspacePricingWidget::canView())->toBeFalse();

    $this->actingAs($admin);
    expect(WorkspacePricingWidget::canView())->toBeTrue();
});

it('renders dynamic seat totals, switches cycles, and confirms payment on WorkspacePricingWidget', function (): void {
    Setting::setGlobal(PaymentPricing::KEY_COURSE_ACCESS_PRICE_PHP, '699');
    Setting::setGlobal(PaymentPricing::KEY_CERTIFICATE_RELEASE_PRICE_PHP, '149');
    Setting::setGlobal(PaymentPricing::KEY_WORKSPACE_SEAT_MONTHLY_PRICE_PHP, '50');
    Setting::setGlobal(PaymentPricing::KEY_WORKSPACE_SEAT_SEMESTER_PRICE_PHP, '200');

    $workspace = Workspace::factory()->create(['name' => 'Alpha Academy']);
    $admin = User::factory()->admin()->create();
    $teachers = User::factory()->admin()->count(3)->create();

    $workspace->users()->attach($admin->id, ['role' => Workspace::ROLE_OWNER]);
    foreach ($teachers as $teacher) {
        $workspace->users()->attach($teacher->id, ['role' => Workspace::ROLE_ADMIN]);
        $teacher->forceFill(['current_workspace_id' => $workspace->id])->save();
    }
    $admin->forceFill(['current_workspace_id' => $workspace->id])->save();
    app(WorkspaceContext::class)->set($workspace);

    $this->actingAs($admin);

    Livewire::test(WorkspacePricingWidget::class)
        ->assertSee('Alpha Academy')
        ->assertSee('4 active seats')
        ->assertSee('₱200')
        ->assertSee('₱800')
        ->assertSee('₱699')
        ->assertSee('₱149')
        ->call('setBillingCycle', 'monthly')
        ->assertSet('billingCycle', 'monthly')
        ->assertSee('₱50')
        ->call('openCheckoutModal')
        ->assertSet('showCheckoutModal', true)
        ->set('paymentMethod', 'maya')
        ->call('confirmSeatPayment')
        ->assertSet('showCheckoutModal', false)
        ->assertSee('WORKSPACE PLAN CONFIRMED')
        ->assertSee('Payment Confirmed')
        ->assertSee('Maya (Demo Checkout)')
        ->assertSee('4 seats × ₱50 / seat / mo')
        ->call('dismissPaymentConfirmation')
        ->assertSet('paymentConfirmation', null);
});

it('shares live dynamic pricing props on student dashboard', function (): void {
    Setting::setGlobal(PaymentPricing::KEY_COURSE_ACCESS_PRICE_PHP, '649');
    Setting::setGlobal(PaymentPricing::KEY_CERTIFICATE_RELEASE_PRICE_PHP, '179');
    Setting::setGlobal(PaymentPricing::KEY_SECTION_CERTIFICATE_PAID, '1');

    $workspace = Workspace::factory()->create();
    $student = User::factory()->create([
        'current_workspace_id' => $workspace->id,
        'has_paid_course_access' => false,
    ]);
    $student->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_STUDENT]);

    $this->actingAs($student)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pricing.hasPaidCourseAccess', false)
            ->where('pricing.courseAccessPricePhp', 649)
            ->where('pricing.courseAccessPriceLabel', '₱649')
            ->where('pricing.certificateReleasePricePhp', 179)
            ->where('pricing.certificateReleasePriceLabel', '₱179')
            ->where('pricing.sectionCertificatePaymentRequired', true)
            ->where('pricing.checkoutUrl', route('courses.access.checkout'))
            ->where('pricing.joinSectionUrl', route('sections.join-by-code')));
});

it('returns dynamic amountLabel in paymentConfirmation on student course access checkout', function (): void {
    Setting::setGlobal(PaymentPricing::KEY_COURSE_ACCESS_PRICE_PHP, '888');

    $workspace = Workspace::factory()->create();
    $student = User::factory()->create([
        'current_workspace_id' => $workspace->id,
        'has_paid_course_access' => false,
    ]);
    $student->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_STUDENT]);

    $this->actingAs($student)
        ->postJson(route('courses.access.checkout'), [
            'payment_method' => 'gcash',
            'billing_name' => 'Test Learner',
        ])
        ->assertOk()
        ->assertJsonPath('unlocked', true)
        ->assertJsonPath('paymentConfirmation.status', 'succeeded')
        ->assertJsonPath('paymentConfirmation.amountLabel', '₱888')
        ->assertJsonPath('paymentConfirmation.receiptEmail', $student->email)
        ->assertJsonPath('paymentConfirmation.invoiceNumber', fn ($inv): bool => is_string($inv) && str_starts_with($inv, 'INV-'));

    expect($student->fresh()->has_paid_course_access)->toBeTrue();

    $this->actingAs($student->fresh())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pricing.hasPaidCourseAccess', true)
            ->where('pricing.latestReceipt.amountLabel', '₱888')
            ->where('pricing.latestReceipt.receiptEmail', $student->email)
            ->where('pricing.latestReceipt.invoiceNumber', fn ($inv): bool => is_string($inv) && str_starts_with($inv, 'INV-')));
});

it('shares live dynamic pricing props on the welcome page', function (): void {
    Setting::setGlobal(PaymentPricing::KEY_COURSE_ACCESS_PRICE_PHP, '749');
    Setting::setGlobal(PaymentPricing::KEY_CERTIFICATE_RELEASE_PRICE_PHP, '229');
    Setting::setGlobal(PaymentPricing::KEY_SECTION_CERTIFICATE_PAID, '1');
    Setting::setGlobal(PaymentPricing::KEY_WORKSPACE_SEAT_MONTHLY_PRICE_PHP, '60');
    Setting::setGlobal(PaymentPricing::KEY_WORKSPACE_SEAT_SEMESTER_PRICE_PHP, '240');

    $workspace = Workspace::factory()->create();
    $course = Course::factory()->forWorkspace($workspace)->create([
        'name' => 'Welcome Preview Course',
        'is_published' => true,
        'is_global' => true,
    ]);
    $module = CourseModule::factory()->forCourse($course)->create([
        'title' => 'Core Foundations',
        'sort_order' => 1,
    ]);
    Lesson::factory()->forModule($module)->create(['sort_order' => 1, 'is_published' => true]);

    $this->get(route('home'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pricing.courseAccessPricePhp', 749)
            ->where('pricing.courseAccessPriceLabel', '₱749')
            ->where('pricing.certificateReleasePricePhp', 229)
            ->where('pricing.certificateReleasePriceLabel', '₱229')
            ->where('pricing.sectionCertificatePaymentRequired', true)
            ->where('pricing.workspaceSeatMonthlyPricePhp', 60)
            ->where('pricing.workspaceSeatMonthlyPriceLabel', '₱60')
            ->where('pricing.workspaceSeatSemesterPricePhp', 240)
            ->where('pricing.workspaceSeatSemesterPriceLabel', '₱240')
            ->where('pricing.workspaceSeatSemesterSavingsPercent', 20)
            ->where('pricing.workspaceDiscount3mPercent', PaymentPricing::DEFAULT_WORKSPACE_DISCOUNT_3M_PERCENT)
            ->where('pricing.workspaceDiscount6mPercent', PaymentPricing::DEFAULT_WORKSPACE_DISCOUNT_6M_PERCENT)
            ->where('pricing.workspaceDiscount12mPercent', PaymentPricing::DEFAULT_WORKSPACE_DISCOUNT_12M_PERCENT)
            ->has('pricing.workspaceDurationOptions', 4)
            ->has('featuredCourses', 1)
            ->where('featuredCourses.0.name', 'Welcome Preview Course')
            ->where('featuredCourses.0.firstModuleTitle', 'Core Foundations')
            ->where('featuredCourses.0.lessonsCount', 1));
});

it('shares live dynamic pricing props for a senior high school student on dashboard', function (): void {
    Setting::setGlobal(PaymentPricing::KEY_COURSE_ACCESS_PRICE_PHP, '599');
    Setting::setGlobal(PaymentPricing::KEY_CERTIFICATE_RELEASE_PRICE_PHP, '149');
    Setting::setGlobal(PaymentPricing::KEY_SECTION_CERTIFICATE_PAID, '1');

    $workspace = Workspace::factory()->create();
    $season = Season::factory()->active()->create(['workspace_id' => $workspace->id]);
    $shsSection = Section::factory()->forSeason($season)->create([
        'workspace_id' => $workspace->id,
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
    ]);

    $shsStudent = User::factory()->create([
        'current_workspace_id' => $workspace->id,
        'has_paid_course_access' => false,
    ]);
    $shsStudent->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_STUDENT]);
    $shsStudent->sections()->attach($shsSection->id, ['season_id' => $season->id]);

    $this->actingAs($shsStudent);
    expect($shsStudent->fresh()->isSeniorHighStudent())->toBeTrue();

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('pricing.hasPaidCourseAccess', false)
            ->where('pricing.isSectionStudent', true)
            ->where('pricing.courseAccessPricePhp', 599)
            ->where('pricing.courseAccessPriceLabel', '₱599')
            ->where('pricing.certificateReleasePricePhp', 149)
            ->where('pricing.certificateReleasePriceLabel', '₱149')
            ->where('pricing.sectionCertificatePaymentRequired', true));
});

it('keeps onboarding subject course visible after payment even if SHS student skipped opt-in', function (): void {
    $workspace = Workspace::factory()->create();
    $season = Season::factory()->active()->create(['workspace_id' => $workspace->id]);
    $shsSection = Section::factory()->forSeason($season)->create([
        'workspace_id' => $workspace->id,
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
    ]);

    $course = Course::factory()->forWorkspace($workspace)->create([
        'name' => 'SQL & Relational Database Engineering',
        'is_published' => true,
    ]);
    $module = CourseModule::factory()->forCourse($course)->create(['sort_order' => 1]);
    $lesson = Lesson::factory()->forModule($module)->create(['sort_order' => 1, 'is_published' => true]);
    StudyDeck::factory()->create([
        'workspace_id' => $workspace->id,
        'source_lesson_id' => $lesson->id,
        'subject' => 'SQL & Databases',
        'status' => 'published',
    ]);

    $shsStudent = User::factory()->create([
        'current_workspace_id' => $workspace->id,
        'has_paid_course_access' => false,
    ]);
    $shsStudent->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_STUDENT]);
    $shsStudent->sections()->attach($shsSection->id, ['season_id' => $season->id]);

    StudyPreferences::save($shsStudent, [
        'goals' => ['pass_exams'],
        'subjects' => ['SQL & Databases'],
        'level' => 'starting',
        'daily_minutes' => 10,
    ]);
    $shsStudent->markOnboardingTour('shs-it-courses-optin', 'skipped');

    app(StripeCourseCheckoutService::class)->grantCourseAccess($shsStudent, 'pi_shs_onboarding_keep');

    $this->actingAs($shsStudent->fresh())
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('courseCatalog', 1)
            ->where('courseCatalog.0.name', 'SQL & Relational Database Engineering')
            ->where('pricing.hasPaidCourseAccess', true));
});

it('allows a subscribed non-SHS student to add courses from the dashboard', function (): void {
    $workspace = Workspace::factory()->create();
    $course = Course::factory()->forWorkspace($workspace)->create([
        'name' => 'Python Automation',
        'is_published' => true,
    ]);
    $module = CourseModule::factory()->forCourse($course)->create(['sort_order' => 1]);
    Lesson::factory()->forModule($module)->create(['sort_order' => 1, 'is_published' => true]);

    $proStudent = User::factory()->create([
        'current_workspace_id' => $workspace->id,
        'has_paid_course_access' => true,
    ]);
    $proStudent->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_STUDENT]);

    $this->actingAs($proStudent)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('shsCourseOptIn.needed', false)
            ->where('shsCourseOptIn.canOptIn', true)
            ->has('shsCourseOptIn.courses', 1)
            ->where('shsCourseOptIn.courses.0.name', 'Python Automation'));

    $this->actingAs($proStudent)
        ->post(route('dashboard.shs-courses.store'), [
            'action' => 'enroll',
            'course_ids' => [$course->id],
        ])
        ->assertRedirect();

    expect($proStudent->fresh()->courses()->whereKey($course->id)->exists())->toBeTrue();
});
