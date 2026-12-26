<?php

namespace App\Http\Controllers;

use App\Models\CourseCertificate;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Services\StripeCourseCheckoutService;
use App\Support\PaymentPricing;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class CertificateReleaseCheckoutController extends Controller
{
    /**
     * Start checkout to release a section student's earned certificate for clean download.
     */
    public function __invoke(
        Request $request,
        string $certificate,
        StripeCourseCheckoutService $stripe,
    ): JsonResponse|RedirectResponse|Response {
        $user = $request->user();
        $record = $this->resolveOwnedCertificate($user, $certificate);

        if ($record->isReleasedFor($user)) {
            $message = 'This certificate is already released and ready to download.';

            if ($request->expectsJson()) {
                return response()->json([
                    'released' => true,
                    'message' => $message,
                ]);
            }

            return redirect()->route('study.certificates', ['preview' => $record->id])
                ->with('success', $message);
        }

        if ($stripe->isConfigured()) {
            $baseSuccessUrl = route('study.certificates.checkout.success', ['certificate' => $record->uuid]);
            $successUrl = $baseSuccessUrl.(str_contains($baseSuccessUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}';
            $cancelUrl = route('study.certificates.checkout.cancel', ['certificate' => $record->uuid]);

            $session = $stripe->createCertificateCheckoutSession($user, $record, $successUrl, $cancelUrl);

            if ($request->header('X-Inertia')) {
                return Inertia::location($session['url']);
            }

            if ($request->expectsJson()) {
                return response()->json([
                    'checkout_url' => $session['url'],
                    'session_id' => $session['id'],
                ]);
            }

            return redirect()->away($session['url']);
        }

        $now = CarbonImmutable::now();
        $reference = 'CERT-'.$now->format('Y').'-'.strtoupper(Str::random(8));
        $amountCentavos = PaymentPricing::certificateReleaseAmountCentavos($record->course);

        $stripe->grantCertificateRelease($record, $reference, $amountCentavos);
        $record->refresh();

        $confirmation = $this->confirmationPayload($record, 'Demo Checkout', $reference);
        $message = $confirmation['message'];

        if ($request->expectsJson()) {
            return response()->json([
                'released' => true,
                'payment_reference' => $reference,
                'message' => $message,
                'paymentConfirmation' => $confirmation,
            ]);
        }

        return redirect()->route('study.certificates', ['preview' => $record->id])
            ->with('success', $message)
            ->with('paymentConfirmation', $confirmation);
    }

    /**
     * Handle return from a completed Stripe certificate release checkout session.
     */
    public function success(
        Request $request,
        string $certificate,
        StripeCourseCheckoutService $stripe,
    ): RedirectResponse {
        $user = $request->user();
        $record = $this->resolveOwnedCertificate($user, $certificate);
        $sessionId = (string) $request->query('session_id', '');
        $target = route('study.certificates', ['preview' => $record->id]);

        if (! $stripe->isConfigured() || $sessionId === '') {
            return redirect($target)->with('error', 'Could not verify certificate checkout session.');
        }

        try {
            $session = $stripe->retrieveCheckoutSession($sessionId);
        } catch (Throwable) {
            return redirect($target)->with('error', 'Could not verify certificate checkout session.');
        }

        $expectedUserId = (string) ($session->client_reference_id ?? $session->metadata->user_id ?? '');
        $expectedCertUuid = (string) ($session->metadata->certificate_uuid ?? '');
        $isPaid = ($session->payment_status ?? null) === 'paid';
        $matchesUser = $expectedUserId !== '' && $expectedUserId === (string) $user->id;
        $matchesCert = $expectedCertUuid === '' || $expectedCertUuid === (string) $record->uuid;

        if (! $isPaid || ! $matchesUser || ! $matchesCert) {
            return redirect($target)->with('error', 'Payment has not been completed yet. Please try again.');
        }

        $reference = (string) (($session->payment_intent ?? null) ?: ($session->id ?? $sessionId));
        $amountCentavos = isset($session->amount_total) && is_numeric($session->amount_total)
            ? (int) $session->amount_total
            : PaymentPricing::certificateReleaseAmountCentavos($record->course);

        $stripe->grantCertificateRelease($record, $reference, $amountCentavos);
        $record->refresh();

        $confirmation = $this->confirmationPayload($record, 'Stripe', $reference);

        return redirect($target)
            ->with('success', $confirmation['message'])
            ->with('paymentConfirmation', $confirmation);
    }

    /**
     * Handle a canceled Stripe certificate release checkout redirect.
     */
    public function cancel(Request $request, string $certificate): RedirectResponse
    {
        $record = $this->resolveOwnedCertificate($request->user(), $certificate);

        return redirect()->route('study.certificates', ['preview' => $record->id])
            ->with('status', 'Certificate checkout was canceled. No payment was charged.');
    }

    /**
     * @return array<string, mixed>
     */
    private function confirmationPayload(CourseCertificate $record, string $provider, string $fallbackReference): array
    {
        $courseName = (string) ($record->course?->name ?? ($record->meta['course_name'] ?? 'Course'));
        $savedReference = (string) ($record->payment_reference ?: $fallbackReference);
        $invoiceNumber = PaymentTransaction::query()->where('reference', $savedReference)->first()?->invoiceNumber();

        return [
            'status' => 'succeeded',
            'badgeLabel' => 'CERTIFICATE RELEASED',
            'title' => 'Congratulations! Certificate Released',
            'planLabel' => 'Verified Certificate · One-time',
            'accessLabel' => 'Clean PNG Download & QR Verification',
            'invoiceNumber' => $invoiceNumber,
            'reference' => $savedReference,
            'amountLabel' => PaymentPricing::certificateReleasePriceLabel($record->course),
            'paidAt' => $record->paid_at?->toIso8601String() ?? CarbonImmutable::now()->toIso8601String(),
            'provider' => $provider,
            'receiptEmail' => $record->user?->email,
            'courseName' => $courseName,
            'message' => "Your verified certificate for {$courseName} is now released and ready to download.",
        ];
    }

    private function resolveOwnedCertificate(User $user, string $certificateUuid): CourseCertificate
    {
        if (! Str::isUuid($certificateUuid)) {
            abort(404);
        }

        $record = CourseCertificate::withoutGlobalScope('workspace')
            ->with(['course', 'user'])
            ->where('uuid', $certificateUuid)
            ->firstOrFail();

        if ((int) $record->user_id !== (int) $user->id) {
            abort(403);
        }

        return $record;
    }
}
