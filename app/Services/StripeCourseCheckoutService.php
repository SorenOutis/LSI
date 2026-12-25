<?php

namespace App\Services;

use App\Models\CourseCertificate;
use App\Models\User;
use App\Notifications\StudentActivityNotification;
use App\Support\PaymentPricing;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Stripe\Event;
use Stripe\StripeClient;
use Stripe\Webhook;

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
    public function grantCourseAccess(User $user, string $reference): bool
    {
        if ($user->has_paid_course_access) {
            return false;
        }

        $savedReference = Str::limit($reference, 100, '');

        $user->forceFill([
            'has_paid_course_access' => true,
            'course_access_paid_at' => CarbonImmutable::now(),
            'course_access_payment_reference' => $savedReference,
        ])->save();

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
    ): bool {
        if ($certificate->paid_at !== null) {
            return false;
        }

        $savedReference = Str::limit($reference, 100, '');
        $effectiveAmount = $amountCentavos ?? PaymentPricing::certificateReleaseAmountCentavos($certificate->course);

        $certificate->forceFill([
            'paid_at' => CarbonImmutable::now(),
            'payment_reference' => $savedReference,
            'payment_amount_centavos' => $effectiveAmount,
        ])->save();

        $certificate->loadMissing(['user', 'course']);
        $courseName = (string) ($certificate->course?->name ?? ($certificate->meta['course_name'] ?? 'your course'));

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
}
