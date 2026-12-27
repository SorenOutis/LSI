<?php

use App\Filament\Pages\PaymentsSales;
use App\Filament\Widgets\WorkspacePricingWidget;
use App\Mail\PaymentInvoiceMail;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\PaymentTransaction;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Services\StripeCourseCheckoutService;
use App\Support\PaymentPricing;
use App\Support\WorkspaceContext;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    Setting::flushAllCaches();
});

it('records payment transactions and queues invoice emails for course access, certificate release, and workspace seats', function (): void {
    Mail::fake();

    Setting::setGlobal(PaymentPricing::KEY_COURSE_ACCESS_PRICE_PHP, '499');
    Setting::setGlobal(PaymentPricing::KEY_CERTIFICATE_RELEASE_PRICE_PHP, '199');
    Setting::setGlobal(PaymentPricing::KEY_WORKSPACE_SEAT_MONTHLY_PRICE_PHP, '50');
    Setting::setGlobal(PaymentPricing::KEY_WORKSPACE_SEAT_SEMESTER_PRICE_PHP, '200');

    $workspace = Workspace::factory()->create(['name' => 'Beta School']);
    $student = User::factory()->create([
        'current_workspace_id' => $workspace->id,
        'has_paid_course_access' => false,
    ]);
    $student->workspaces()->attach($workspace->id, ['role' => Workspace::ROLE_STUDENT]);

    $course = Course::factory()->forWorkspace($workspace)->create(['name' => 'SQL Engineering']);
    $certificate = CourseCertificate::factory()->create([
        'workspace_id' => $workspace->id,
        'user_id' => $student->id,
        'course_id' => $course->id,
        'paid_at' => null,
    ]);

    $stripe = app(StripeCourseCheckoutService::class);

    $stripe->grantCourseAccess($student, 'pi_test_course_123');
    $stripe->grantCertificateRelease($certificate, 'pi_test_cert_456', 19900);

    $admin = User::factory()->admin()->create();
    $workspace->users()->attach($admin->id, ['role' => Workspace::ROLE_OWNER]);
    $admin->forceFill(['current_workspace_id' => $workspace->id])->save();
    app(WorkspaceContext::class)->set($workspace);

    $this->actingAs($admin);

    Livewire::test(WorkspacePricingWidget::class)
        ->call('setBillingCycle', 'monthly')
        ->set('paymentMethod', 'gcash')
        ->call('confirmSeatPayment');

    expect(PaymentTransaction::query()->where('reference', 'pi_test_course_123')->first())
        ->not->toBeNull()
        ->type->toBe(PaymentTransaction::TYPE_COURSE_ACCESS)
        ->provider->toBe('Stripe')
        ->amount_centavos->toBe(49900);

    expect(PaymentTransaction::query()->where('reference', 'pi_test_cert_456')->first())
        ->not->toBeNull()
        ->type->toBe(PaymentTransaction::TYPE_CERTIFICATE_RELEASE)
        ->provider->toBe('Stripe')
        ->amount_centavos->toBe(19900);

    $seatTx = PaymentTransaction::query()->where('type', PaymentTransaction::TYPE_WORKSPACE_SEATS)->first();
    expect($seatTx)
        ->not->toBeNull()
        ->workspace_id->toBe($workspace->id)
        ->amount_centavos->toBe(5000); // 1 billable educator seat (student is included in the 35-student allowance) * 50 PHP

    Mail::assertQueued(PaymentInvoiceMail::class, 3);
    Mail::assertQueued(PaymentInvoiceMail::class, fn (PaymentInvoiceMail $mail): bool => $mail->hasTo($student->email)
        && $mail->transaction->reference === 'pi_test_course_123');
    Mail::assertQueued(PaymentInvoiceMail::class, fn (PaymentInvoiceMail $mail): bool => $mail->hasTo($student->email)
        && $mail->transaction->reference === 'pi_test_cert_456');
    Mail::assertQueued(PaymentInvoiceMail::class, fn (PaymentInvoiceMail $mail): bool => $mail->hasTo($admin->email)
        && $mail->transaction->type === PaymentTransaction::TYPE_WORKSPACE_SEATS);
});

it('restricts PaymentsSales page to super admins only', function (): void {
    $student = User::factory()->create(['is_admin' => false, 'is_super_admin' => false]);
    $admin = User::factory()->admin()->create();
    $superAdmin = User::factory()->superAdmin()->create();

    $this->actingAs($student);
    expect(PaymentsSales::canAccess())->toBeFalse();

    $this->actingAs($admin);
    expect(PaymentsSales::canAccess())->toBeFalse();

    $this->actingAs($superAdmin);
    expect(PaymentsSales::canAccess())->toBeTrue();
});

it('renders sales summary totals and references on PaymentsSales page for super admin', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $student = User::factory()->create(['name' => 'Juan Dela Cruz', 'email' => 'juan@example.com']);

    PaymentTransaction::query()->create([
        'user_id' => $student->id,
        'type' => PaymentTransaction::TYPE_COURSE_ACCESS,
        'status' => 'paid',
        'amount_centavos' => 49900,
        'currency' => 'PHP',
        'provider' => 'Stripe',
        'reference' => 'pi_live_summary_001',
        'paid_at' => now(),
    ]);

    PaymentTransaction::query()->create([
        'user_id' => $student->id,
        'type' => PaymentTransaction::TYPE_CERTIFICATE_RELEASE,
        'status' => 'paid',
        'amount_centavos' => 19900,
        'currency' => 'PHP',
        'provider' => 'Stripe',
        'reference' => 'pi_live_cert_002',
        'paid_at' => now(),
    ]);

    $this->actingAs($superAdmin);

    Livewire::test(PaymentsSales::class)
        ->assertOk()
        ->assertSee('Total Sales (All Time)')
        ->assertSee('₱698')
        ->assertSee('₱499')
        ->assertSee('₱199')
        ->assertSee('pi_live_summary_001')
        ->assertSee('pi_live_cert_002')
        ->assertSee('Juan Dela Cruz');
});

it('allows super admin to resend an invoice email from PaymentsSales', function (): void {
    Mail::fake();

    $superAdmin = User::factory()->superAdmin()->create();
    $student = User::factory()->create(['name' => 'Maria Clara', 'email' => 'maria@example.com']);

    $tx = PaymentTransaction::query()->create([
        'user_id' => $student->id,
        'type' => PaymentTransaction::TYPE_COURSE_ACCESS,
        'status' => 'paid',
        'amount_centavos' => 49900,
        'currency' => 'PHP',
        'provider' => 'Stripe',
        'reference' => 'pi_resend_test_999',
        'paid_at' => now(),
    ]);

    $this->actingAs($superAdmin);

    Livewire::test(PaymentsSales::class)
        ->callAction(TestAction::make('resendInvoice')->table($tx))
        ->assertNotified('Invoice sent');

    Mail::assertQueued(PaymentInvoiceMail::class, fn (PaymentInvoiceMail $mail): bool => $mail->hasTo('maria@example.com')
        && $mail->transaction->id === $tx->id
        && str_starts_with($mail->invoiceNumber(), 'INV-'));
});

it('computes the 30-day revenue trend and exports transactions as CSV', function (): void {
    $superAdmin = User::factory()->superAdmin()->create();
    $student = User::factory()->create(['name' => 'Ana Santos', 'email' => 'ana@example.com']);

    PaymentTransaction::query()->create([
        'user_id' => $student->id,
        'type' => PaymentTransaction::TYPE_COURSE_ACCESS,
        'status' => 'paid',
        'amount_centavos' => 49900,
        'currency' => 'PHP',
        'provider' => 'Stripe',
        'reference' => 'pi_trend_csv_001',
        'description' => 'LSI Pro · Lifetime Access',
        'paid_at' => now(),
    ]);

    $this->actingAs($superAdmin);

    $page = new PaymentsSales;
    $trend = $page->getDailyRevenueTrend(30);

    expect($trend['days'])->toHaveCount(30)
        ->and($trend['periodTotalPhp'])->toBe(499)
        ->and($trend['periodCount'])->toBe(1)
        ->and($trend['maxDailyPhp'])->toBe(499);

    Livewire::test(PaymentsSales::class)
        ->assertOk()
        ->assertSee('30-Day Revenue Trend')
        ->assertSee('Export CSV');

    $response = $page->exportCsv();
    expect($response->headers->get('content-type'))->toContain('text/csv');

    ob_start();
    $response->sendContent();
    $csv = (string) ob_get_clean();

    expect($csv)->toContain('Invoice,"Date (PHT)",Type')
        ->and($csv)->toContain('pi_trend_csv_001')
        ->and($csv)->toContain('Ana Santos')
        ->and($csv)->toContain('499.00');
});
