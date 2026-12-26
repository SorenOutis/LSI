<?php

namespace App\Http\Controllers;

use App\Models\CourseCertificate;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\Voucher;
use App\Models\Workspace;
use App\Services\StripeCourseCheckoutService;
use App\Services\VoucherService;
use App\Support\PaymentPricing;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Stripe\Exception\SignatureVerificationException;
use UnexpectedValueException;

class StripeWebhookController extends Controller
{
    /**
     * Handle incoming Stripe webhook events and unlock access idempotently.
     */
    public function __invoke(
        Request $request,
        StripeCourseCheckoutService $stripe,
        VoucherService $vouchers,
    ): JsonResponse {
        $webhookSecret = (string) config('services.stripe.webhook_secret', '');
        $signature = (string) $request->header('Stripe-Signature', '');

        if ($webhookSecret === '' || $signature === '') {
            return response()->json([
                'error' => 'Webhook not configured or missing signature.',
            ], 400);
        }

        try {
            $event = $stripe->constructWebhookEvent($request->getContent(), $signature, $webhookSecret);
        } catch (UnexpectedValueException|SignatureVerificationException) {
            return response()->json([
                'error' => 'Invalid signature.',
            ], 400);
        }

        if (in_array($event->type, ['checkout.session.completed', 'checkout.session.async_payment_succeeded'], true)) {
            $session = $event->data->object;

            if (($session->payment_status ?? null) === 'paid') {
                $purpose = (string) ($session->metadata->purpose ?? 'course_access');
                $reference = (string) (($session->payment_intent ?? null) ?: ($session->id ?? ''));
                $amountCentavos = isset($session->amount_total) && is_numeric($session->amount_total)
                    ? (int) $session->amount_total
                    : null;
                $voucherId = (int) ($session->metadata->voucher_id ?? 0);
                $voucherCode = (string) ($session->metadata->voucher_code ?? '');
                $provider = $voucherCode !== '' ? 'Stripe · '.$voucherCode : 'Stripe';

                if ($purpose === 'workspace_seats') {
                    $workspaceId = (int) ($session->metadata->workspace_id ?? 0);
                    $userId = (int) ($session->metadata->user_id ?? $session->client_reference_id ?? 0);
                    $workspace = $workspaceId > 0 ? Workspace::query()->find($workspaceId) : null;
                    $payer = $userId > 0 ? User::query()->find($userId) : null;

                    if ($workspace !== null) {
                        $seatCount = max(1, (int) ($session->metadata->seats ?? $workspace->users()->count()));
                        $billingCycle = in_array((string) ($session->metadata->cycle ?? 'semester'), ['monthly', 'semester'], true)
                            ? (string) $session->metadata->cycle
                            : 'semester';
                        $months = isset($session->metadata->months) && is_numeric($session->metadata->months)
                            ? PaymentPricing::normalizeWorkspaceMonths((int) $session->metadata->months)
                            : null;
                        $effectiveAmount = $amountCentavos ?? (($months !== null
                            ? PaymentPricing::workspaceDurationSummary($seatCount, $months)['totalPhp']
                            : PaymentPricing::workspaceSeatTotalPhp($seatCount, $billingCycle)) * 100);

                        $stripe->grantWorkspaceSeatPlan(
                            $workspace,
                            $payer,
                            $reference,
                            $seatCount,
                            $billingCycle,
                            $effectiveAmount,
                            'Stripe',
                            $months,
                        );
                    }
                } elseif ($purpose === 'certificate_release') {
                    $certificateUuid = (string) ($session->metadata->certificate_uuid ?? '');
                    $certificate = $certificateUuid !== ''
                        ? CourseCertificate::withoutGlobalScope('workspace')
                            ->with(['course', 'user'])
                            ->where('uuid', $certificateUuid)
                            ->first()
                        : null;

                    if ($certificate !== null) {
                        $originalCentavos = isset($session->metadata->original_amount_centavos) && is_numeric($session->metadata->original_amount_centavos)
                            ? (int) $session->metadata->original_amount_centavos
                            : PaymentPricing::certificateReleaseAmountCentavos($certificate->course);
                        $effectiveAmount = $amountCentavos ?? $originalCentavos;

                        $stripe->grantCertificateRelease(
                            $certificate,
                            $reference,
                            $effectiveAmount,
                            $provider,
                            $voucherId > 0 ? [
                                'voucher_id' => $voucherId,
                                'voucher_code' => $voucherCode,
                                'original_amount_centavos' => $originalCentavos,
                            ] : [],
                        );

                        if ($voucherId > 0 && $certificate->user !== null) {
                            $voucher = Voucher::query()->find($voucherId);
                            $transaction = PaymentTransaction::query()->where('reference', $reference)->first();
                            if ($voucher !== null) {
                                $vouchers->recordRedemption(
                                    $voucher,
                                    $certificate->user,
                                    Voucher::APPLIES_CERTIFICATE_RELEASE,
                                    $originalCentavos,
                                    $effectiveAmount,
                                    $transaction,
                                );
                            }
                        }
                    }
                } else {
                    $userId = (int) ($session->metadata->user_id ?? $session->client_reference_id ?? 0);
                    $user = $userId > 0 ? User::query()->find($userId) : null;

                    if ($user !== null) {
                        $originalCentavos = isset($session->metadata->original_amount_centavos) && is_numeric($session->metadata->original_amount_centavos)
                            ? (int) $session->metadata->original_amount_centavos
                            : PaymentPricing::courseAccessAmountCentavos();
                        $effectiveAmount = $amountCentavos ?? $originalCentavos;

                        $stripe->grantCourseAccess(
                            $user,
                            $reference,
                            $effectiveAmount,
                            $provider,
                            $voucherId > 0 ? [
                                'voucher_id' => $voucherId,
                                'voucher_code' => $voucherCode,
                                'original_amount_centavos' => $originalCentavos,
                            ] : [],
                        );

                        if ($voucherId > 0) {
                            $voucher = Voucher::query()->find($voucherId);
                            $transaction = PaymentTransaction::query()->where('reference', $reference)->first();
                            if ($voucher !== null) {
                                $vouchers->recordRedemption(
                                    $voucher,
                                    $user,
                                    Voucher::APPLIES_COURSE_ACCESS,
                                    $originalCentavos,
                                    $effectiveAmount,
                                    $transaction,
                                );
                            }
                        }
                    }
                }
            }
        }

        return response()->json(['received' => true]);
    }
}
