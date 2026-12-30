<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Workspace;
use App\Services\PolarCheckoutService;
use App\Support\PaymentPricing;
use App\Support\WorkspaceContext;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class WorkspaceSeatCheckoutController extends Controller
{
    public function __invoke(
        Request $request,
        PolarCheckoutService $polar,
        WorkspaceContext $context,
    ): RedirectResponse|Response {
        $user = $request->user();

        if (! $user?->is_admin) {
            abort(403);
        }

        $validated = $request->validate([
            'billing_cycle' => ['nullable', 'string', 'in:monthly,semester'],
            'months' => ['nullable', 'integer', 'min:1', 'max:12'],
        ]);

        $workspace = $this->resolveWorkspace($user, $context);
        if (! $workspace) {
            return redirect('/admin/workspace-billing')->with('error', 'No active workspace found for billing.');
        }

        $months = isset($validated['months']) ? (int) $validated['months'] : null;
        $billingCycle = $validated['billing_cycle'] ?? ($months === 6 ? 'semester' : 'monthly');
        $seatCount = $workspace->billableSeatCount();

        if (! $polar->isConfigured()) {
            if (! $polar->allowsDemoCheckout()) {
                $message = PolarCheckoutService::PRODUCTION_UNAVAILABLE_MESSAGE;

                if ($request->expectsJson() && ! $request->header('X-Inertia')) {
                    return response()->json(['message' => $message], 503);
                }

                return redirect('/admin/workspace-billing')->with('error', $message);
            }

            $now = CarbonImmutable::now();
            $reference = 'WS-'.$now->format('Y').'-'.strtoupper(Str::random(8));
            $totalPhp = $months !== null
                ? PaymentPricing::workspaceDurationSummary($seatCount, $months)['totalPhp']
                : PaymentPricing::workspaceSeatTotalPhp($seatCount, $billingCycle);
            $totalCentavos = $totalPhp * 100;

            $transaction = $polar->grantWorkspaceSeatPlan(
                $workspace,
                $user,
                $reference,
                $seatCount,
                $billingCycle,
                $totalCentavos,
                'Demo Checkout',
                $months,
            );

            return redirect('/admin/workspace-billing')->with(
                'workspacePaymentConfirmation',
                $this->confirmationPayload($workspace, $seatCount, $billingCycle, $totalCentavos, 'Demo Checkout', $transaction->invoiceNumber(), $reference, $now, $months),
            );
        }

        $successUrl = route('admin.workspace-seats.checkout.success');
        $cancelUrl = route('admin.workspace-seats.checkout.cancel');

        try {
            $session = $polar->createWorkspaceSeatCheckoutSession(
                $user,
                $workspace,
                $seatCount,
                $billingCycle,
                $successUrl,
                $cancelUrl,
                $months,
                $request->ip(),
            );
        } catch (Throwable $exception) {
            report($exception);

            return back()->with('error', $polar->friendlyCheckoutErrorMessage($exception));
        }

        return redirect()->away($session['url']);
    }

    public function success(
        Request $request,
        PolarCheckoutService $polar,
    ): RedirectResponse {
        $user = $request->user();

        if (! $user?->is_admin) {
            abort(403);
        }

        $checkoutId = (string) ($request->query('checkout_id') ?: $request->query('session_id', ''));
        if (! $polar->isConfigured() || $checkoutId === '') {
            return redirect('/admin')->with('error', 'Could not verify workspace Polar checkout session.');
        }

        try {
            $session = $polar->retrieveCheckoutSession($checkoutId);
        } catch (Throwable) {
            return redirect('/admin')->with('error', 'Could not verify workspace Polar checkout session.');
        }

        $metadata = is_array($session['metadata'] ?? null) ? $session['metadata'] : [];
        $isPaid = ($session['status'] ?? '') === 'succeeded';
        $workspaceId = (int) ($metadata['workspace_id'] ?? 0);
        $expectedUserId = (string) ($metadata['user_id'] ?? $session['external_customer_id'] ?? '');
        $matchesUser = $expectedUserId !== '' && $expectedUserId === (string) $user->id;

        $workspace = $workspaceId > 0 ? Workspace::query()->find($workspaceId) : null;

        if (! $isPaid || ! $matchesUser || ! $workspace) {
            return redirect('/admin')->with('error', 'Workspace payment has not been completed yet.');
        }

        $seatCount = max(1, (int) ($metadata['seats'] ?? $workspace->billableSeatCount()));
        $billingCycle = in_array((string) ($metadata['cycle'] ?? 'monthly'), ['monthly', 'semester'], true)
            ? (string) $metadata['cycle']
            : 'monthly';
        $months = isset($metadata['months']) && is_numeric($metadata['months'])
            ? PaymentPricing::normalizeWorkspaceMonths((int) $metadata['months'])
            : null;
        $amountCentavos = isset($metadata['expected_amount_centavos']) && is_numeric($metadata['expected_amount_centavos'])
            ? (int) $metadata['expected_amount_centavos']
            : (($months !== null
                ? PaymentPricing::workspaceDurationSummary($seatCount, $months)['totalPhp']
                : PaymentPricing::workspaceSeatTotalPhp($seatCount, $billingCycle)) * 100);
        $reference = (string) (($session['id'] ?? null) ?: $checkoutId);

        $extraMeta = array_filter([
            'polar_checkout_id' => $reference,
            'polar_amount' => isset($session['total_amount']) ? (int) $session['total_amount'] : null,
            'polar_currency' => $session['currency'] ?? $polar->currency(),
        ], fn (mixed $v): bool => $v !== null);

        if ($polar->matchingTransactions($reference)->contains('status', 'refunded')) {
            return redirect('/admin/workspace-billing')->with('error', 'This payment was refunded, so it cannot be used again.');
        }

        $transaction = $polar->grantWorkspaceSeatPlan(
            $workspace,
            $user,
            $reference,
            $seatCount,
            $billingCycle,
            $amountCentavos,
            'Polar',
            $months,
            $extraMeta,
        );

        $request->session()->forget(EducatorOnboardingController::PENDING_CHECKOUT_SESSION_KEY);

        return redirect('/admin/workspace-billing')->with(
            'workspacePaymentConfirmation',
            $this->confirmationPayload(
                $workspace,
                $seatCount,
                $billingCycle,
                $amountCentavos,
                'Polar',
                $transaction->invoiceNumber(),
                $transaction->reference,
                $transaction->paid_at ?? CarbonImmutable::now(),
                $months,
            ),
        );
    }

    public function cancel(Request $request, WorkspaceContext $context): RedirectResponse
    {
        if ($request->session()->has(EducatorOnboardingController::PENDING_CHECKOUT_SESSION_KEY)) {
            return redirect()->route('educator.onboarding', ['checkout' => 'canceled'])
                ->with('status', 'Checkout was canceled. No payment was charged.');
        }

        $user = $request->user();
        $workspace = $user ? $this->resolveWorkspace($user, $context) : null;

        if ($workspace instanceof Workspace && ! $workspace->hasActiveAccess()) {
            return redirect('/admin/workspace-locked')
                ->with('status', 'Workspace seat checkout was canceled. No payment was charged.');
        }

        return redirect('/admin/workspace-billing')->with('status', 'Workspace seat checkout was canceled. No payment was charged.');
    }

    private function resolveWorkspace(User $user, WorkspaceContext $context): ?Workspace
    {
        $workspace = $context->workspace();
        if ($workspace instanceof Workspace) {
            return $workspace;
        }

        if ($user->current_workspace_id) {
            return Workspace::query()->find($user->current_workspace_id);
        }

        return $user->workspaces()->first();
    }

    /**
     * @return array<string, string>
     */
    private function confirmationPayload(
        Workspace $workspace,
        int $seatCount,
        string $billingCycle,
        int $amountCentavos,
        string $provider,
        string $invoiceNumber,
        string $reference,
        mixed $paidAt,
        ?int $months = null,
    ): array {
        $effectiveMonths = $months !== null
            ? PaymentPricing::normalizeWorkspaceMonths($months)
            : ($billingCycle === 'semester' ? 6 : 1);
        $durationLabel = $effectiveMonths === 1 ? '1 Month' : "{$effectiveMonths} Months";
        $baseMonthly = PaymentPricing::workspaceSeatMonthlyPriceLabel();

        return [
            'badgeLabel' => 'WORKSPACE PLAN CONFIRMED',
            'title' => 'Payment Confirmed',
            'workspaceName' => $workspace->name,
            'planLabel' => "Workspace Seats · {$durationLabel}",
            'seatsLabel' => $seatCount.' '.Str::plural('seat', $seatCount)." × {$durationLabel} ({$baseMonthly}/seat/mo base)",
            'cycleLabel' => $durationLabel,
            'amountLabel' => '₱'.number_format((int) round($amountCentavos / 100)),
            'provider' => $provider,
            'invoiceNumber' => $invoiceNumber,
            'reference' => $reference,
            'paidAt' => $paidAt->timezone('Asia/Manila')->format('M j, Y · g:i A'),
            'receiptEmail' => (string) (auth()->user()?->email ?? ''),
        ];
    }
}
