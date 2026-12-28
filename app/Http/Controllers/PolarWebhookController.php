<?php

namespace App\Http\Controllers;

use App\Services\PolarCheckoutService;
use App\Services\VoucherService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use UnexpectedValueException;

class PolarWebhookController extends Controller
{
    /**
     * Handle incoming Polar webhook events and keep access in sync idempotently.
     */
    public function __invoke(
        Request $request,
        PolarCheckoutService $polar,
        VoucherService $vouchers,
    ): JsonResponse {
        $webhookSecret = (string) config('services.polar.webhook_secret', '');

        if ($webhookSecret === '') {
            return response()->json([
                'error' => 'Webhook not configured.',
            ], 400);
        }

        try {
            $event = $polar->verifyWebhook(
                $request->getContent(),
                (string) $request->header('webhook-id', ''),
                (string) $request->header('webhook-timestamp', ''),
                (string) $request->header('webhook-signature', ''),
                $webhookSecret,
            );
        } catch (UnexpectedValueException) {
            return response()->json([
                'error' => 'Invalid signature.',
            ], 403);
        }

        $polar->handleEvent($event, $vouchers);

        return response()->json(['received' => true], 202);
    }
}
