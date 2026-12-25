<?php

namespace App\Http\Controllers;

use App\Models\CourseCertificate;
use App\Models\User;
use App\Services\StripeCourseCheckoutService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Stripe\Exception\SignatureVerificationException;
use UnexpectedValueException;

class StripeWebhookController extends Controller
{
    /**
     * Handle incoming Stripe webhook events and unlock course access idempotently.
     */
    public function __invoke(Request $request, StripeCourseCheckoutService $stripe): JsonResponse
    {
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

                if ($purpose === 'certificate_release') {
                    $certificateUuid = (string) ($session->metadata->certificate_uuid ?? '');
                    $certificate = $certificateUuid !== ''
                        ? CourseCertificate::withoutGlobalScope('workspace')
                            ->with(['course', 'user'])
                            ->where('uuid', $certificateUuid)
                            ->first()
                        : null;

                    if ($certificate !== null) {
                        $amountCentavos = isset($session->amount_total) && is_numeric($session->amount_total)
                            ? (int) $session->amount_total
                            : null;
                        $stripe->grantCertificateRelease($certificate, $reference, $amountCentavos);
                    }
                } else {
                    $userId = (int) ($session->metadata->user_id ?? $session->client_reference_id ?? 0);
                    $user = $userId > 0 ? User::query()->find($userId) : null;

                    if ($user !== null) {
                        $stripe->grantCourseAccess($user, $reference);
                    }
                }
            }
        }

        return response()->json(['received' => true]);
    }
}
