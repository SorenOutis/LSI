<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Workspace;
use App\Services\StripeCourseCheckoutService;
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
        StripeCourseCheckoutService $stripe,
        WorkspaceContext $context,
    ): RedirectResponse|Response {
        $user = $request->user();

        if (! $user?->is_admin) {
            abort(403);
        }

        $validated = $request->validate([
            'billing_cycle' => ['required', 'string', 'in:monthly,semester'],
        ]);

        $workspace = $this->resolveWorkspace($user, $context);
        if (! $workspace) {
            return redirect('/admin')->with('error', 'No active workspace found for billing.');
        }

        $billingCycle = $validated['billing_cycle'];
        $seatCount = max(1, (int) $workspace->users()->count());

        if (! $stripe->isConfigured()) {
            $now = CarbonImmutable::now();
            $reference = 'WS-'.$now->format('Y').'-'.strtoupper(Str::random(8));
            $totalCentavos = PaymentPricing::workspaceSeatTotalPhp($seatCount, $billingCycle) * 100;

            $transaction = $stripe->grantWorkspaceSeatPlan(
                $workspace,
                $user,
                $reference,
                $seatCount,
                $billingCycle,
                $totalCentavos,
                'Demo Checkout',
            );

            return redirect('/admin')->with(
                'workspacePaymentConfirmation',
                $this->confirmationPayload($workspace, $seatCount, $billingCycle, $totalCentavos, 'Demo Checkout', $transaction->invoiceNumber(), $reference, $now),
            );
        }

        $baseSuccessUrl = route('admin.workspace-seats.checkout.success');
        $successUrl = $baseSuccessUrl.(str_contains($baseSuccessUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}';
        $cancelUrl = route('admin.workspace-seats.checkout.cancel');

        $session = $stripe->createWorkspaceSeatCheckoutSession(
            $user,
            $workspace,
            $seatCount,
            $billingCycle,
            $successUrl,
            $cancelUrl,
        );

        return redirect()->away($session['url']);
    }

    public function success(
        Request $request,
        StripeCourseCheckoutService $stripe,
    ): RedirectResponse {
        $user = $request->user();

        if (! $user?->is_admin) {
            abort(403);
        }

        $sessionId = (string) $request->query('session_id', '');
        if (! $stripe->isConfigured() || $sessionId === '') {
            return redirect('/admin')->with('error', 'Could not verify workspace Stripe checkout session.');
        }

        try {
            $session = $stripe->retrieveCheckoutSession($sessionId);
        } catch (Throwable) {
            return redirect('/admin')->with('error', 'Could not verify workspace Stripe checkout session.');
        }

        $isPaid = ($session->payment_status ?? null) === 'paid';
        $workspaceId = (int) ($session->metadata->workspace_id ?? 0);
        $expectedUserId = (string) ($session->client_reference_id ?? $session->metadata->user_id ?? '');
        $matchesUser = $expectedUserId !== '' && $expectedUserId === (string) $user->id;

        $workspace = $workspaceId > 0 ? Workspace::query()->find($workspaceId) : null;

        if (! $isPaid || ! $matchesUser || ! $workspace) {
            return redirect('/admin')->with('error', 'Workspace payment has not been completed yet.');
        }

        $seatCount = max(1, (int) ($session->metadata->seats ?? $workspace->users()->count()));
        $billingCycle = in_array((string) ($session->metadata->cycle ?? 'semester'), ['monthly', 'semester'], true)
            ? (string) $session->metadata->cycle
            : 'semester';
        $amountCentavos = isset($session->amount_total) && is_numeric($session->amount_total)
            ? (int) $session->amount_total
            : PaymentPricing::workspaceSeatTotalPhp($seatCount, $billingCycle) * 100;
        $reference = (string) (($session->payment_intent ?? null) ?: ($session->id ?? $sessionId));

        $transaction = $stripe->grantWorkspaceSeatPlan(
            $workspace,
            $user,
            $reference,
            $seatCount,
            $billingCycle,
            $amountCentavos,
            'Stripe',
        );

        return redirect('/admin')->with(
            'workspacePaymentConfirmation',
            $this->confirmationPayload(
                $workspace,
                $seatCount,
                $billingCycle,
                $amountCentavos,
                'Stripe',
                $transaction->invoiceNumber(),
                $transaction->reference,
                $transaction->paid_at ?? CarbonImmutable::now(),
            ),
        );
    }

    public function cancel(): RedirectResponse
    {
        return redirect('/admin')->with('status', 'Workspace seat checkout was canceled. No payment was charged.');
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
    ): array {
        $isSemester = $billingCycle === 'semester';
        $unitLabel = $isSemester
            ? PaymentPricing::workspaceSeatSemesterPriceLabel().' / seat / sem'
            : PaymentPricing::workspaceSeatMonthlyPriceLabel().' / seat / mo';

        return [
            'badgeLabel' => 'WORKSPACE PLAN CONFIRMED',
            'title' => 'Payment Confirmed',
            'workspaceName' => $workspace->name,
            'planLabel' => $isSemester ? 'Workspace Seats · Per Semester' : 'Workspace Seats · Monthly',
            'seatsLabel' => $seatCount.' '.Str::plural('seat', $seatCount).' × '.$unitLabel,
            'cycleLabel' => $isSemester ? 'Per Semester' : 'Monthly',
            'amountLabel' => '₱'.number_format((int) round($amountCentavos / 100)),
            'provider' => $provider,
            'invoiceNumber' => $invoiceNumber,
            'reference' => $reference,
            'paidAt' => $paidAt->timezone('Asia/Manila')->format('M j, Y · g:i A'),
        ];
    }
}
