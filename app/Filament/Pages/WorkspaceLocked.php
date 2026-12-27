<?php

namespace App\Filament\Pages;

use App\Models\Grade;
use App\Models\Workspace;
use App\Services\StripeCourseCheckoutService;
use App\Support\PaymentPricing;
use App\Support\WorkspaceContext;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class WorkspaceLocked extends Page
{
    protected static bool $shouldRegisterNavigation = false;

    protected static ?string $slug = 'workspace-locked';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedLockClosed;

    protected static ?string $title = 'Workspace Access Paused';

    protected string $view = 'filament.pages.workspace-locked';

    public int $selectedMonths = 6;

    public bool $stripeConfigured = false;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return (bool) $user?->is_admin && ! $user?->isSuperAdmin();
    }

    public function mount(): void
    {
        $this->stripeConfigured = app(StripeCourseCheckoutService::class)->isConfigured();
    }

    public function selectMonths(int $months): void
    {
        $this->selectedMonths = PaymentPricing::normalizeWorkspaceMonths($months);
    }

    public function activatePlan(): void
    {
        $workspace = $this->resolveWorkspace();
        $user = auth()->user();
        $stripe = app(StripeCourseCheckoutService::class);

        if (! $workspace || ! $user) {
            return;
        }

        $seatCount = max(1, (int) $workspace->users()->count());
        $summary = PaymentPricing::workspaceDurationSummary($seatCount, $this->selectedMonths);

        if ($stripe->isConfigured()) {
            $baseSuccessUrl = route('admin.workspace-seats.checkout.success');
            $successUrl = $baseSuccessUrl.(str_contains($baseSuccessUrl, '?') ? '&' : '?').'session_id={CHECKOUT_SESSION_ID}';
            $cancelUrl = route('admin.workspace-seats.checkout.cancel');

            $session = $stripe->createWorkspaceSeatCheckoutSession(
                $user,
                $workspace,
                $seatCount,
                $this->selectedMonths === 6 ? 'semester' : 'monthly',
                $successUrl,
                $cancelUrl,
                $this->selectedMonths,
            );

            $this->redirect($session['url'], navigate: false);

            return;
        }

        $now = CarbonImmutable::now();
        $reference = 'WS-'.$now->format('Y').'-'.strtoupper(Str::random(8));

        $stripe->grantWorkspaceSeatPlan(
            $workspace,
            $user,
            $reference,
            $seatCount,
            $this->selectedMonths === 6 ? 'semester' : 'monthly',
            $summary['totalPhp'] * 100,
            'Demo Checkout',
            $this->selectedMonths,
        );

        $this->redirect('/admin/workspace-billing', navigate: false);
    }

    public function exportGradesCsv(): StreamedResponse
    {
        $workspace = $this->resolveWorkspace();
        $slug = Str::slug($workspace?->name ?? 'workspace');
        $filename = "{$slug}-gradebook-".now()->timezone('Asia/Manila')->format('Y-m-d').'.csv';

        return response()->streamDownload(function () use ($workspace): void {
            $handle = fopen('php://output', 'wb');
            if ($handle === false) {
                return;
            }

            fputcsv($handle, ['Student', 'Email', 'Section', 'Term', 'Grade', 'Remarks', 'Updated (PHT)']);

            if ($workspace !== null) {
                Grade::withoutGlobalScope('workspace')
                    ->with(['user:id,name,email', 'section:id,name'])
                    ->where('workspace_id', $workspace->id)
                    ->orderBy('section_id')
                    ->orderBy('user_id')
                    ->chunk(200, function ($rows) use ($handle): void {
                        foreach ($rows as $grade) {
                            fputcsv($handle, [
                                $grade->user?->name ?? '',
                                $grade->user?->email ?? '',
                                $grade->section?->name ?? '',
                                $grade->grading_period ?? $grade->term ?? '',
                                $grade->grade ?? $grade->score ?? '',
                                $grade->remarks ?? '',
                                $grade->updated_at?->timezone('Asia/Manila')->format('Y-m-d H:i') ?? '',
                            ]);
                        }
                    });
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $workspace = $this->resolveWorkspace();
        $seatCount = max(1, (int) ($workspace?->users()->count() ?? 1));
        $durationOptions = PaymentPricing::workspaceDurationOptions($seatCount);
        $selectedSummary = PaymentPricing::workspaceDurationSummary($seatCount, $this->selectedMonths);

        $reasonLabel = match (true) {
            $workspace?->isManuallyLocked() === true => 'Your workspace has been temporarily paused by the platform administrator.',
            $workspace?->plan_expires_at !== null && $workspace->plan_expires_at->isPast() => 'Your paid workspace seat plan expired on '.$workspace->plan_expires_at->timezone('Asia/Manila')->format('M j, Y · g:i A').' (PHT).',
            $workspace?->trial_ends_at !== null && $workspace->trial_ends_at->isPast() => 'Your free trial ended on '.$workspace->trial_ends_at->timezone('Asia/Manila')->format('M j, Y · g:i A').' (PHT).',
            default => 'Activate a seat plan to continue managing exams, sections, and grading.',
        };

        return [
            'workspaceName' => $workspace?->name ?? 'Workspace',
            'statusLabel' => $workspace?->accessStatusLabel() ?? 'Locked',
            'reasonLabel' => $reasonLabel,
            'seatCount' => $seatCount,
            'durationOptions' => $durationOptions,
            'selectedSummary' => $selectedSummary,
            'stripeConfigured' => $this->stripeConfigured,
            'isManuallyLocked' => (bool) $workspace?->isManuallyLocked(),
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
}
