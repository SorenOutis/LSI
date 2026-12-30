<?php

namespace App\Services;

use App\Mail\PaymentInvoiceMail;
use App\Models\Course;
use App\Models\CourseCertificate;
use App\Models\PaymentTransaction;
use App\Models\StudyDeck;
use App\Models\User;
use App\Models\Voucher;
use App\Models\Workspace;
use App\Notifications\StudentActivityNotification;
use App\Support\PaymentPricing;
use App\Support\StudyPreferences;
use App\Support\WorkspaceContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use JsonException;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Polar billing integration using the Polar HTTP API (checkout sessions,
 * refunds, customer portal) plus Standard Webhooks, with zero SDK dependency.
 */
class PolarCheckoutService
{
    public const PROVIDER = 'Polar';

    public const API_VERSION = '2026-10';

    public const PRODUCTION_UNAVAILABLE_MESSAGE = 'Payments are temporarily unavailable. Please try again shortly or contact support.';

    public function isConfigured(): bool
    {
        return filled(config('services.polar.access_token'));
    }

    public function allowsDemoCheckout(): bool
    {
        return ! app()->isProduction();
    }

    public function currency(): string
    {
        return strtolower((string) config('services.polar.currency', 'usd'));
    }

    public function phpPerUsd(): float
    {
        $rate = (float) config('services.polar.php_per_usd', 56.0);

        return $rate > 0 ? $rate : 56.0;
    }

    /**
     * Convert a PHP centavo amount into the smallest unit of the configured Polar currency.
     */
    public function convertPhpCentavosToPolarAmount(int $phpCentavos): int
    {
        $safeCentavos = max(0, $phpCentavos);

        if ($safeCentavos === 0) {
            return 0;
        }

        if ($this->currency() === 'php') {
            return max(100, $safeCentavos);
        }

        $phpAmount = $safeCentavos / 100;
        $usdAmount = $phpAmount / $this->phpPerUsd();

        return max(50, (int) round($usdAmount * 100));
    }

    /**
     * Create a one-time Polar Checkout session for full course access (LSI Pro).
     *
     * @return array{id: string, url: string}
     */
    public function createCheckoutSession(
        User $user,
        string $successUrl,
        string $cancelUrl,
        ?string $courseUuid = null,
        ?int $overrideAmountCentavos = null,
        ?Voucher $voucher = null,
        ?string $customerIp = null,
    ): array {
        $productId = (string) config('services.polar.course_access_product_id', '');

        if ($productId === '') {
            throw new RuntimeException('LSI Pro is not linked to a Polar product yet (POLAR_COURSE_ACCESS_PRODUCT_ID).');
        }

        $originalCentavos = PaymentPricing::courseAccessAmountCentavos();
        $effectiveCentavos = $overrideAmountCentavos ?? $originalCentavos;
        $polarAmount = $this->convertPhpCentavosToPolarAmount($effectiveCentavos);

        $metadata = [
            'purpose' => PaymentTransaction::TYPE_COURSE_ACCESS,
            'user_id' => (string) $user->id,
            'original_amount_centavos' => (string) $originalCentavos,
            'expected_amount_centavos' => (string) $effectiveCentavos,
        ];

        if (filled($courseUuid)) {
            $metadata['course_uuid'] = (string) $courseUuid;
        }

        if ($voucher !== null) {
            $metadata['voucher_id'] = (string) $voucher->id;
            $metadata['voucher_code'] = $voucher->code;
        }

        return $this->createPolarCheckout(
            $user,
            $productId,
            $polarAmount,
            $successUrl,
            $cancelUrl,
            $metadata,
            $customerIp,
        );
    }

    /**
     * Create a one-time Polar Checkout session to release a certificate.
     *
     * @return array{id: string, url: string}
     */
    public function createCertificateCheckoutSession(
        User $user,
        CourseCertificate $certificate,
        string $successUrl,
        string $cancelUrl,
        ?int $overrideAmountCentavos = null,
        ?Voucher $voucher = null,
        ?string $customerIp = null,
    ): array {
        $productId = (string) (config('services.polar.certificate_release_product_id') ?: config('services.polar.course_access_product_id', ''));

        if ($productId === '') {
            throw new RuntimeException('Certificate release is not linked to a Polar product yet (POLAR_CERTIFICATE_RELEASE_PRODUCT_ID).');
        }

        $originalCentavos = PaymentPricing::certificateReleaseAmountCentavos($certificate->course);
        $effectiveCentavos = $overrideAmountCentavos ?? $originalCentavos;
        $polarAmount = $this->convertPhpCentavosToPolarAmount($effectiveCentavos);

        $metadata = [
            'purpose' => PaymentTransaction::TYPE_CERTIFICATE_RELEASE,
            'user_id' => (string) $user->id,
            'certificate_uuid' => (string) $certificate->uuid,
            'course_id' => (string) $certificate->course_id,
            'original_amount_centavos' => (string) $originalCentavos,
            'expected_amount_centavos' => (string) $effectiveCentavos,
        ];

        if ($voucher !== null) {
            $metadata['voucher_id'] = (string) $voucher->id;
            $metadata['voucher_code'] = $voucher->code;
        }

        return $this->createPolarCheckout(
            $user,
            $productId,
            $polarAmount,
            $successUrl,
            $cancelUrl,
            $metadata,
            $customerIp,
        );
    }

    /**
     * Create a one-time Polar Checkout session for dynamic school workspace seats.
     *
     * @return array{id: string, url: string}
     */
    public function createWorkspaceSeatCheckoutSession(
        User $user,
        Workspace $workspace,
        int $seatCount,
        string $billingCycle,
        string $successUrl,
        string $cancelUrl,
        ?int $months = null,
        ?string $customerIp = null,
    ): array {
        $productId = (string) (config('services.polar.workspace_seats_product_id') ?: config('services.polar.course_access_product_id', ''));

        if ($productId === '') {
            throw new RuntimeException('Workspace seats are not linked to a Polar product yet (POLAR_WORKSPACE_SEATS_PRODUCT_ID).');
        }

        $normalizedSeats = max(1, $seatCount);

        if ($months !== null) {
            $summary = PaymentPricing::workspaceDurationSummary($normalizedSeats, $months);
            $effectiveMonths = $summary['months'];
            $totalPhp = $summary['totalPhp'];
            $storedCycle = $effectiveMonths === 1 ? 'monthly' : "{$effectiveMonths}m";
        } else {
            $isSemester = $billingCycle === 'semester';
            $effectiveMonths = $isSemester ? 6 : 1;
            $totalPhp = PaymentPricing::workspaceSeatTotalPhp($normalizedSeats, $billingCycle);
            $storedCycle = $isSemester ? 'semester' : 'monthly';
        }

        $totalCentavos = $totalPhp * 100;
        $polarAmount = $this->convertPhpCentavosToPolarAmount($totalCentavos);

        $metadata = [
            'purpose' => PaymentTransaction::TYPE_WORKSPACE_SEATS,
            'user_id' => (string) $user->id,
            'workspace_id' => (string) $workspace->id,
            'seats' => (string) $normalizedSeats,
            'cycle' => $storedCycle,
            'months' => (string) $effectiveMonths,
            'expected_amount_centavos' => (string) $totalCentavos,
        ];

        return $this->createPolarCheckout(
            $user,
            $productId,
            $polarAmount,
            $successUrl,
            $cancelUrl,
            $metadata,
            $customerIp,
        );
    }

    /**
     * @return array<string, mixed>
     */
    public function retrieveCheckoutSession(string $checkoutId): array
    {
        return (array) $this->client()
            ->get($this->apiUrl('v1/checkouts/'.rawurlencode($checkoutId)))
            ->throw()
            ->json();
    }

    public function createCustomerPortalSession(User $user, string $returnUrl): string
    {
        $response = (array) $this->client()
            ->post($this->apiUrl('v1/customer-sessions/'), [
                'external_customer_id' => (string) $user->id,
                'return_url' => $returnUrl,
            ])
            ->throw()
            ->json();

        return (string) ($response['customer_portal_url'] ?? '');
    }

    /**
     * Issue a full or partial refund through the Polar API and revoke access on full refund.
     *
     * @return array{ok: bool, refund_id: ?string, message: string}
     */
    public function refundTransaction(
        PaymentTransaction $transaction,
        string $reason = 'customer_request',
        ?string $comment = null,
    ): array {
        if ($transaction->status === 'refunded') {
            return [
                'ok' => false,
                'refund_id' => null,
                'message' => 'This transaction has already been refunded.',
            ];
        }

        $refundId = null;
        $resolvedOrderId = null;
        $meta = is_array($transaction->meta) ? $transaction->meta : [];
        $isPolarProvider = str_contains(strtolower((string) $transaction->provider), 'polar');

        if ($isPolarProvider) {
            $failed = fn (string $message): array => ['ok' => false, 'refund_id' => null, 'message' => $message];

            if (! $this->isConfigured()) {
                return $failed('Polar is not configured, so no money can be returned. Nothing was changed.');
            }

            try {
                $order = $this->findOrder($meta, (string) $transaction->reference);
            } catch (RuntimeException $exception) {
                return $failed($exception->getMessage());
            } catch (Throwable) {
                return $failed('Could not reach Polar to look up this order. Nothing was changed.');
            }

            if ($order === null) {
                return $failed('No Polar order was found for this payment. Nothing was changed.');
            }

            $resolvedOrderId = isset($order['id']) ? (string) $order['id'] : null;
            $amount = (int) ($order['refundable_amount'] ?? 0);
            if ($amount <= 0) {
                return $failed('Polar reports nothing left to refund on this order. Nothing was changed.');
            }

            $allowedReasons = ['duplicate', 'fraudulent', 'customer_request', 'service_disruption', 'satisfaction_guarantee', 'other'];
            $payload = [
                'order_id' => (string) $order['id'],
                'amount' => $amount,
                'reason' => in_array($reason, $allowedReasons, true) ? $reason : 'customer_request',
                'revoke_benefits' => true,
            ];

            if (filled($comment)) {
                $payload['comment'] = Str::limit((string) $comment, 500, '');
            }

            try {
                $refundResponse = $this->client()->post($this->apiUrl('v1/refunds/'), $payload);
            } catch (Throwable) {
                return $failed('Polar could not complete the refund request. Nothing was changed.');
            }

            if ($refundResponse->failed()) {
                return $failed('Polar could not complete the refund. Nothing was changed.');
            }

            $response = (array) $refundResponse->json();

            if (in_array($response['status'] ?? '', ['failed', 'canceled'], true)) {
                return $failed('Polar could not complete the refund. Nothing was changed.');
            }

            $refundId = isset($response['id']) ? (string) $response['id'] : null;
        }

        $this->markTransactionRefunded($transaction, $reason, $comment, $refundId, $resolvedOrderId);

        return [
            'ok' => true,
            'refund_id' => $refundId,
            'message' => $refundId !== null
                ? "Refund issued via Polar ({$refundId}) and access revoked."
                : 'Transaction marked as refunded and access revoked.',
        ];
    }

    /**
     * Verify a Polar Standard Webhooks signature and return the decoded event.
     *
     * @return array<string, mixed>
     *
     * @throws UnexpectedValueException
     */
    public function verifyWebhook(
        string $payload,
        string $webhookId,
        string $timestamp,
        string $signatureHeader,
        string $secret,
    ): array {
        if ($webhookId === '' || $timestamp === '' || $signatureHeader === '' || $secret === '') {
            throw new UnexpectedValueException('Missing webhook signature data.');
        }

        if (! ctype_digit($timestamp) || abs(time() - (int) $timestamp) > 300) {
            throw new UnexpectedValueException('Webhook timestamp is outside the allowed tolerance.');
        }

        $signatures = [];
        foreach (preg_split('/\s+/', trim($signatureHeader)) ?: [] as $part) {
            if (str_starts_with($part, 'v1,')) {
                $signatures[] = substr($part, 3);
            }
        }

        if ($signatures === []) {
            throw new UnexpectedValueException('Webhook signature header is invalid.');
        }

        $signedContent = $webhookId.'.'.$timestamp.'.'.$payload;
        $valid = false;

        foreach ($this->webhookKeys($secret) as $key) {
            $expected = base64_encode(hash_hmac('sha256', $signedContent, $key, true));

            foreach ($signatures as $signature) {
                if (hash_equals($expected, $signature)) {
                    $valid = true;
                    break 2;
                }
            }
        }

        if (! $valid) {
            throw new UnexpectedValueException('Invalid webhook signature.');
        }

        try {
            $event = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new UnexpectedValueException('Webhook payload is not valid JSON.');
        }

        if (! is_array($event) || ! isset($event['type'])) {
            throw new UnexpectedValueException('Webhook payload is not valid.');
        }

        return $event;
    }

    /**
     * Process a decoded Polar webhook event.
     *
     * @param  array<string, mixed>  $event
     */
    public function handleEvent(array $event, ?VoucherService $vouchers = null): void
    {
        $type = (string) ($event['type'] ?? '');
        $data = $event['data'] ?? null;

        if (! is_array($data)) {
            return;
        }

        if ($type === 'order.paid') {
            $this->fulfillOrder($data, $vouchers ?? app(VoucherService::class));
        } elseif ($type === 'order.refunded') {
            $this->revokeRefundedOrder($data);
        }
    }

    /**
     * Idempotently fulfill a paid Polar order based on metadata.purpose.
     *
     * @param  array<string, mixed>  $order
     */
    public function fulfillOrder(array $order, VoucherService $vouchers): void
    {
        $metadata = is_array($order['metadata'] ?? null) ? $order['metadata'] : [];
        $purpose = (string) ($metadata['purpose'] ?? PaymentTransaction::TYPE_COURSE_ACCESS);
        $orderId = (string) ($order['id'] ?? '');
        $checkoutId = (string) ($order['checkout_id'] ?? '');
        $reference = $checkoutId !== '' ? $checkoutId : $orderId;

        if ($reference === '' || ($order['status'] ?? '') === 'refunded') {
            return;
        }

        $polarAmount = isset($order['total_amount']) && is_numeric($order['total_amount'])
            ? (int) $order['total_amount']
            : (isset($order['amount']) && is_numeric($order['amount']) ? (int) $order['amount'] : null);
        $voucherId = (int) ($metadata['voucher_id'] ?? 0);
        $voucherCode = (string) ($metadata['voucher_code'] ?? '');
        $provider = $voucherCode !== '' ? self::PROVIDER.' · '.$voucherCode : self::PROVIDER;

        $extraMeta = array_filter([
            'polar_order_id' => $orderId !== '' ? $orderId : null,
            'polar_checkout_id' => $checkoutId !== '' ? $checkoutId : null,
            'polar_amount' => $polarAmount,
            'polar_currency' => $order['currency'] ?? $this->currency(),
            'voucher_id' => $voucherId > 0 ? $voucherId : null,
            'voucher_code' => $voucherCode !== '' ? $voucherCode : null,
            'original_amount_centavos' => isset($metadata['original_amount_centavos']) && is_numeric($metadata['original_amount_centavos'])
                ? (int) $metadata['original_amount_centavos']
                : null,
        ], fn (mixed $v): bool => $v !== null);

        if ($purpose === PaymentTransaction::TYPE_WORKSPACE_SEATS) {
            $workspaceId = (int) ($metadata['workspace_id'] ?? 0);
            $userId = (int) ($metadata['user_id'] ?? ($order['customer']['external_id'] ?? 0));
            $workspace = $workspaceId > 0 ? Workspace::query()->find($workspaceId) : null;
            $payer = $userId > 0 ? User::query()->find($userId) : null;

            if ($workspace !== null) {
                $seatCount = max(1, (int) ($metadata['seats'] ?? $workspace->billableSeatCount()));
                $billingCycle = in_array((string) ($metadata['cycle'] ?? 'semester'), ['monthly', 'semester'], true)
                    ? (string) $metadata['cycle']
                    : 'semester';
                $months = isset($metadata['months']) && is_numeric($metadata['months'])
                    ? PaymentPricing::normalizeWorkspaceMonths((int) $metadata['months'])
                    : null;
                $expectedCentavos = isset($metadata['expected_amount_centavos']) && is_numeric($metadata['expected_amount_centavos'])
                    ? (int) $metadata['expected_amount_centavos']
                    : (($months !== null
                        ? PaymentPricing::workspaceDurationSummary($seatCount, $months)['totalPhp']
                        : PaymentPricing::workspaceSeatTotalPhp($seatCount, $billingCycle)) * 100);

                $this->grantWorkspaceSeatPlan(
                    $workspace,
                    $payer,
                    $reference,
                    $seatCount,
                    $billingCycle,
                    $expectedCentavos,
                    self::PROVIDER,
                    $months,
                    $extraMeta,
                );
            }

            return;
        }

        if ($purpose === PaymentTransaction::TYPE_CERTIFICATE_RELEASE) {
            $certificateUuid = (string) ($metadata['certificate_uuid'] ?? '');
            $certificate = $certificateUuid !== ''
                ? CourseCertificate::withoutGlobalScope('workspace')
                    ->with(['course', 'user'])
                    ->where('uuid', $certificateUuid)
                    ->first()
                : null;

            if ($certificate !== null) {
                $originalCentavos = isset($metadata['original_amount_centavos']) && is_numeric($metadata['original_amount_centavos'])
                    ? (int) $metadata['original_amount_centavos']
                    : PaymentPricing::certificateReleaseAmountCentavos($certificate->course);
                $expectedCentavos = isset($metadata['expected_amount_centavos']) && is_numeric($metadata['expected_amount_centavos'])
                    ? (int) $metadata['expected_amount_centavos']
                    : $originalCentavos;

                $this->grantCertificateRelease(
                    $certificate,
                    $reference,
                    $expectedCentavos,
                    $provider,
                    $extraMeta,
                );

                if ($voucherId > 0 && $certificate->user !== null) {
                    $voucher = Voucher::query()->find($voucherId);
                    $transaction = $this->matchingTransactions($reference, $orderId)->first();
                    if ($voucher !== null) {
                        $vouchers->recordRedemption(
                            $voucher,
                            $certificate->user,
                            Voucher::APPLIES_CERTIFICATE_RELEASE,
                            $originalCentavos,
                            $expectedCentavos,
                            $transaction,
                        );
                    }
                }
            }

            return;
        }

        $userId = (int) ($metadata['user_id'] ?? ($order['customer']['external_id'] ?? 0));
        $user = $userId > 0 ? User::query()->find($userId) : null;

        if ($user !== null) {
            $originalCentavos = isset($metadata['original_amount_centavos']) && is_numeric($metadata['original_amount_centavos'])
                ? (int) $metadata['original_amount_centavos']
                : PaymentPricing::courseAccessAmountCentavos();
            $expectedCentavos = isset($metadata['expected_amount_centavos']) && is_numeric($metadata['expected_amount_centavos'])
                ? (int) $metadata['expected_amount_centavos']
                : $originalCentavos;

            $this->grantCourseAccess(
                $user,
                $reference,
                $expectedCentavos,
                $provider,
                $extraMeta,
            );

            if ($voucherId > 0) {
                $voucher = Voucher::query()->find($voucherId);
                $transaction = $this->matchingTransactions($reference, $orderId)->first();
                if ($voucher !== null) {
                    $vouchers->recordRedemption(
                        $voucher,
                        $user,
                        Voucher::APPLIES_COURSE_ACCESS,
                        $originalCentavos,
                        $expectedCentavos,
                        $transaction,
                    );
                }
            }
        }
    }

    /**
     * Revoke access when a Polar order is fully refunded. Partial refunds keep access active.
     *
     * @param  array<string, mixed>  $order
     */
    public function revokeRefundedOrder(array $order): ?PaymentTransaction
    {
        $status = (string) ($order['status'] ?? '');
        $total = (int) ($order['total_amount'] ?? 0);
        $refunded = (int) ($order['refunded_amount'] ?? 0);

        if ($status !== 'refunded' && ! ($total > 0 && $refunded >= $total)) {
            return null;
        }

        $orderId = (string) ($order['id'] ?? '');
        $checkoutId = (string) ($order['checkout_id'] ?? '');

        $transactions = $this->matchingTransactions($checkoutId, $orderId);

        foreach ($transactions as $transaction) {
            if ($transaction->status !== 'refunded') {
                $this->markTransactionRefunded($transaction, 'polar_webhook', 'Full refund received via Polar webhook.', $orderId ?: null);
            }
        }

        return $transactions->first();
    }

    /**
     * Find the transaction(s) already recorded for a payment, under either Polar ID.
     *
     * @return Collection<int, PaymentTransaction>
     */
    public function matchingTransactions(string ...$ids): Collection
    {
        $ids = array_values(array_unique(array_filter($ids)));

        if ($ids === []) {
            return collect();
        }

        return collect(PaymentTransaction::query()
            ->where(fn ($query) => $query
                ->whereIn('reference', $ids)
                ->orWhereIn('meta->polar_checkout_id', $ids)
                ->orWhereIn('meta->polar_order_id', $ids))
            ->orderBy('id')
            ->get()
            ->all());
    }

    /**
     * @param  array<string, mixed>  $extraMeta
     */
    private function existingPayment(string $reference, array $extraMeta): ?PaymentTransaction
    {
        $transaction = $this->matchingTransactions(
            $reference,
            (string) ($extraMeta['polar_checkout_id'] ?? ''),
            (string) ($extraMeta['polar_order_id'] ?? ''),
        )->first();

        if ($transaction !== null && $extraMeta !== []) {
            $meta = is_array($transaction->meta) ? $transaction->meta : [];
            // Order data from the webhook is authoritative; otherwise only fill gaps.
            $merged = isset($extraMeta['polar_order_id']) ? array_merge($meta, $extraMeta) : $meta + $extraMeta;
            $transaction->forceFill(['meta' => $merged])->save();
        }

        return $transaction;
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>|null
     */
    private function findOrder(array $meta, string $reference): ?array
    {
        $orderId = (string) ($meta['polar_order_id'] ?? '');

        if ($orderId !== '') {
            $orderResponse = $this->client()->get($this->apiUrl('v1/orders/'.rawurlencode($orderId)));

            if (in_array($orderResponse->status(), [401, 403], true)) {
                throw new RuntimeException('Polar rejected the order lookup because the access token is missing the required scope (orders:read). Nothing was changed.');
            }

            if (! $orderResponse->successful()) {
                return null;
            }

            $order = $orderResponse->json();

            return is_array($order) && isset($order['id']) ? $order : null;
        }

        $checkoutId = (string) ($meta['polar_checkout_id'] ?? $reference);
        $listResponse = $this->client()->get($this->apiUrl('v1/orders/'), ['checkout_id' => $checkoutId]);

        if (in_array($listResponse->status(), [401, 403], true)) {
            throw new RuntimeException('Polar rejected the order lookup because the access token is missing the required scope (orders:read). Nothing was changed.');
        }

        if (! $listResponse->successful()) {
            return null;
        }

        $response = (array) $listResponse->json();

        foreach ($response['items'] ?? [] as $order) {
            if (($order['checkout_id'] ?? null) === $checkoutId) {
                return $order;
            }
        }

        return null;
    }

    /**
     * Idempotently unlock full course access for the given learner.
     *
     * @param  array<string, mixed>  $extraMeta
     */
    public function grantCourseAccess(
        User $user,
        string $reference,
        ?int $amountCentavos = null,
        ?string $provider = null,
        array $extraMeta = [],
    ): bool {
        $savedReference = Str::limit($reference, 100, '');
        $paidAt = CarbonImmutable::now();
        $effectiveAmount = $amountCentavos ?? PaymentPricing::courseAccessAmountCentavos();
        $effectiveProvider = $provider ?? $this->inferProvider($savedReference);

        $transaction = DB::transaction(function () use ($user, $savedReference, $paidAt, $effectiveAmount, $effectiveProvider, $extraMeta): ?PaymentTransaction {
            $locked = User::query()->lockForUpdate()->findOrFail($user->id);

            if ($this->existingPayment($savedReference, $extraMeta) !== null || $locked->has_paid_course_access) {
                return null;
            }

            $locked->forceFill([
                'has_paid_course_access' => true,
                'course_access_paid_at' => $paidAt,
                'course_access_payment_reference' => $savedReference,
            ])->save();

            return PaymentTransaction::query()->create([
                'reference' => $savedReference,
                'user_id' => $locked->id,
                'workspace_id' => $locked->current_workspace_id,
                'type' => PaymentTransaction::TYPE_COURSE_ACCESS,
                'status' => 'paid',
                'amount_centavos' => max(0, $effectiveAmount),
                'currency' => 'PHP',
                'provider' => $effectiveProvider,
                'description' => 'LSI Pro · Lifetime Access',
                'meta' => $extraMeta !== [] ? $extraMeta : null,
                'paid_at' => $paidAt,
            ]);
        });

        if ($transaction === null) {
            return false;
        }

        $user->refresh();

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
     *
     * @param  array<string, mixed>  $extraMeta
     */
    public function grantCertificateRelease(
        CourseCertificate $certificate,
        string $reference,
        ?int $amountCentavos = null,
        ?string $provider = null,
        array $extraMeta = [],
    ): bool {
        $savedReference = Str::limit($reference, 100, '');
        $paidAt = CarbonImmutable::now();
        $effectiveAmount = $amountCentavos ?? PaymentPricing::certificateReleaseAmountCentavos($certificate->course);
        $effectiveProvider = $provider ?? $this->inferProvider($savedReference);

        $certificate->loadMissing(['user', 'course']);
        $courseName = (string) ($certificate->course?->name ?? ($certificate->meta['course_name'] ?? 'your course'));

        $transaction = DB::transaction(function () use ($certificate, $courseName, $savedReference, $paidAt, $effectiveAmount, $effectiveProvider, $extraMeta): ?PaymentTransaction {
            $locked = CourseCertificate::withoutGlobalScope('workspace')->lockForUpdate()->findOrFail($certificate->id);

            if ($this->existingPayment($savedReference, $extraMeta) !== null || $locked->paid_at !== null) {
                return null;
            }

            $locked->forceFill([
                'paid_at' => $paidAt,
                'payment_reference' => $savedReference,
                'payment_amount_centavos' => $effectiveAmount,
            ])->save();

            return PaymentTransaction::query()->create([
                'reference' => $savedReference,
                'user_id' => $locked->user_id,
                'workspace_id' => $locked->workspace_id,
                'course_id' => $locked->course_id,
                'course_certificate_id' => $locked->id,
                'type' => PaymentTransaction::TYPE_CERTIFICATE_RELEASE,
                'status' => 'paid',
                'amount_centavos' => max(0, $effectiveAmount),
                'currency' => 'PHP',
                'provider' => $effectiveProvider,
                'description' => 'Verified Certificate — '.$courseName,
                'meta' => $extraMeta !== [] ? $extraMeta : null,
                'paid_at' => $paidAt,
            ]);
        });

        if ($transaction === null) {
            return false;
        }

        $certificate->refresh();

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
     * Idempotently activate or renew a workspace seat plan and record its transaction.
     *
     * @param  array<string, mixed>  $extraMeta
     */
    public function grantWorkspaceSeatPlan(
        Workspace $workspace,
        ?User $payer,
        string $reference,
        int $seatCount,
        string $billingCycle,
        int $amountCentavos,
        string $provider = self::PROVIDER,
        ?int $months = null,
        array $extraMeta = [],
    ): PaymentTransaction {
        /** @var array{0: PaymentTransaction, 1: bool} $result */
        $result = DB::transaction(function () use ($workspace, $payer, $reference, $seatCount, $billingCycle, $amountCentavos, $provider, $months, $extraMeta): array {
            $lockedWorkspace = Workspace::query()->lockForUpdate()->findOrFail($workspace->id);

            $savedReference = Str::limit($reference, 100, '');
            $existing = $this->existingPayment($savedReference, $extraMeta);
            if ($existing !== null) {
                return [$existing, false];
            }

            $effectiveMonths = $months !== null
                ? PaymentPricing::normalizeWorkspaceMonths($months)
                : ($billingCycle === 'semester' ? 6 : 1);
            $now = CarbonImmutable::now();
            $baseDate = ($lockedWorkspace->plan_expires_at !== null && $lockedWorkspace->plan_expires_at->isFuture())
                ? CarbonImmutable::instance($lockedWorkspace->plan_expires_at)
                : $now;
            $expiresAt = $baseDate->addMonths($effectiveMonths);
            $normalizedSeats = max(1, $seatCount);
            $durationLabel = $effectiveMonths === 1 ? '1 Month' : "{$effectiveMonths} Months";
            $planLabel = $months !== null
                ? "Workspace Seats · {$durationLabel}"
                : ($billingCycle === 'semester' ? 'Workspace Seats · Per Semester' : 'Workspace Seats · Monthly');
            $storedCycle = $months !== null
                ? ($effectiveMonths === 1 ? 'monthly' : "{$effectiveMonths}m")
                : ($billingCycle === 'semester' ? 'semester' : 'monthly');

            $lockedWorkspace->forceFill([
                'paid_seats' => $normalizedSeats,
                'billing_cycle' => $storedCycle,
                'plan_paid_at' => $now,
                'plan_expires_at' => $expiresAt,
                'locked_at' => null,
                'last_payment_reference' => $savedReference,
            ])->save();

            $meta = array_merge($extraMeta, [
                'seats' => $normalizedSeats,
                'cycle' => $storedCycle,
                'months' => $effectiveMonths,
                'expires_at' => $expiresAt->toIso8601String(),
            ]);

            $transaction = PaymentTransaction::query()->create([
                'reference' => $savedReference,
                'user_id' => $payer?->id,
                'workspace_id' => $lockedWorkspace->id,
                'type' => PaymentTransaction::TYPE_WORKSPACE_SEATS,
                'status' => 'paid',
                'amount_centavos' => max(0, $amountCentavos),
                'currency' => 'PHP',
                'provider' => $provider,
                'description' => $planLabel.' — '.$lockedWorkspace->name,
                'meta' => $meta,
                'paid_at' => $now,
            ]);

            return [$transaction, true];
        });

        [$transaction, $created] = $result;

        if ($created) {
            $workspace->refresh();
            $this->sendInvoiceEmail($transaction, $payer?->email);
        }

        return $transaction;
    }

    /**
     * Convert a Polar checkout API exception into a user-friendly message.
     */
    public function friendlyCheckoutErrorMessage(Throwable $exception): string
    {
        if ($exception instanceof RequestException && str_contains($exception->response->body(), 'customer_email')) {
            return 'Your account email address could not be verified by our payment provider. Please update your email in Settings and try again.';
        }

        return 'Could not start Polar checkout right now. Please try again in a moment.';
    }

    /**
     * @param  array<string, string>  $metadata
     * @return array{id: string, url: string}
     */
    private function createPolarCheckout(
        User $user,
        string $productId,
        int $amount,
        string $successUrl,
        string $cancelUrl,
        array $metadata,
        ?string $customerIp = null,
    ): array {
        $payload = [
            'products' => [$productId],
            'prices' => [
                $productId => [[
                    'amount_type' => 'fixed',
                    'price_amount' => max(50, $amount),
                    'price_currency' => $this->currency(),
                ]],
            ],
            'success_url' => $successUrl.(str_contains($successUrl, '?') ? '&' : '?').'checkout_id={CHECKOUT_ID}',
            'return_url' => $cancelUrl,
            'external_customer_id' => (string) $user->id,
            'customer_email' => $user->email,
            'customer_name' => $user->name,
            'metadata' => $metadata,
        ];

        if (filled($customerIp)) {
            $payload['customer_ip_address'] = $customerIp;
        }

        $response = (array) $this->client()
            ->post($this->apiUrl('v1/checkouts/'), $payload)
            ->throw()
            ->json();

        return [
            'id' => (string) ($response['id'] ?? ''),
            'url' => (string) ($response['url'] ?? ''),
        ];
    }

    private function markTransactionRefunded(
        PaymentTransaction $transaction,
        string $reason,
        ?string $comment,
        ?string $refundId,
        ?string $polarOrderId = null,
    ): void {
        $meta = is_array($transaction->meta) ? $transaction->meta : [];
        $meta['refunded_at'] = CarbonImmutable::now()->toIso8601String();
        $meta['refund_reason'] = $reason;
        if (filled($comment)) {
            $meta['refund_comment'] = $comment;
        }
        if (filled($refundId)) {
            $meta['polar_refund_id'] = $refundId;
        }
        if (filled($polarOrderId) && ! filled($meta['polar_order_id'] ?? null)) {
            $meta['polar_order_id'] = $polarOrderId;
        }

        $transaction->forceFill([
            'status' => 'refunded',
            'meta' => $meta,
        ])->save();

        if ($transaction->type === PaymentTransaction::TYPE_COURSE_ACCESS && $transaction->user !== null) {
            $transaction->user->forceFill([
                'has_paid_course_access' => false,
                'course_access_paid_at' => null,
                'course_access_payment_reference' => null,
            ])->save();
        } elseif ($transaction->type === PaymentTransaction::TYPE_CERTIFICATE_RELEASE && $transaction->course_certificate_id !== null) {
            CourseCertificate::withoutGlobalScope('workspace')
                ->whereKey($transaction->course_certificate_id)
                ->update([
                    'paid_at' => null,
                    'payment_reference' => null,
                    'payment_amount_centavos' => null,
                ]);
        } elseif ($transaction->type === PaymentTransaction::TYPE_WORKSPACE_SEATS && $transaction->workspace !== null) {
            $remainingPaid = PaymentTransaction::query()
                ->where('type', PaymentTransaction::TYPE_WORKSPACE_SEATS)
                ->where('workspace_id', $transaction->workspace_id)
                ->where('id', '!=', $transaction->id)
                ->where('status', 'paid')
                ->orderBy('paid_at')
                ->orderBy('id')
                ->get();

            $recomputedExpiry = null;
            $latestPaidTx = null;

            foreach ($remainingPaid as $candidate) {
                $paidAt = $candidate->paid_at !== null
                    ? CarbonImmutable::instance($candidate->paid_at)
                    : CarbonImmutable::instance($candidate->created_at);
                $months = (isset($candidate->meta['months']) && is_numeric($candidate->meta['months']))
                    ? max(1, (int) $candidate->meta['months'])
                    : ((($candidate->meta['cycle'] ?? null) === 'semester') ? 6 : 1);
                $baseDate = ($recomputedExpiry !== null && $recomputedExpiry->greaterThan($paidAt))
                    ? $recomputedExpiry
                    : $paidAt;
                $recomputedExpiry = $baseDate->addMonths($months);
                $latestPaidTx = $candidate;
            }

            if ($recomputedExpiry !== null && $recomputedExpiry->isFuture() && $latestPaidTx !== null) {
                $updates = [
                    'plan_expires_at' => $recomputedExpiry,
                    'locked_at' => null,
                    'last_payment_reference' => $latestPaidTx->reference,
                ];
                if (isset($latestPaidTx->meta['seats'])) {
                    $updates['paid_seats'] = max(1, (int) $latestPaidTx->meta['seats']);
                }
                $transaction->workspace->forceFill($updates)->save();
            } else {
                $transaction->workspace->forceFill([
                    'plan_expires_at' => CarbonImmutable::now(),
                    'locked_at' => CarbonImmutable::now(),
                ])->save();
            }
        }
    }

    private function inferProvider(string $reference): string
    {
        if (str_starts_with($reference, 'pi_') || str_starts_with($reference, 'cs_')) {
            return 'Stripe';
        }

        if (str_starts_with($reference, 'PAY-') || str_starts_with($reference, 'WS-') || str_starts_with($reference, 'CERT-')) {
            return 'Demo Checkout';
        }

        return self::PROVIDER;
    }

    /**
     * @return list<string>
     */
    private function webhookKeys(string $secret): array
    {
        $keys = [];

        if (str_starts_with($secret, 'whsec_')) {
            $decoded = base64_decode(substr($secret, 6), true);

            if ($decoded !== false) {
                $keys[] = $decoded;
            }
        } else {
            $decoded = base64_decode($secret, true);

            if ($decoded !== false) {
                $keys[] = $decoded;
            }
        }

        $keys[] = $secret;

        return array_values(array_unique($keys));
    }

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

    private function client(): PendingRequest
    {
        return Http::withToken((string) config('services.polar.access_token'))
            ->withHeaders(['Polar-Version' => self::API_VERSION])
            ->acceptJson()
            ->timeout(15);
    }

    private function apiUrl(string $path): string
    {
        return rtrim((string) config('services.polar.api_url', 'https://api.polar.sh'), '/')
            .'/'.ltrim($path, '/');
    }
}
