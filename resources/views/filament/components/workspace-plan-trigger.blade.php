@php
    $user = auth()->user();
    $showTrigger = $user && $user->is_admin && ! $user->isSuperAdmin();
@endphp

@if ($showTrigger)
    @php
        $context = app(\App\Support\WorkspaceContext::class);
        $workspace = $context->workspace();
        if (! $workspace instanceof \App\Models\Workspace && $user->current_workspace_id) {
            $workspace = \App\Models\Workspace::query()->find($user->current_workspace_id);
        }
        $isLocked = $workspace && ! $workspace->hasActiveAccess();
        $isComplimentary = (bool) ($workspace?->is_complimentary ?? false);
        $hasPaid = (bool) $workspace?->hasActivePaidPlan();
        $isTrial = (bool) $workspace?->isOnActiveTrial();
        $trialDays = $workspace?->trialDaysRemaining() ?? 0;
        $targetUrl = $isLocked ? url('/admin/workspace-locked') : url('/admin/workspace-billing');

        if ($isLocked) {
            $pillLabel = 'Plan Paused · Activate';
            $pillClasses = 'border-rose-500/35 bg-rose-500/10 text-rose-700 hover:bg-rose-500/15 dark:border-rose-400/35 dark:bg-rose-500/15 dark:text-rose-300';
            $dotClasses = 'bg-rose-500';
        } elseif ($isComplimentary) {
            $pillLabel = 'Complimentary Plan';
            $pillClasses = 'border-sky-500/30 bg-sky-500/10 text-sky-700 hover:bg-sky-500/15 dark:border-sky-400/30 dark:bg-sky-500/15 dark:text-sky-300';
            $dotClasses = 'bg-sky-500';
        } elseif ($hasPaid) {
            $paidSeats = max(1, (int) ($workspace->paid_seats ?? 1));
            $pillLabel = "Active · {$paidSeats} ".Str::plural('seat', $paidSeats);
            $pillClasses = 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 hover:bg-emerald-500/15 dark:border-emerald-400/30 dark:bg-emerald-500/15 dark:text-emerald-300';
            $dotClasses = 'bg-emerald-500';
        } elseif ($isTrial) {
            $pillLabel = "Trial · {$trialDays}d left · Upgrade";
            $pillClasses = $trialDays <= 3
                ? 'border-amber-500/35 bg-amber-500/12 text-amber-800 hover:bg-amber-500/20 dark:border-amber-400/35 dark:bg-amber-500/15 dark:text-amber-300'
                : 'border-emerald-500/30 bg-emerald-500/10 text-emerald-700 hover:bg-emerald-500/15 dark:border-emerald-400/30 dark:bg-emerald-500/15 dark:text-emerald-300';
            $dotClasses = $trialDays <= 3 ? 'bg-amber-500' : 'bg-emerald-500';
        } else {
            $pillLabel = 'Billing & Plans';
            $pillClasses = 'border-zinc-200/90 bg-white/80 text-zinc-700 hover:border-zinc-400 hover:text-zinc-950 dark:border-zinc-700/80 dark:bg-zinc-900/80 dark:text-zinc-200 dark:hover:text-white';
            $dotClasses = 'bg-amber-500';
        }
    @endphp

    <a
        href="{{ $targetUrl }}"
        data-testid="topbar-workspace-plan-pill"
        class="inline-flex h-9 shrink-0 items-center gap-2 whitespace-nowrap rounded-full border px-3 text-xs font-semibold shadow-2xs transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500/50 {{ $pillClasses }}"
        title="Manage workspace seat plan and receipts"
    >
        <span class="h-2 w-2 shrink-0 rounded-full {{ $dotClasses }}"></span>
        <span class="leading-none">{{ $pillLabel }}</span>
    </a>
@endif
