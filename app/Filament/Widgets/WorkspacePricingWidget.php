<?php

namespace App\Filament\Widgets;

use App\Models\PaymentTransaction;
use App\Models\Workspace;
use App\Services\StripeCourseCheckoutService;
use App\Support\PaymentPricing;
use App\Support\WorkspaceContext;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Illuminate\Support\Str;

class WorkspacePricingWidget extends Widget
{
    protected static bool $isDiscovered = false;

    protected static ?int $sort = 1;

    protected static bool $isLazy = false;

    protected int|string|array $columnSpan = [
        'default' => 'full',
        'xl' => 'full',
    ];

    protected string $view = 'filament.widgets.workspace-pricing-widget';

    public string $billingCycle = 'semester';

    public string $paymentMethod = 'gcash';

    public bool $showCheckoutModal = false;

    public bool $stripeConfigured = false;

    /** @var array<string, string>|null */
    public ?array $paymentConfirmation = null;

    public static function canView(): bool
    {
        $user = auth()->user();

        return (bool) $user?->is_admin && ! $user?->isSuperAdmin();
    }

    public function mount(): void
    {
        $this->stripeConfigured = app(StripeCourseCheckoutService::class)->isConfigured();

        $workspace = $this->resolveWorkspace();
        if ($workspace?->preferred_billing_cycle && in_array($workspace->preferred_billing_cycle, ['monthly', 'semester'], true)) {
            $this->billingCycle = $workspace->preferred_billing_cycle;
        }

        $flashed = session()->pull('workspacePaymentConfirmation');
        if (is_array($flashed)) {
            $this->paymentConfirmation = $flashed;
        }
    }

    public function setBillingCycle(string $cycle): void
    {
        if (in_array($cycle, ['monthly', 'semester'], true)) {
            $this->billingCycle = $cycle;
        }
    }

    public function startStripeCheckout(): void
    {
        $stripe = app(StripeCourseCheckoutService::class);
        $user = auth()->user();
        $workspace = $this->resolveWorkspace();

        if (! $stripe->isConfigured() || ! $user || ! $workspace) {
            $this->showCheckoutModal = true;

            return;
        }

        $seatCount = $this->resolveSeatCount($workspace);
        $baseSuccessUrl = route('admin.workspace-seats.checkout.success');
        $successUrl = $baseSuccessUrl.(str_contains($baseSuccessUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}';
        $cancelUrl = route('admin.workspace-seats.checkout.cancel');

        $session = $stripe->createWorkspaceSeatCheckoutSession(
            $user,
            $workspace,
            $seatCount,
            $this->billingCycle,
            $successUrl,
            $cancelUrl,
        );

        $this->redirect($session['url'], navigate: false);
    }

    public function openCheckoutModal(): void
    {
        $this->showCheckoutModal = true;
    }

    public function closeCheckoutModal(): void
    {
        $this->showCheckoutModal = false;
    }

    public function confirmSeatPayment(): void
    {
        $this->validate([
            'billingCycle' => ['required', 'in:monthly,semester'],
            'paymentMethod' => ['required', 'in:gcash,maya,card'],
        ]);

        $workspace = $this->resolveWorkspace();
        $workspaceName = $workspace?->name ?? 'Workspace';
        $seatCount = $this->resolveSeatCount($workspace);
        $totalPhp = PaymentPricing::workspaceSeatTotalPhp($seatCount, $this->billingCycle);
        $isSemester = $this->billingCycle === 'semester';
        $unitLabel = $isSemester
            ? PaymentPricing::workspaceSeatSemesterPriceLabel().' / seat / sem'
            : PaymentPricing::workspaceSeatMonthlyPriceLabel().' / seat / mo';

        $methodLabel = match ($this->paymentMethod) {
            'maya' => 'Maya (Demo Checkout)',
            'card' => 'Card (Demo Checkout)',
            default => 'GCash (Demo Checkout)',
        };

        $now = CarbonImmutable::now();
        $reference = 'WS-'.$now->format('Y').'-'.strtoupper(Str::random(8));
        $planLabel = $isSemester ? 'Workspace Seats · Per Semester' : 'Workspace Seats · Monthly';
        $invoiceNumber = '';

        if ($workspace instanceof Workspace) {
            $transaction = app(StripeCourseCheckoutService::class)->grantWorkspaceSeatPlan(
                $workspace,
                auth()->user(),
                $reference,
                $seatCount,
                $this->billingCycle,
                max(0, $totalPhp * 100),
                $methodLabel,
            );
            $invoiceNumber = $transaction->invoiceNumber();
        }

        $this->showCheckoutModal = false;
        $this->paymentConfirmation = [
            'badgeLabel' => 'WORKSPACE PLAN CONFIRMED',
            'title' => 'Payment Confirmed',
            'workspaceName' => $workspaceName,
            'planLabel' => $planLabel,
            'seatsLabel' => $seatCount.' '.Str::plural('seat', $seatCount).' × '.$unitLabel,
            'cycleLabel' => $isSemester ? 'Per Semester' : 'Monthly',
            'amountLabel' => '₱'.number_format($totalPhp),
            'provider' => $methodLabel,
            'invoiceNumber' => $invoiceNumber,
            'reference' => $reference,
            'paidAt' => $now->timezone('Asia/Manila')->format('M j, Y · g:i A'),
            'receiptEmail' => (string) (auth()->user()?->email ?? ''),
        ];
    }

    public function openLastReceipt(): void
    {
        $workspace = $this->resolveWorkspace();
        if (! $workspace) {
            return;
        }

        $transaction = PaymentTransaction::query()
            ->where('workspace_id', $workspace->id)
            ->where('type', PaymentTransaction::TYPE_WORKSPACE_SEATS)
            ->where('status', 'paid')
            ->latest('paid_at')
            ->first();

        if (! $transaction) {
            return;
        }

        $meta = is_array($transaction->meta) ? $transaction->meta : [];
        $cycle = ($meta['cycle'] ?? $workspace->billing_cycle) === 'monthly' ? 'monthly' : 'semester';
        $isSemester = $cycle === 'semester';
        $seats = max(1, (int) ($meta['seats'] ?? $workspace->paid_seats ?? $this->resolveSeatCount($workspace)));
        $unitLabel = $isSemester
            ? PaymentPricing::workspaceSeatSemesterPriceLabel().' / seat / sem'
            : PaymentPricing::workspaceSeatMonthlyPriceLabel().' / seat / mo';

        $this->paymentConfirmation = [
            'badgeLabel' => 'WORKSPACE PLAN CONFIRMED',
            'title' => 'Official Payment Receipt',
            'workspaceName' => $workspace->name,
            'planLabel' => $isSemester ? 'Workspace Seats · Per Semester' : 'Workspace Seats · Monthly',
            'seatsLabel' => $seats.' '.Str::plural('seat', $seats).' × '.$unitLabel,
            'cycleLabel' => $isSemester ? 'Per Semester' : 'Monthly',
            'amountLabel' => '₱'.number_format((int) round(((int) $transaction->amount_centavos) / 100)),
            'provider' => $transaction->provider,
            'invoiceNumber' => $transaction->invoiceNumber(),
            'reference' => $transaction->reference,
            'paidAt' => $transaction->paid_at?->timezone('Asia/Manila')->format('M j, Y · g:i A') ?? '',
            'receiptEmail' => (string) (auth()->user()?->email ?? ''),
        ];
    }

    public function dismissPaymentConfirmation(): void
    {
        $this->paymentConfirmation = null;
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $workspace = $this->resolveWorkspace();
        $seatCount = $this->resolveSeatCount($workspace);
        $monthlyPricePhp = PaymentPricing::workspaceSeatMonthlyPricePhp();
        $semesterPricePhp = PaymentPricing::workspaceSeatSemesterPricePhp();
        $savingsPercent = PaymentPricing::workspaceSeatSemesterSavingsPercent();
        $isSemester = $this->billingCycle === 'semester';
        $activeUnitPricePhp = $isSemester ? $semesterPricePhp : $monthlyPricePhp;
        $activeTotalPhp = PaymentPricing::workspaceSeatTotalPhp($seatCount, $this->billingCycle);

        $paidSeats = (int) ($workspace?->paid_seats ?? 0);
        $expiresAt = $workspace?->plan_expires_at;
        $planStatus = 'unpaid';
        $planExpiresAtLabel = null;
        $trialDaysRemaining = $workspace?->trialDaysRemaining() ?? 0;
        $trialEndsAtLabel = $workspace?->trial_ends_at?->timezone('Asia/Manila')->format('M j, Y');
        $isComplimentary = (bool) ($workspace?->is_complimentary ?? false);

        if ($isComplimentary) {
            $planStatus = 'complimentary';
        } elseif ($expiresAt !== null) {
            $planExpiresAtLabel = $expiresAt->timezone('Asia/Manila')->format('M j, Y');
            if ($expiresAt->isPast()) {
                $planStatus = 'expired';
            } elseif ($expiresAt->lessThanOrEqualTo(now()->addDays(14))) {
                $planStatus = 'expiring_soon';
            } else {
                $planStatus = 'active';
            }
        } elseif ($workspace?->isOnActiveTrial()) {
            $planStatus = 'trial';
        }

        $hasLastReceipt = $workspace !== null && PaymentTransaction::query()
            ->where('workspace_id', $workspace->id)
            ->where('type', PaymentTransaction::TYPE_WORKSPACE_SEATS)
            ->where('status', 'paid')
            ->exists();

        return [
            'workspaceName' => $workspace?->name ?? 'Workspace',
            'seatCount' => $seatCount,
            'paidSeats' => $paidSeats,
            'planStatus' => $planStatus,
            'planExpiresAtLabel' => $planExpiresAtLabel,
            'hasLastReceipt' => $hasLastReceipt,
            'trialDaysRemaining' => $trialDaysRemaining,
            'trialEndsAtLabel' => $trialEndsAtLabel,
            'stripeConfigured' => $this->stripeConfigured,
            'billingCycle' => $this->billingCycle,
            'monthlyPriceLabel' => PaymentPricing::workspaceSeatMonthlyPriceLabel(),
            'semesterPriceLabel' => PaymentPricing::workspaceSeatSemesterPriceLabel(),
            'activeUnitPriceLabel' => '₱'.number_format($activeUnitPricePhp),
            'activeUnitSuffix' => $isSemester ? '/ seat / sem' : '/ seat / mo',
            'activeTotalLabel' => '₱'.number_format($activeTotalPhp),
            'monthlyTotalLabel' => '₱'.number_format(PaymentPricing::workspaceSeatTotalPhp($seatCount, 'monthly')),
            'semesterTotalLabel' => '₱'.number_format(PaymentPricing::workspaceSeatTotalPhp($seatCount, 'semester')),
            'savingsPercent' => $savingsPercent,
            'courseAccessPriceLabel' => PaymentPricing::courseAccessPriceLabel(),
            'certificateReleasePriceLabel' => PaymentPricing::certificateReleasePriceLabel(),
            'sectionCertificatePaymentRequired' => PaymentPricing::sectionCertificatePaymentRequired(),
        ];
    }

    private function resolveWorkspace(): ?Workspace
    {
        $workspace = app(WorkspaceContext::class)->workspace();
        if ($workspace instanceof Workspace) {
            return $workspace;
        }

        $user = auth()->user();
        if ($user?->current_workspace_id) {
            return Workspace::query()->find($user->current_workspace_id);
        }

        return $user?->workspaces()->first();
    }

    private function resolveSeatCount(?Workspace $workspace): int
    {
        if (! $workspace) {
            return 1;
        }

        return max(1, (int) $workspace->users()->count());
    }
}
