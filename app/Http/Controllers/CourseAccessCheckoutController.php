<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\PaymentTransaction;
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

class CourseAccessCheckoutController extends Controller
{
    /**
     * Unlock full course access (Modules 2+) via voucher, Stripe Checkout when configured,
     * falling back to the built-in demo checkout otherwise.
     */
    public function __invoke(
        Request $request,
        StripeCourseCheckoutService $stripe,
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

                $stripe->grantCourseAccess(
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

        if ($stripe->isConfigured()) {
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
            $baseSuccessUrl = route('courses.access.checkout.success', $routeParams);
            $successUrl = $baseSuccessUrl.(str_contains($baseSuccessUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}';
            $cancelUrl = route('courses.access.checkout.cancel', $routeParams);

            $session = $stripe->createCheckoutSession(
                $user,
                $successUrl,
                $cancelUrl,
                $courseUuid,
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

        $request->validate([
            'payment_method' => ['required', 'string', 'in:gcash,maya,card'],
            'billing_name' => ['required', 'string', 'max:120'],
        ]);

        $now = CarbonImmutable::now();
        $reference = 'PAY-'.$now->format('Y').'-'.strtoupper(Str::random(8));
        $provider = $appliedVoucher ? 'Demo Checkout · '.$appliedVoucher->code : 'Demo Checkout';

        $stripe->grantCourseAccess(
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
        $transaction = PaymentTransaction::query()->where('reference', $savedReference)->first();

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
     * Handle return from a completed Stripe Checkout session and verify payment server-side.
     */
    public function success(
        Request $request,
        StripeCourseCheckoutService $stripe,
        VoucherService $vouchers,
    ): RedirectResponse {
        $sessionId = (string) $request->query('session_id', '');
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

        if (! $stripe->isConfigured() || $sessionId === '') {
            return redirect($target)
                ->with('error', 'Could not verify Stripe checkout session.')
                ->with('paymentNotice', $unverifiedNotice);
        }

        try {
            $session = $stripe->retrieveCheckoutSession($sessionId);
        } catch (Throwable) {
            return redirect($target)
                ->with('error', 'Could not verify Stripe checkout session.')
                ->with('paymentNotice', $unverifiedNotice);
        }

        $expectedUserId = (string) ($session->client_reference_id ?? $session->metadata->user_id ?? '');
        $isPaid = ($session->payment_status ?? null) === 'paid';
        $matchesUser = $expectedUserId !== '' && $expectedUserId === (string) $request->user()->id;

        if (! $isPaid || ! $matchesUser) {
            return redirect($target)
                ->with('error', 'Payment has not been completed yet. Please try again.')
                ->with('paymentNotice', $unverifiedNotice);
        }

        $reference = (string) (($session->payment_intent ?? null) ?: ($session->id ?? $sessionId));
        $amountCentavos = isset($session->amount_total) && is_numeric($session->amount_total)
            ? (int) $session->amount_total
            : PaymentPricing::courseAccessAmountCentavos();
        $voucherId = (int) ($session->metadata->voucher_id ?? 0);
        $voucherCode = (string) ($session->metadata->voucher_code ?? '');
        $originalCentavos = isset($session->metadata->original_amount_centavos) && is_numeric($session->metadata->original_amount_centavos)
            ? (int) $session->metadata->original_amount_centavos
            : PaymentPricing::courseAccessAmountCentavos();
        $provider = $voucherCode !== '' ? 'Stripe · '.$voucherCode : 'Stripe';

        $user = $request->user();
        $stripe->grantCourseAccess(
            $user,
            $reference,
            $amountCentavos,
            $provider,
            $voucherId > 0 ? [
                'voucher_id' => $voucherId,
                'voucher_code' => $voucherCode,
                'original_amount_centavos' => $originalCentavos,
            ] : [],
        );
        $user->refresh();

        $savedReference = (string) ($user->course_access_payment_reference ?: $reference);
        $transaction = PaymentTransaction::query()->where('reference', $savedReference)->first();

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
