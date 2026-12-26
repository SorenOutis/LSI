<?php

namespace App\Filament\Widgets;

use App\Mail\PaymentInvoiceMail;
use App\Models\PaymentTransaction;
use App\Support\PaymentPricing;
use App\Support\WorkspaceContext;
use Carbon\CarbonImmutable;
use Filament\Widgets\Widget;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Throwable;

class WorkspacePricingWidget extends Widget
{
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

    /** @var array<string, string>|null */
    public ?array $paymentConfirmation = null;

    public static function canView(): bool
    {
        $user = auth()->user();

        return (bool) $user?->is_admin && ! $user?->isSuperAdmin();
    }

    public function setBillingCycle(string $cycle): void
    {
        if (in_array($cycle, ['monthly', 'semester'], true)) {
            $this->billingCycle = $cycle;
        }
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

        $workspace = app(WorkspaceContext::class)->workspace();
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

        $transaction = PaymentTransaction::query()->firstOrCreate(
            ['reference' => $reference],
            [
                'user_id' => auth()->id(),
                'workspace_id' => $workspace?->id,
                'type' => PaymentTransaction::TYPE_WORKSPACE_SEATS,
                'status' => 'paid',
                'amount_centavos' => max(0, $totalPhp * 100),
                'currency' => 'PHP',
                'provider' => $methodLabel,
                'description' => $planLabel.' — '.$workspaceName,
                'meta' => [
                    'seats' => $seatCount,
                    'cycle' => $this->billingCycle,
                ],
                'paid_at' => $now,
            ],
        );

        $recipientEmail = auth()->user()?->email;
        if (filled($recipientEmail)) {
            $context = app(WorkspaceContext::class);
            $previousWorkspaceId = $context->id();

            try {
                Mail::to($recipientEmail)->queue(new PaymentInvoiceMail($transaction));
            } catch (Throwable) {
                // Do not block the receipt modal if mail fails to queue.
            } finally {
                if ($previousWorkspaceId !== null && $context->id() !== $previousWorkspaceId) {
                    $context->set($previousWorkspaceId);
                }
            }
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
            'invoiceNumber' => $transaction->invoiceNumber(),
            'reference' => $reference,
            'paidAt' => $now->format('M j, Y · g:i A'),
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
        $workspace = app(WorkspaceContext::class)->workspace();
        $seatCount = $this->resolveSeatCount($workspace);
        $monthlyPricePhp = PaymentPricing::workspaceSeatMonthlyPricePhp();
        $semesterPricePhp = PaymentPricing::workspaceSeatSemesterPricePhp();
        $savingsPercent = PaymentPricing::workspaceSeatSemesterSavingsPercent();
        $isSemester = $this->billingCycle === 'semester';
        $activeUnitPricePhp = $isSemester ? $semesterPricePhp : $monthlyPricePhp;
        $activeTotalPhp = PaymentPricing::workspaceSeatTotalPhp($seatCount, $this->billingCycle);

        return [
            'workspaceName' => $workspace?->name ?? 'Workspace',
            'seatCount' => $seatCount,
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

    private function resolveSeatCount(mixed $workspace): int
    {
        if (! $workspace) {
            return 1;
        }

        return max(1, (int) $workspace->users()->count());
    }
}
