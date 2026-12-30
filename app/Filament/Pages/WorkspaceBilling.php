<?php

namespace App\Filament\Pages;

use App\Models\PaymentTransaction;
use App\Models\Workspace;
use App\Services\PolarCheckoutService;
use App\Support\PaymentPricing;
use App\Support\WorkspaceContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class WorkspaceBilling extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'workspace-billing';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCreditCard;

    protected static ?string $title = 'Workspace Billing & Plans';

    protected string $view = 'filament.pages.workspace-billing';

    public int $selectedMonths = 6;

    public string $paymentMethod = 'gcash';

    public bool $showCheckoutModal = false;

    public bool $stripeConfigured = false;

    /** @var array<string, string>|null */
    public ?array $paymentConfirmation = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) $user?->is_admin && ! $user?->isSuperAdmin();
    }

    public function mount(): void
    {
        $this->stripeConfigured = app(PolarCheckoutService::class)->isConfigured();

        $flashed = session()->pull('workspacePaymentConfirmation');
        if (is_array($flashed)) {
            $this->paymentConfirmation = $flashed;
        }
    }

    public function selectMonths(int $months): void
    {
        $this->selectedMonths = PaymentPricing::normalizeWorkspaceMonths($months);
    }

    public function updatedSelectedMonths(mixed $value): void
    {
        $this->selectedMonths = PaymentPricing::normalizeWorkspaceMonths((int) $value);
    }

    public function startCheckout(): void
    {
        $polar = app(PolarCheckoutService::class);
        $user = auth()->user();
        $workspace = $this->resolveWorkspace();

        if (! $workspace || ! $user) {
            return;
        }

        if (! $polar->isConfigured()) {
            if (! $polar->allowsDemoCheckout()) {
                Notification::make()
                    ->title('Checkout unavailable')
                    ->body(PolarCheckoutService::PRODUCTION_UNAVAILABLE_MESSAGE)
                    ->danger()
                    ->send();

                return;
            }

            $this->showCheckoutModal = true;

            return;
        }

        $seatCount = $this->resolveSeatCount($workspace);
        $successUrl = route('admin.workspace-seats.checkout.success');
        $cancelUrl = route('admin.workspace-seats.checkout.cancel');

        try {
            $session = $polar->createWorkspaceSeatCheckoutSession(
                $user,
                $workspace,
                $seatCount,
                $this->selectedMonths === 6 ? 'semester' : 'monthly',
                $successUrl,
                $cancelUrl,
                $this->selectedMonths,
                request()->ip(),
            );
        } catch (\Throwable $exception) {
            report($exception);

            Notification::make()
                ->title('Checkout unavailable')
                ->body($polar->friendlyCheckoutErrorMessage($exception))
                ->danger()
                ->send();

            return;
        }

        $this->redirect($session['url'], navigate: false);
    }

    public function closeCheckoutModal(): void
    {
        $this->showCheckoutModal = false;
    }

    public function confirmDemoPayment(): void
    {
        if (! app(PolarCheckoutService::class)->allowsDemoCheckout()) {
            $this->showCheckoutModal = false;

            Notification::make()
                ->title('Checkout unavailable')
                ->body(PolarCheckoutService::PRODUCTION_UNAVAILABLE_MESSAGE)
                ->danger()
                ->send();

            return;
        }

        $this->validate([
            'selectedMonths' => ['required', 'integer', 'min:1', 'max:12'],
            'paymentMethod' => ['required', 'in:gcash,maya,card'],
        ]);

        $workspace = $this->resolveWorkspace();
        if (! $workspace) {
            return;
        }

        $seatCount = $this->resolveSeatCount($workspace);
        $summary = PaymentPricing::workspaceDurationSummary($seatCount, $this->selectedMonths);
        $methodLabel = match ($this->paymentMethod) {
            'maya' => 'Maya (Demo Checkout)',
            'card' => 'Card (Demo Checkout)',
            default => 'GCash (Demo Checkout)',
        };

        $now = CarbonImmutable::now();
        $reference = 'WS-'.$now->format('Y').'-'.strtoupper(Str::random(8));

        $transaction = app(PolarCheckoutService::class)->grantWorkspaceSeatPlan(
            $workspace,
            auth()->user(),
            $reference,
            $seatCount,
            $this->selectedMonths === 6 ? 'semester' : 'monthly',
            max(0, $summary['totalPhp'] * 100),
            $methodLabel,
            $this->selectedMonths,
        );

        $this->showCheckoutModal = false;
        $this->paymentConfirmation = $this->buildReceiptPayload($workspace, $transaction);
    }

    public function openReceipt(int $transactionId): void
    {
        $workspace = $this->resolveWorkspace();
        if (! $workspace) {
            return;
        }

        $transaction = PaymentTransaction::query()
            ->where('workspace_id', $workspace->id)
            ->where('type', PaymentTransaction::TYPE_WORKSPACE_SEATS)
            ->where('id', $transactionId)
            ->first();

        if (! $transaction) {
            return;
        }

        $this->paymentConfirmation = $this->buildReceiptPayload($workspace, $transaction);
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
        $durationOptions = PaymentPricing::workspaceDurationOptions($seatCount);
        $selectedSummary = PaymentPricing::workspaceDurationSummary($seatCount, $this->selectedMonths);

        $receipts = $workspace !== null
            ? PaymentTransaction::query()
                ->where('workspace_id', $workspace->id)
                ->where('type', PaymentTransaction::TYPE_WORKSPACE_SEATS)
                ->where('status', 'paid')
                ->latest('paid_at')
                ->get()
                ->map(fn (PaymentTransaction $tx): array => [
                    'id' => $tx->id,
                    'invoiceNumber' => $tx->invoiceNumber(),
                    'description' => $tx->description ?: 'Workspace Seat Plan',
                    'amountLabel' => '₱'.number_format((int) round(((int) $tx->amount_centavos) / 100)),
                    'provider' => $tx->provider,
                    'reference' => $tx->reference,
                    'paidAt' => $tx->paid_at?->timezone('Asia/Manila')->format('M j, Y · g:i A') ?? '—',
                    'payload' => $this->buildReceiptPayload($workspace, $tx),
                ])
            : collect();

        $planStatus = 'unpaid';
        $planMeta = null;

        if ($workspace?->is_complimentary) {
            $planStatus = 'complimentary';
            $planMeta = 'Platform complimentary access';
        } elseif ($workspace?->hasActivePaidPlan()) {
            $planStatus = 'active';
            $planMeta = $workspace->paid_seats.' '.Str::plural('paid seat', $workspace->paid_seats).' · Renews '.$workspace->plan_expires_at?->timezone('Asia/Manila')->format('M j, Y');
        } elseif ($workspace?->isOnActiveTrial()) {
            $days = $workspace->trialDaysRemaining();
            $planStatus = 'trial';
            $planMeta = "{$days} ".Str::plural('day', $days).' left · Ends '.$workspace->trial_ends_at?->timezone('Asia/Manila')->format('M j, Y');
        }

        return [
            'workspaceName' => $workspace?->name ?? 'Workspace',
            'seatCount' => $seatCount,
            'planStatus' => $planStatus,
            'planMeta' => $planMeta,
            'baseMonthlyLabel' => PaymentPricing::workspaceSeatMonthlyPriceLabel(),
            'durationOptions' => $durationOptions,
            'selectedSummary' => $selectedSummary,
            'stripeConfigured' => $this->stripeConfigured,
            /** @var Collection<int, array<string, mixed>> $receipts */
            'receipts' => $receipts,
            'studentLifetimeLabel' => PaymentPricing::courseAccessPriceLabel(),
            'certificateReleaseLabel' => PaymentPricing::certificateReleasePriceLabel(),
        ];
    }

    /**
     * @return array<string, string>
     */
    private function buildReceiptPayload(Workspace $workspace, PaymentTransaction $tx): array
    {
        $meta = is_array($tx->meta) ? $tx->meta : [];
        $months = isset($meta['months']) && is_numeric($meta['months'])
            ? (int) $meta['months']
            : (($meta['cycle'] ?? '') === 'semester' ? 6 : 1);
        $durationLabel = $months === 1 ? '1 Month' : "{$months} Months";
        $seats = max(1, (int) ($meta['seats'] ?? $workspace->paid_seats ?? $this->resolveSeatCount($workspace)));
        $baseMonthly = PaymentPricing::workspaceSeatMonthlyPriceLabel();

        return [
            'badgeLabel' => 'WORKSPACE PLAN CONFIRMED',
            'title' => 'Official Payment Receipt',
            'workspaceName' => $workspace->name,
            'planLabel' => "Workspace Seats · {$durationLabel}",
            'seatsLabel' => $seats.' '.Str::plural('seat', $seats)." × {$durationLabel} ({$baseMonthly}/seat/mo base)",
            'cycleLabel' => $durationLabel,
            'amountLabel' => '₱'.number_format((int) round(((int) $tx->amount_centavos) / 100)),
            'provider' => $tx->provider,
            'invoiceNumber' => $tx->invoiceNumber(),
            'reference' => $tx->reference,
            'paidAt' => $tx->paid_at?->timezone('Asia/Manila')->format('M j, Y · g:i A') ?? '—',
            'receiptEmail' => (string) (auth()->user()?->email ?? ''),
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

        return $workspace->billableSeatCount();
    }
}
