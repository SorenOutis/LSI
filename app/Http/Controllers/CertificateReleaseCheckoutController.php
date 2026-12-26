<?php

namespace App\Http\Controllers;

use App\Models\CourseCertificate;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Voucher;
use App\Services\StripeCourseCheckoutService;
use App\Services\VoucherService;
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
        VoucherService $vouchers,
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

        $originalCentavos = PaymentPricing::certificateReleaseAmountCentavos($record->course);
        $rawVoucherCode = trim((string) $request->input('voucher_code', ''));
        $voucherResult = null;

        if ($rawVoucherCode !== '') {
            $voucherResult = $vouchers->validateForUser(
                $rawVoucherCode,
                $user,
                Voucher::APPLIES_CERTIFICATE_RELEASE,
                $originalCentavos,
            );

            if ($voucherResult['is_free']) {
                /** @var Voucher $voucher */
                $voucher = $voucherResult['voucher'];
                $now = CarbonImmutable::now();
                $reference = 'VCH-CERT-'.$now->format('Y').'-'.strtoupper(Str::random(6));
                $provider = 'Voucher · '.$voucher->code;

                $stripe->grantCertificateRelease(
                    $record,
                    $reference,
                    0,
                    $provider,
                    [
                        'voucher_id' => $voucher->id,
                        'voucher_code' => $voucher->code,
                        'original_amount_centavos' => $originalCentavos,
                    ],
                );
                $record->refresh();

                $savedReference = (string) ($record->payment_reference ?: $reference);
                $transaction = PaymentTransaction::query()->where('reference', $savedReference)->first();
                $vouchers->recordRedemption(
                    $voucher,
                    $user,
                    Voucher::APPLIES_CERTIFICATE_RELEASE,
                    $originalCentavos,
                    0,
                    $transaction,
                );

                $confirmation = $this->confirmationPayload($record, $provider, $savedReference, 0);

                if ($request->expectsJson()) {
                    return response()->json([
                        'released' => true,
                        'payment_reference' => $savedReference,
                        'message' => $confirmation['message'],
                        'paymentConfirmation' => $confirmation,
                    ]);
                }

                return redirect()->route('study.certificates', ['preview' => $record->id])
                    ->with('success', $confirmation['message'])
                    ->with('paymentConfirmation', $confirmation);
            }
        }

        $effectiveCentavos = $voucherResult ? $voucherResult['final_amount_centavos'] : $originalCentavos;
        /** @var Voucher|null $appliedVoucher */
        $appliedVoucher = $voucherResult['voucher'] ?? null;

        if ($stripe->isConfigured()) {
            $baseSuccessUrl = route('study.certificates.checkout.success', ['certificate' => $record->uuid]);
            $successUrl = $baseSuccessUrl.(str_contains($baseSuccessUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}';
            $cancelUrl = route('study.certificates.checkout.cancel', ['certificate' => $record->uuid]);

            $session = $stripe->createCertificateCheckoutSession(
                $user,
                $record,
                $successUrl,
                $cancelUrl,
                $appliedVoucher ? $effectiveCentavos : null,
                $appliedVoucher,
            );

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
        $provider = $appliedVoucher ? 'Demo Checkout · '.$appliedVoucher->code : 'Demo Checkout';

        $stripe->grantCertificateRelease(
            $record,
            $reference,
            $effectiveCentavos,
            $provider,
            $appliedVoucher ? [
                'voucher_id' => $appliedVoucher->id,
                'voucher_code' => $appliedVoucher->code,
                'original_amount_centavos' => $originalCentavos,
            ] : [],
        );
        $record->refresh();

        $savedReference = (string) ($record->payment_reference ?: $reference);
        $transaction = PaymentTransaction::query()->where('reference', $savedReference)->first();
        if ($appliedVoucher !== null) {
            $vouchers->recordRedemption(
                $appliedVoucher,
                $user,
                Voucher::APPLIES_CERTIFICATE_RELEASE,
                $originalCentavos,
                $effectiveCentavos,
                $transaction,
            );
        }

        $confirmation = $this->confirmationPayload($record, $provider, $savedReference, $effectiveCentavos);
        $message = $confirmation['message'];

        if ($request->expectsJson()) {
            return response()->json([
                'released' => true,
                'payment_reference' => $savedReference,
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
        VoucherService $vouchers,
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
        $voucherId = (int) ($session->metadata->voucher_id ?? 0);
        $voucherCode = (string) ($session->metadata->voucher_code ?? '');
        $originalCentavos = isset($session->metadata->original_amount_centavos) && is_numeric($session->metadata->original_amount_centavos)
            ? (int) $session->metadata->original_amount_centavos
            : PaymentPricing::certificateReleaseAmountCentavos($record->course);
        $provider = $voucherCode !== '' ? 'Stripe · '.$voucherCode : 'Stripe';

        $stripe->grantCertificateRelease(
            $record,
            $reference,
            $amountCentavos,
            $provider,
            $voucherId > 0 ? [
                'voucher_id' => $voucherId,
                'voucher_code' => $voucherCode,
                'original_amount_centavos' => $originalCentavos,
            ] : [],
        );
        $record->refresh();

        $savedReference = (string) ($record->payment_reference ?: $reference);
        $transaction = PaymentTransaction::query()->where('reference', $savedReference)->first();
        if ($voucherId > 0) {
            $voucher = Voucher::query()->find($voucherId);
            if ($voucher !== null) {
                $vouchers->recordRedemption(
                    $voucher,
                    $user,
                    Voucher::APPLIES_CERTIFICATE_RELEASE,
                    $originalCentavos,
                    $amountCentavos,
                    $transaction,
                );
            }
        }

        $confirmation = $this->confirmationPayload($record, $provider, $savedReference, $amountCentavos);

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
    private function confirmationPayload(
        CourseCertificate $record,
        string $provider,
        string $fallbackReference,
        ?int $amountCentavos = null,
    ): array {
        $courseName = (string) ($record->course?->name ?? ($record->meta['course_name'] ?? 'Course'));
        $savedReference = (string) ($record->payment_reference ?: $fallbackReference);
        $invoiceNumber = PaymentTransaction::query()->where('reference', $savedReference)->first()?->invoiceNumber();
        $effectiveAmount = $amountCentavos ?? $record->payment_amount_centavos ?? PaymentPricing::certificateReleaseAmountCentavos($record->course);

        return [
            'status' => 'succeeded',
            'badgeLabel' => 'CERTIFICATE RELEASED',
            'title' => 'Congratulations! Certificate Released',
            'planLabel' => 'Verified Certificate · One-time',
            'accessLabel' => 'Clean PNG Download & QR Verification',
            'invoiceNumber' => $invoiceNumber,
            'reference' => $savedReference,
            'amountLabel' => '₱'.number_format((int) round(((int) $effectiveAmount) / 100)),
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
