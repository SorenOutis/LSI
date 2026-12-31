<?php

namespace App\Http\Controllers;

use App\Models\CourseCertificate;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Voucher;
use App\Services\PolarCheckoutService;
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
        PolarCheckoutService $polar,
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

                $polar->grantCertificateRelease(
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

        if ($polar->isConfigured()) {
            $successUrl = route('study.certificates.checkout.success', ['certificate' => $record->uuid]);
            $cancelUrl = route('study.certificates.checkout.cancel', ['certificate' => $record->uuid]);

            try {
                $session = $polar->createCertificateCheckoutSession(
                    $user,
                    $record,
                    $successUrl,
                    $cancelUrl,
                    $appliedVoucher ? $effectiveCentavos : null,
                    $appliedVoucher,
                    $request->ip(),
                );
            } catch (Throwable $exception) {
                report($exception);
                $message = $polar->friendlyCheckoutErrorMessage($exception);

                if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                    return response()->json(['message' => $message], 422);
                }

                return back()
                    ->withErrors(['checkout' => $message])
                    ->with('error', $message);
            }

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

        if (! $polar->allowsDemoCheckout()) {
            $message = PolarCheckoutService::PRODUCTION_UNAVAILABLE_MESSAGE;

            if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                return response()->json(['message' => $message], 503);
            }

            return back()
                ->withErrors(['checkout' => $message])
                ->with('error', $message);
        }

        $now = CarbonImmutable::now();
        $reference = 'CERT-'.$now->format('Y').'-'.strtoupper(Str::random(8));
        $provider = $appliedVoucher ? 'Demo Checkout · '.$appliedVoucher->code : 'Demo Checkout';

        $polar->grantCertificateRelease(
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
     * Handle return from a completed Polar certificate release checkout session.
     */
    public function success(
        Request $request,
        string $certificate,
        PolarCheckoutService $polar,
        VoucherService $vouchers,
    ): RedirectResponse {
        $user = $request->user();
        $record = $this->resolveOwnedCertificate($user, $certificate);
        $checkoutId = (string) ($request->query('checkout_id') ?: $request->query('session_id', ''));
        $target = route('study.certificates', ['preview' => $record->id]);

        if (! $polar->isConfigured() || $checkoutId === '') {
            return redirect($target)->with('error', 'Could not verify certificate checkout session.');
        }

        try {
            $session = $polar->retrieveCheckoutSession($checkoutId);
        } catch (Throwable) {
            return redirect($target)->with('error', 'Could not verify certificate checkout session.');
        }

        $metadata = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];
        $expectedUserId = (string) ($metadata['user_id'] ?? $session['external_customer_id'] ?? '');
        $expectedCertUuid = (string) ($metadata['certificate_uuid'] ?? '');
        $isPaid = ($session['status'] ?? '') === 'succeeded';
        $matchesUser = $expectedUserId !== '' && $expectedUserId === (string) $user->id;
        $matchesCert = $expectedCertUuid === '' || $expectedCertUuid === (string) $record->uuid;

        if (! $isPaid || ! $matchesUser || ! $matchesCert) {
            return redirect($target)->with('error', 'Payment has not been completed yet. Please try again.');
        }

        $reference = (string) (($session['id'] ?? null) ?: $checkoutId);
        $amountCentavos = isset($metadata['expected_amount_centavos']) && is_numeric($metadata['expected_amount_centavos'])
            ? (int) $metadata['expected_amount_centavos']
            : PaymentPricing::certificateReleaseAmountCentavos($record->course);
        $voucherId = (int) ($metadata['voucher_id'] ?? 0);
        $voucherCode = (string) ($metadata['voucher_code'] ?? '');
        $originalCentavos = isset($metadata['original_amount_centavos']) && is_numeric($metadata['original_amount_centavos'])
            ? (int) $metadata['original_amount_centavos']
            : PaymentPricing::certificateReleaseAmountCentavos($record->course);
        $provider = $voucherCode !== '' ? 'Polar · '.$voucherCode : 'Polar';

        $extraMeta = array_filter([
            'polar_checkout_id' => $reference,
            'polar_amount' => isset($session['total_amount']) ? (int) $session['total_amount'] : null,
            'polar_currency' => $session['currency'] ?? $polar->currency(),
            'voucher_id' => $voucherId > 0 ? $voucherId : null,
            'voucher_code' => $voucherCode !== '' ? $voucherCode : null,
            'original_amount_centavos' => $voucherId > 0 ? $originalCentavos : null,
        ], fn (mixed $v): bool => $v !== null);

        if ($polar->matchingTransactions($reference)->contains('status', 'refunded')) {
            return redirect($target)->with('error', 'This payment was refunded, so it cannot be used again.');
        }

        $polar->grantCertificateRelease(
            $record,
            $reference,
            $amountCentavos,
            $provider,
            $extraMeta,
        );
        $record->refresh();

        $savedReference = (string) ($record->payment_reference ?: $reference);
        $transaction = $polar->matchingTransactions($savedReference, $reference)->first();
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

        $confirmation = $this->confirmationPayload($record, $provider, $savedReference, $amountCentavos, $transaction);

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
        ?PaymentTransaction $transaction = null,
    ): array {
        $courseName = (string) ($record->course?->name ?? ($record->meta['course_name'] ?? 'Course'));
        $savedReference = (string) ($record->payment_reference ?: $fallbackReference);
        $invoiceNumber = ($transaction ?? PaymentTransaction::query()->where('reference', $savedReference)->first())?->invoiceNumber();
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
            'certificateRenderUrl' => route('study.certificates.render', ['certificate' => $record->uuid]).'?v=released',
            'certificateDownloadUrl' => route('study.certificates.download', ['certificate' => $record->uuid]),
            'certificateCode' => (string) $record->certificate_code,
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
