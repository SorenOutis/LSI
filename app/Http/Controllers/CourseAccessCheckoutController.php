<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\PaymentTransaction;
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

class CourseAccessCheckoutController extends Controller
{
    /**
     * Unlock full course access (Modules 2+) via voucher, Polar Checkout when configured,
     * falling back to the built-in demo checkout otherwise.
     */
    public function __invoke(
        Request $request,
        PolarCheckoutService $polar,
        VoucherService $vouchers,
    ): JsonResponse|RedirectResponse|Response {
        $user = $request->user();
        $originalCentavos = PaymentPricing::courseAccessAmountCentavos();
        $rawVoucherCode = trim((string) $request->input('voucher_code', ''));
        $voucherResult = null;

        if ($rawVoucherCode !== '') {
            $voucherResult = $vouchers->validateForUser(
                $rawVoucherCode,
                $user,
                Voucher::APPLIES_COURSE_ACCESS,
                $originalCentavos,
            );

            if ($voucherResult['is_free']) {
                /** @var Voucher $voucher */
                $voucher = $voucherResult['voucher'];
                $now = CarbonImmutable::now();
                $reference = 'VCH-'.$now->format('Y').'-'.strtoupper(Str::random(8));
                $provider = 'Voucher · '.$voucher->code;

                $polar->grantCourseAccess(
                    $user,
                    $reference,
                    0,
                    $provider,
                    [
                        'voucher_id' => $voucher->id,
                        'voucher_code' => $voucher->code,
                        'original_amount_centavos' => $originalCentavos,
                    ],
                );
                $user->refresh();

                $savedReference = (string) ($user->course_access_payment_reference ?: $reference);
                $transaction = PaymentTransaction::query()->where('reference', $savedReference)->first();
                $vouchers->recordRedemption(
                    $voucher,
                    $user,
                    Voucher::APPLIES_COURSE_ACCESS,
                    $originalCentavos,
                    0,
                    $transaction,
                );

                $message = "Voucher {$voucher->code} applied! Full course access is now unlocked.";
                $confirmation = [
                    'status' => 'succeeded',
                    'invoiceNumber' => $transaction?->invoiceNumber(),
                    'reference' => $savedReference,
                    'amountLabel' => '₱0',
                    'paidAt' => $user->course_access_paid_at?->toIso8601String() ?? $now->toIso8601String(),
                    'provider' => $provider,
                    'receiptEmail' => $user->email,
                    'courseName' => null,
                    'message' => $message,
                ];

                if ($request->expectsJson()) {
                    return response()->json([
                        'unlocked' => true,
                        'payment_reference' => $savedReference,
                        'message' => $message,
                        'paymentConfirmation' => $confirmation,
                    ]);
                }

                return back()
                    ->with('success', $message)
                    ->with('paymentConfirmation', $confirmation);
            }
        }

        $effectiveCentavos = $voucherResult ? $voucherResult['final_amount_centavos'] : $originalCentavos;
        /** @var Voucher|null $appliedVoucher */
        $appliedVoucher = $voucherResult['voucher'] ?? null;

        if ($polar->isConfigured()) {
            $validated = $request->validate([
                'course_uuid' => ['nullable', 'string', 'max:64'],
                'return_to' => ['nullable', 'string', 'in:dashboard,study'],
            ]);

            $courseUuid = $validated['course_uuid'] ?? null;
            $returnTo = $validated['return_to'] ?? null;
            $routeParams = array_filter([
                'course' => $courseUuid,
                'return_to' => $courseUuid ? null : $returnTo,
            ], fn ($value): bool => filled($value));
            $successUrl = route('courses.access.checkout.success', $routeParams);
            $cancelUrl = route('courses.access.checkout.cancel', $routeParams);

            try {
                $session = $polar->createCheckoutSession(
                    $user,
                    $successUrl,
                    $cancelUrl,
                    $courseUuid,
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
                    ->with('error', $message)
                    ->with('paymentNotice', [
                        'tone' => 'warning',
                        'title' => 'Checkout unavailable',
                        'message' => $message,
                    ]);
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
                ->with('error', $message)
                ->with('paymentNotice', [
                    'tone' => 'warning',
                    'title' => 'Checkout unavailable',
                    'message' => $message,
                ]);
        }

        $request->validate([
            'payment_method' => ['required', 'string', 'in:gcash,maya,card'],
            'billing_name' => ['required', 'string', 'max:120'],
        ]);

        $now = CarbonImmutable::now();
        $reference = 'PAY-'.$now->format('Y').'-'.strtoupper(Str::random(8));
        $provider = $appliedVoucher ? 'Demo Checkout · '.$appliedVoucher->code : 'Demo Checkout';

        $polar->grantCourseAccess(
            $user,
            $reference,
            $effectiveCentavos,
            $provider,
            $appliedVoucher ? [
                'voucher_id' => $appliedVoucher->id,
                'voucher_code' => $appliedVoucher->code,
                'original_amount_centavos' => $originalCentavos,
            ] : [],
        );
        $user->refresh();

        $savedReference = (string) ($user->course_access_payment_reference ?: $reference);
        $transaction = $polar->matchingTransactions($savedReference, $reference)->first();

        if ($appliedVoucher !== null) {
            $vouchers->recordRedemption(
                $appliedVoucher,
                $user,
                Voucher::APPLIES_COURSE_ACCESS,
                $originalCentavos,
                $effectiveCentavos,
                $transaction,
            );
        }

        $message = 'Full course access unlocked! All modules and certificates are now available.';
        $confirmation = [
            'status' => 'succeeded',
            'invoiceNumber' => $transaction?->invoiceNumber(),
            'reference' => $savedReference,
            'amountLabel' => '₱'.number_format((int) round($effectiveCentavos / 100)),
            'paidAt' => $user->course_access_paid_at?->toIso8601String() ?? $now->toIso8601String(),
            'provider' => $provider,
            'receiptEmail' => $user->email,
            'courseName' => null,
            'message' => $message,
        ];

        if ($request->expectsJson()) {
            return response()->json([
                'unlocked' => true,
                'payment_reference' => $savedReference,
                'message' => $message,
                'paymentConfirmation' => $confirmation,
            ]);
        }

        return back()
            ->with('success', $message)
            ->with('paymentConfirmation', $confirmation);
    }

    /**
     * Handle return from a completed Polar Checkout session and verify payment server-side.
     */
    public function success(
        Request $request,
        PolarCheckoutService $polar,
        VoucherService $vouchers,
    ): RedirectResponse {
        $checkoutId = (string) ($request->query('checkout_id') ?: $request->query('session_id', ''));
        $course = $this->resolveCourse($request->query('course'));
        $target = match (true) {
            $course !== null => route('courses.show', $course),
            $request->query('return_to') === 'dashboard' => route('dashboard'),
            default => route('study.index'),
        };

        $unverifiedNotice = [
            'tone' => 'warning',
            'title' => 'Payment not verified yet',
            'message' => 'We could not confirm this payment yet. If you were charged, refresh in a moment or contact support.',
        ];

        if (! $polar->isConfigured() || $checkoutId === '') {
            return redirect($target)
                ->with('error', 'Could not verify Polar checkout session.')
                ->with('paymentNotice', $unverifiedNotice);
        }

        try {
            $session = $polar->retrieveCheckoutSession($checkoutId);
        } catch (Throwable) {
            return redirect($target)
                ->with('error', 'Could not verify Polar checkout session.')
                ->with('paymentNotice', $unverifiedNotice);
        }

        $metadata = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];
        $expectedUserId = (string) ($metadata['user_id'] ?? $session['external_customer_id'] ?? '');
        $isPaid = ($session['status'] ?? '') === 'succeeded';
        $matchesUser = $expectedUserId !== '' && $expectedUserId === (string) $request->user()->id;

        if (! $isPaid || ! $matchesUser) {
            return redirect($target)
                ->with('error', 'Payment has not been completed yet. Please try again.')
                ->with('paymentNotice', $unverifiedNotice);
        }

        $reference = (string) (($session['id'] ?? null) ?: $checkoutId);
        $amountCentavos = isset($metadata['expected_amount_centavos']) && is_numeric($metadata['expected_amount_centavos'])
            ? (int) $metadata['expected_amount_centavos']
            : PaymentPricing::courseAccessAmountCentavos();
        $voucherId = (int) ($metadata['voucher_id'] ?? 0);
        $voucherCode = (string) ($metadata['voucher_code'] ?? '');
        $originalCentavos = isset($metadata['original_amount_centavos']) && is_numeric($metadata['original_amount_centavos'])
            ? (int) $metadata['original_amount_centavos']
            : PaymentPricing::courseAccessAmountCentavos();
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

        $user = $request->user();
        $polar->grantCourseAccess(
            $user,
            $reference,
            $amountCentavos,
            $provider,
            $extraMeta,
        );
        $user->refresh();

        $savedReference = (string) ($user->course_access_payment_reference ?: $reference);
        $transaction = $polar->matchingTransactions($savedReference, $reference)->first();

        if ($voucherId > 0) {
            $voucher = Voucher::query()->find($voucherId);
            if ($voucher !== null) {
                $vouchers->recordRedemption(
                    $voucher,
                    $user,
                    Voucher::APPLIES_COURSE_ACCESS,
                    $originalCentavos,
                    $amountCentavos,
                    $transaction,
                );
            }
        }

        $message = 'Full course access unlocked! All modules and certificates are now available.';

        return redirect($target)
            ->with('success', $message)
            ->with('paymentConfirmation', [
                'status' => 'succeeded',
                'invoiceNumber' => $transaction?->invoiceNumber(),
                'reference' => $savedReference,
                'amountLabel' => '₱'.number_format((int) round($amountCentavos / 100)),
                'paidAt' => $user->course_access_paid_at?->toIso8601String() ?? CarbonImmutable::now()->toIso8601String(),
                'provider' => $provider,
                'receiptEmail' => $user->email,
                'courseName' => $course?->name,
                'message' => $message,
            ]);
    }

    /**
     * Handle a canceled Stripe Checkout redirect back to the course paywall.
     */
    public function cancel(Request $request): RedirectResponse
    {
        $course = $this->resolveCourse($request->query('course'));
        $notice = [
            'tone' => 'neutral',
            'title' => 'Checkout canceled',
            'message' => 'No payment was charged. You can unlock Modules 2+ anytime or join a class section for free.',
        ];

        if ($course !== null) {
            return redirect(route('courses.show', ['course' => $course, 'unlock' => 1]))
                ->with('status', 'Checkout was canceled. No payment was charged.')
                ->with('paymentNotice', $notice);
        }

        return redirect()->route('study.index')
            ->with('status', 'Checkout was canceled. No payment was charged.')
            ->with('paymentNotice', $notice);
    }

    /**
     * Resolve an optional course UUID query parameter into a Course model.
     */
    private function resolveCourse(mixed $courseUuid): ?Course
    {
        if (! is_string($courseUuid) || $courseUuid === '') {
            return null;
        }

        return Course::query()->where('uuid', $courseUuid)->first();
    }
}
