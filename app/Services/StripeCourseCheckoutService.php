<?php

namespace App\Services;

use App\Mail\PaymentInvoiceMail;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\PaymentTransaction;
use App\Models\StudyDeck;
use App\Models\User;
use App\Notifications\StudentActivityNotification;
use App\Support\PaymentPricing;
use App\Support\StudyPreferences;
use App\Support\WorkspaceContext;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Stripe\Event;
use Stripe\StripeClient;
use Stripe\Webhook;
use Throwable;

class StripeCourseCheckoutService
{
    /**
     * Determine whether Stripe secret credentials are configured.
     */
    public function isConfigured(): bool
    {
        return filled(config('services.stripe.secret'));
    }

    /**
     * Create a one-time Stripe Checkout session for full course access.
     *
     * @return array{id: string, url: string}
     */
    public function createCheckoutSession(
        User $user,
        string $successUrl,
        string $cancelUrl,
        ?string $courseUuid = null,
    ): array {
        $client = new StripeClient((string) config('services.stripe.secret'));
        $priceId = config('services.stripe.course_access_price_id');

        $lineItems = filled($priceId)
            ? [[
                'price' => (string) $priceId,
                'quantity' => 1,
            ]]
            : [[
                'price_data' => [
                    'currency' => strtolower((string) config('services.stripe.currency', 'php')),
                    'unit_amount' => PaymentPricing::courseAccessAmountCentavos(),
                    'product_data' => [
                        'name' => 'LSI Full Course Access',
                        'description' => 'One-time unlock for Modules 2+ across all LSI courses and verified certificates.',
                    ],
                ],
                'quantity' => 1,
            ]];

        $session = $client->checkout->sessions->create([
            'mode' => 'payment',
            'line_items' => $lineItems,
            'invoice_creation' => ['enabled' => true],
            'client_reference_id' => (string) $user->id,
            'customer_email' => $user->email,
            'metadata' => [
                'user_id' => (string) $user->id,
                'purpose' => 'course_access',
                'course_uuid' => (string) ($courseUuid ?? ''),
            ],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ]);

        return [
            'id' => (string) $session->id,
            'url' => (string) $session->url,
        ];
    }

    /**
     * Create a one-time Stripe Checkout session to release a section student's certificate.
     *
     * @return array{id: string, url: string}
     */
    public function createCertificateCheckoutSession(
        User $user,
        CourseCertificate $certificate,
        string $successUrl,
        string $cancelUrl,
    ): array {
        $client = new StripeClient((string) config('services.stripe.secret'));
        $courseName = (string) ($certificate->course?->name ?? ($certificate->meta['course_name'] ?? 'Course'));

        $session = $client->checkout->sessions->create([
            'mode' => 'payment',
            'line_items' => [[
                'price_data' => [
                    'currency' => strtolower((string) config('services.stripe.currency', 'php')),
                    'unit_amount' => PaymentPricing::certificateReleaseAmountCentavos($certificate->course),
                    'product_data' => [
                        'name' => 'Verified Certificate — '.$courseName,
                        'description' => 'One-time release for clean PNG download and public QR verification.',
                    ],
                ],
                'quantity' => 1,
            ]],
            'invoice_creation' => ['enabled' => true],
            'client_reference_id' => (string) $user->id,
            'customer_email' => $user->email,
            'metadata' => [
                'purpose' => 'certificate_release',
                'user_id' => (string) $user->id,
                'certificate_uuid' => (string) $certificate->uuid,
                'course_id' => (string) $certificate->course_id,
            ],
            'success_url' => $successUrl,
            'cancel_url' => $cancelUrl,
        ]);

        return [
            'id' => (string) $session->id,
            'url' => (string) $session->url,
        ];
    }

    /**
     * Retrieve a Stripe Checkout session by ID to verify payment status.
     */
    public function retrieveCheckoutSession(string $sessionId): object
    {
        $client = new StripeClient((string) config('services.stripe.secret'));

        return $client->checkout->sessions->retrieve($sessionId);
    }

    /**
     * Verify a Stripe webhook payload signature and construct the event.
     */
    public function constructWebhookEvent(string $payload, string $signatureHeader, string $webhookSecret): Event
    {
        return Webhook::constructEvent($payload, $signatureHeader, $webhookSecret);
    }

    /**
     * Idempotently unlock full course access for the given learner.
     */
    public function grantCourseAccess(
        User $user,
        string $reference,
        ?int $amountCentavos = null,
        ?string $provider = null,
    ): bool {
        if ($user->has_paid_course_access) {
            return false;
        }

        $savedReference = Str::limit($reference, 100, '');
        $paidAt = CarbonImmutable::now();
        $effectiveAmount = $amountCentavos ?? PaymentPricing::courseAccessAmountCentavos();
        $effectiveProvider = $provider ?? ((str_starts_with($savedReference, 'pi_') || str_starts_with($savedReference, 'cs_')) ? 'Stripe' : 'Demo Checkout');

        $user->forceFill([
            'has_paid_course_access' => true,
            'course_access_paid_at' => $paidAt,
            'course_access_payment_reference' => $savedReference,
        ])->save();

        $transaction = PaymentTransaction::query()->firstOrCreate(
            ['reference' => $savedReference],
            [
                'user_id' => $user->id,
                'workspace_id' => $user->current_workspace_id,
                'type' => PaymentTransaction::TYPE_COURSE_ACCESS,
                'status' => 'paid',
                'amount_centavos' => max(0, $effectiveAmount),
                'currency' => 'PHP',
                'provider' => $effectiveProvider,
                'description' => 'LSI Pro · Lifetime Access',
                'paid_at' => $paidAt,
            ],
        );

        $this->sendInvoiceEmail($transaction, $user->email);

        $this->attachOnboardingSubjectCourses($user);

        $user->notify(new StudentActivityNotification([
            'type' => 'course_access_unlocked',
            'icon' => 'award',
            'title' => 'Welcome to LSI Pro!',
            'message' => 'Your payment was confirmed. All modules across every course and verified certificates are now unlocked.',
            'meta' => 'PRO · Ref '.$savedReference,
            'href' => route('study.index'),
        ]));

        return true;
    }

    /**
     * Idempotently release a course certificate for clean download and verification.
     */
    public function grantCertificateRelease(
        CourseCertificate $certificate,
        string $reference,
        ?int $amountCentavos = null,
        ?string $provider = null,
    ): bool {
        if ($certificate->paid_at !== null) {
            return false;
        }

        $savedReference = Str::limit($reference, 100, '');
        $paidAt = CarbonImmutable::now();
        $effectiveAmount = $amountCentavos ?? PaymentPricing::certificateReleaseAmountCentavos($certificate->course);
        $effectiveProvider = $provider ?? ((str_starts_with($savedReference, 'pi_') || str_starts_with($savedReference, 'cs_')) ? 'Stripe' : 'Demo Checkout');

        $certificate->forceFill([
            'paid_at' => $paidAt,
            'payment_reference' => $savedReference,
            'payment_amount_centavos' => $effectiveAmount,
        ])->save();

        $certificate->loadMissing(['user', 'course']);
        $courseName = (string) ($certificate->course?->name ?? ($certificate->meta['course_name'] ?? 'your course'));

        $transaction = PaymentTransaction::query()->firstOrCreate(
            ['reference' => $savedReference],
            [
                'user_id' => $certificate->user_id,
                'workspace_id' => $certificate->workspace_id,
                'course_id' => $certificate->course_id,
                'course_certificate_id' => $certificate->id,
                'type' => PaymentTransaction::TYPE_CERTIFICATE_RELEASE,
                'status' => 'paid',
                'amount_centavos' => max(0, $effectiveAmount),
                'currency' => 'PHP',
                'provider' => $effectiveProvider,
                'description' => 'Verified Certificate — '.$courseName,
                'paid_at' => $paidAt,
            ],
        );

        $this->sendInvoiceEmail($transaction, $certificate->user?->email);

        $certificate->user?->notify(new StudentActivityNotification([
            'type' => 'certificate_released',
            'icon' => 'award',
            'title' => 'Certificate Released!',
            'message' => "Your verified certificate for {$courseName} is ready to download and share.",
            'meta' => 'Ref '.$savedReference,
            'href' => route('study.certificates', ['preview' => $certificate->id]),
        ]));

        return true;
    }

    /**
     * Ensure any published course matching the student's onboarding subject
     * picks is permanently attached to their enrollments after unlocking Pro.
     */
    private function attachOnboardingSubjectCourses(User $user): void
    {
        $subjects = StudyPreferences::for($user)->subjects();

        if ($subjects === []) {
            return;
        }

        $workspaceIds = $user->workspaces()
            ->pluck('workspaces.id')
            ->merge($user->sections()->pluck('sections.workspace_id'))
            ->when($user->current_workspace_id !== null, fn (Collection $ids) => $ids->push($user->current_workspace_id))
            ->filter()
            ->unique()
            ->values()
            ->all();

        if ($workspaceIds === []) {
            return;
        }

        $matchingCourseIds = Course::withoutGlobalScope('workspace')
            ->whereIn('workspace_id', $workspaceIds)
            ->where('is_published', true)
            ->whereHas('modules.lessons', function ($lessonQuery) use ($subjects, $workspaceIds): void {
                $lessonQuery->whereIn('id', StudyDeck::query()
                    ->whereIn('workspace_id', $workspaceIds)
                    ->published()
                    ->whereIn('subject', $subjects)
                    ->whereNotNull('source_lesson_id')
                    ->select('source_lesson_id'));
            })
            ->pluck('id')
            ->map(fn ($id): int => (int) $id)
            ->all();

        if ($matchingCourseIds !== []) {
            $user->courses()->syncWithoutDetaching($matchingCourseIds);
        }
    }

    /**
     * Queue the receipt email without ever letting mail transport errors break
     * checkout or sync-queue events clear the caller's WorkspaceContext.
     */
    private function sendInvoiceEmail(PaymentTransaction $transaction, ?string $email): void
    {
        if (! filled($email)) {
            return;
        }

        $context = app(WorkspaceContext::class);
        $previousWorkspaceId = $context->id();

        try {
            Mail::to($email)->queue(new PaymentInvoiceMail($transaction));
        } catch (Throwable) {
            // Never interrupt a confirmed payment flow if mail fails to queue.
        } finally {
            if ($previousWorkspaceId !== null && $context->id() !== $previousWorkspaceId) {
                $context->set($previousWorkspaceId);
            }
        }
    }
}
