<x-filament-panels::page>
    <div class="mx-auto max-w-6xl space-y-8" data-testid="workspace-billing-page">
        {{-- Hero Status Header --}}
        <section class="relative overflow-hidden rounded-3xl border border-stone-200/80 bg-gradient-to-br from-white via-stone-50/70 to-amber-50/40 p-6 shadow-sm dark:border-white/10 dark:from-[#171717] dark:via-[#141414] dark:to-[#1d1714] sm:p-8">
            <div class="flex flex-col gap-5 lg:flex-row lg:items-end lg:justify-between">
                <div class="space-y-2.5">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="inline-flex items-center rounded-full bg-amber-500/12 px-3 py-1 text-[11px] font-bold tracking-wider text-amber-700 uppercase dark:bg-amber-400/15 dark:text-amber-300">
                            Workspace Billing
                        </span>
                        <span class="inline-flex items-center gap-1.5 rounded-full border border-stone-200/90 bg-white/80 px-3 py-1 text-xs font-medium text-stone-700 tabular-nums dark:border-white/10 dark:bg-white/5 dark:text-stone-300">
                            <x-heroicon-m-users class="h-3.5 w-3.5" />
                            {{ $seatCount }} {{ \Illuminate\Support\Str::plural('active seat', $seatCount) }}
                        </span>
                        @if ($planStatus === 'complimentary')
                            <span class="inline-flex items-center gap-1 rounded-full bg-sky-500/12 px-3 py-1 text-xs font-semibold text-sky-700 dark:bg-sky-400/15 dark:text-sky-300">
                                <x-heroicon-m-sparkles class="h-3.5 w-3.5" />
                                {{ $planMeta }}
                            </span>
                        @elseif ($planStatus === 'active')
                            <span class="inline-flex items-center gap-1 rounded-full bg-emerald-500/12 px-3 py-1 text-xs font-semibold text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300">
                                <x-heroicon-m-check-circle class="h-3.5 w-3.5" />
                                Active &middot; {{ $planMeta }}
                            </span>
                        @elseif ($planStatus === 'trial')
                            <span class="inline-flex items-center gap-1 rounded-full bg-emerald-500/12 px-3 py-1 text-xs font-semibold text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300">
                                <x-heroicon-m-clock class="h-3.5 w-3.5" />
                                Free Trial &middot; {{ $planMeta }}
                            </span>
                        @else
                            <span class="inline-flex items-center rounded-full border border-stone-200 bg-white/70 px-3 py-1 text-xs font-medium text-stone-500 dark:border-white/10 dark:bg-white/5 dark:text-stone-400">
                                No Active Plan
                            </span>
                        @endif
                    </div>

                    <h2 class="text-2xl font-bold tracking-tight text-stone-950 sm:text-3xl dark:text-white">
                        {{ $workspaceName }}
                    </h2>
                    <p class="max-w-2xl text-sm leading-relaxed text-stone-600 dark:text-stone-400">
                        Simple monthly per-seat pricing starting at
                        <strong class="font-semibold text-stone-950 dark:text-white">{{ $baseMonthlyLabel }} / seat / mo</strong>.
                        Lock in more months to unlock automatic savings of up to 25%.
                    </p>
                </div>

                <div class="flex flex-wrap gap-3 text-xs text-stone-500 dark:text-stone-400">
                    <div class="rounded-2xl border border-stone-200/80 bg-white/80 px-4 py-2.5 dark:border-white/10 dark:bg-white/5">
                        <p class="text-[10px] font-semibold tracking-wider uppercase">Student Pro</p>
                        <p class="mt-0.5 text-sm font-bold text-stone-950 tabular-nums dark:text-white">{{ $studentLifetimeLabel }}</p>
                    </div>
                    <div class="rounded-2xl border border-stone-200/80 bg-white/80 px-4 py-2.5 dark:border-white/10 dark:bg-white/5">
                        <p class="text-[10px] font-semibold tracking-wider uppercase">Certificate Release</p>
                        <p class="mt-0.5 text-sm font-bold text-stone-950 tabular-nums dark:text-white">{{ $certificateReleaseLabel }}</p>
                    </div>
                </div>
            </div>
        </section>

        {{-- Duration Selector + Live Order Summary --}}
        <div class="grid gap-6 lg:grid-cols-12">
            <div class="space-y-4 lg:col-span-7">
                <div class="flex items-center justify-between">
                    <h3 class="text-sm font-semibold tracking-tight text-stone-900 dark:text-white">
                        Choose billing duration
                    </h3>
                    <span class="text-xs text-stone-500 dark:text-stone-400">
                        One-time payment &middot; Instant activation
                    </span>
                </div>

                {{-- Interactive Custom Months Slider (1–12 Months) --}}
                <div class="rounded-3xl border border-stone-200/80 bg-white p-5 shadow-xs dark:border-white/10 dark:bg-[#171717]">
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="text-base font-bold text-stone-950 tabular-nums dark:text-white" data-testid="billing-slider-label">
                                {{ $selectedSummary['label'] }}
                            </span>
                            @if ($selectedSummary['badge'])
                                <span class="rounded-full bg-emerald-500/12 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700 tabular-nums dark:bg-emerald-400/15 dark:text-emerald-300">
                                    {{ $selectedSummary['badge'] }}
                                </span>
                            @else
                                <span class="rounded-full bg-stone-100 px-2.5 py-0.5 text-[11px] font-medium text-stone-500 dark:bg-white/10 dark:text-stone-400">
                                    Standard rate
                                </span>
                            @endif
                        </div>
                        <span class="text-xs font-medium text-stone-500 tabular-nums dark:text-stone-400">
                            Effective: <strong class="font-semibold text-stone-950 dark:text-white">₱{{ number_format($selectedSummary['effectiveMonthlyPhp']) }}</strong> / seat / mo
                        </span>
                    </div>

                    <div class="mt-4">
                        <input
                            type="range"
                            min="1"
                            max="12"
                            step="1"
                            wire:model.live="selectedMonths"
                            data-testid="billing-months-slider"
                            aria-label="Choose number of months"
                            class="h-2 w-full cursor-pointer appearance-none rounded-full bg-stone-200 accent-stone-950 dark:bg-white/15 dark:accent-white"
                        />
                        <div class="mt-2 flex items-center justify-between text-[11px] font-medium text-stone-400 tabular-nums dark:text-stone-500">
                            <span>1m</span>
                            <span>3m</span>
                            <span>6m</span>
                            <span>9m</span>
                            <span>12m</span>
                        </div>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-2">
                    @foreach ($durationOptions as $option)
                        @php($isSelected = $selectedSummary['months'] === $option['months'])
                        <button
                            type="button"
                            wire:key="billing-duration-{{ $option['months'] }}"
                            wire:click="selectMonths({{ $option['months'] }})"
                            data-testid="billing-duration-{{ $option['months'] }}m"
                            class="group relative flex cursor-pointer flex-col items-start rounded-3xl border p-5 text-left transition-all motion-safe:duration-200 motion-safe:hover:-translate-y-0.5 {{ $isSelected ? 'border-stone-950 bg-white shadow-md ring-2 ring-stone-950/10 dark:border-white dark:bg-[#1c1c1c] dark:ring-white/15' : 'border-stone-200/80 bg-white/80 hover:border-stone-400 hover:bg-white dark:border-white/10 dark:bg-[#151515] dark:hover:border-white/25' }}"
                        >
                            @if ($option['tag'])
                                <span class="mb-2 inline-flex items-center rounded-full bg-stone-950 px-2.5 py-0.5 text-[10px] font-bold tracking-wide text-white uppercase dark:bg-white dark:text-stone-950">
                                    {{ $option['tag'] }}
                                </span>
                            @endif

                            <div class="flex w-full items-center justify-between gap-2">
                                <span class="text-base font-bold text-stone-950 dark:text-white">
                                    {{ $option['label'] }}
                                </span>
                                @if ($option['badge'])
                                    <span class="rounded-full bg-emerald-500/12 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700 tabular-nums dark:bg-emerald-400/15 dark:text-emerald-300">
                                        {{ $option['badge'] }}
                                    </span>
                                @endif
                            </div>

                            <div class="mt-3 flex items-baseline gap-1.5">
                                <span class="text-3xl font-bold tracking-tight text-stone-950 tabular-nums dark:text-white">
                                    ₱{{ number_format($option['effectiveMonthlyPhp']) }}
                                </span>
                                <span class="text-xs font-medium text-stone-500 dark:text-stone-400">
                                    / seat / mo
                                </span>
                            </div>

                            <p class="mt-1.5 text-xs text-stone-500 tabular-nums dark:text-stone-400">
                                Total: <strong class="font-semibold text-stone-800 dark:text-stone-200">₱{{ number_format($option['totalPhp']) }}</strong>
                                for {{ $seatCount }} {{ \Illuminate\Support\Str::plural('seat', $seatCount) }}
                                @if ($option['savingsPhp'] > 0)
                                    &middot; Save ₱{{ number_format($option['savingsPhp']) }}
                                @endif
                            </p>

                            <span
                                class="mt-3 inline-flex h-5 w-5 items-center justify-center rounded-full border {{ $isSelected ? 'border-stone-950 bg-stone-950 text-white dark:border-white dark:bg-white dark:text-stone-950' : 'border-stone-300 bg-transparent dark:border-white/20' }}"
                                aria-hidden="true"
                            >
                                @if ($isSelected)
                                    <x-heroicon-m-check class="h-3 w-3" />
                                @endif
                            </span>
                        </button>
                    @endforeach
                </div>
            </div>

            {{-- Order Summary Card --}}
            <aside class="flex flex-col justify-between rounded-3xl border border-stone-200/80 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-[#171717] lg:col-span-5">
                <div class="space-y-5">
                    <div>
                        <p class="text-[11px] font-bold tracking-wider text-stone-500 uppercase dark:text-stone-400">
                            Order Summary
                        </p>
                        <h3 class="mt-1 text-lg font-bold text-stone-950 dark:text-white">
                            {{ $workspaceName }} &middot; {{ $selectedSummary['label'] }}
                        </h3>
                    </div>

                    <dl
                        wire:loading.class="opacity-60"
                        wire:target="selectedMonths,selectMonths"
                        class="divide-y divide-stone-200/70 rounded-2xl border border-stone-200/70 bg-stone-50/75 text-sm motion-safe:transition-opacity motion-safe:duration-150 dark:divide-white/10 dark:border-white/10 dark:bg-white/[0.03]"
                    >
                        <div class="flex items-center justify-between gap-4 px-4 py-3">
                            <dt class="text-stone-500 dark:text-stone-400">
                                {{ $seatCount }} {{ \Illuminate\Support\Str::plural('seat', $seatCount) }} &times; {{ $baseMonthlyLabel }} &times; {{ $selectedSummary['months'] }} {{ \Illuminate\Support\Str::plural('mo', $selectedSummary['months']) }}
                            </dt>
                            <dd class="font-medium tabular-nums {{ $selectedSummary['savingsPhp'] > 0 ? 'text-stone-400 line-through' : 'text-stone-950 dark:text-white' }}">
                                ₱{{ number_format($selectedSummary['originalTotalPhp']) }}
                            </dd>
                        </div>

                        @if ($selectedSummary['savingsPhp'] > 0)
                            <div class="flex items-center justify-between gap-4 px-4 py-3">
                                <dt class="font-medium text-emerald-700 dark:text-emerald-300">
                                    Multi-month discount ({{ $selectedSummary['discountPercent'] }}% off)
                                </dt>
                                <dd class="font-semibold text-emerald-700 tabular-nums dark:text-emerald-300">
                                    -₱{{ number_format($selectedSummary['savingsPhp']) }}
                                </dd>
                            </div>
                        @endif

                        <div class="flex items-baseline justify-between gap-4 px-4 py-3.5">
                            <dt class="font-semibold text-stone-950 dark:text-white">Total due today</dt>
                            <dd class="text-2xl font-bold tracking-tight text-stone-950 tabular-nums dark:text-white" data-testid="billing-total-due">
                                ₱{{ number_format($selectedSummary['totalPhp']) }}
                            </dd>
                        </div>
                    </dl>

                    <ul class="space-y-2 text-xs text-stone-600 dark:text-stone-300">
                        <li class="flex items-center gap-2">
                            <x-heroicon-m-check-circle class="h-4 w-4 shrink-0 text-emerald-500" />
                            Your school's own private workspace for sections, exams &amp; student rosters
                        </li>
                        <li class="flex items-center gap-2">
                            <x-heroicon-m-check-circle class="h-4 w-4 shrink-0 text-emerald-500" />
                            Includes {{ \App\Support\PaymentPricing::workspaceStudentsPerSeat() }} students per seat
                        </li>
                        <li class="flex items-center gap-2">
                            <x-heroicon-m-check-circle class="h-4 w-4 shrink-0 text-emerald-500" />
                            Echo AI included ({{ \App\Support\PaymentPricing::echoAiUsageLimitLabel() }})
                        </li>
                        <li class="flex items-center gap-2">
                            <x-heroicon-m-check-circle class="h-4 w-4 shrink-0 text-emerald-500" />
                            Official PDF receipts &amp; email invoices included
                        </li>
                    </ul>
                </div>

                <div class="mt-6 space-y-2.5">
                    <button
                        type="button"
                        wire:click="startCheckout"
                        wire:loading.attr="disabled"
                        wire:target="startCheckout"
                        data-testid="billing-pay-btn"
                        class="inline-flex min-h-12 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-stone-950 px-5 text-sm font-semibold text-white shadow-sm transition hover:opacity-90 disabled:cursor-wait disabled:opacity-60 dark:bg-white dark:text-stone-950"
                    >
                        <span wire:loading.remove wire:target="startCheckout" class="inline-flex items-center gap-2">
                            <x-heroicon-m-credit-card class="h-4.5 w-4.5" />
                            <span>
                                {{ $stripeConfigured ? 'Pay ₱'.number_format($selectedSummary['totalPhp']).' via Polar' : 'Activate Plan · ₱'.number_format($selectedSummary['totalPhp']) }}
                            </span>
                        </span>
                        <span wire:loading.inline-flex wire:target="startCheckout" class="hidden items-center gap-2">
                            <svg class="h-4 w-4 animate-spin" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                            </svg>
                            <span>{{ $stripeConfigured ? 'Opening Polar Checkout…' : 'Activating Plan…' }}</span>
                        </span>
                    </button>
                    <p class="flex items-center justify-center gap-1.5 text-[11px] text-stone-500 dark:text-stone-400">
                        <x-heroicon-m-shield-check class="h-3.5 w-3.5 text-emerald-600 dark:text-emerald-400" />
                        {{ $stripeConfigured ? 'Secured by Polar' : 'Demo checkout mode' }} &middot; Instant activation
                    </p>
                </div>
            </aside>
        </div>

        {{-- Receipts History --}}
        <section class="rounded-3xl border border-stone-200/80 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-[#171717]">
            <div class="mb-4 flex items-center justify-between gap-2">
                <div>
                    <h3 class="text-base font-bold tracking-tight text-stone-950 dark:text-white">
                        Payment Receipts
                    </h3>
                    <p class="text-xs text-stone-500 dark:text-stone-400">
                        View or download official PDF receipts for your workspace seat payments.
                    </p>
                </div>
            </div>

            @if ($receipts->isNotEmpty())
                <div class="divide-y divide-stone-200/70 dark:divide-white/10">
                    @foreach ($receipts as $receipt)
                        <div class="flex flex-col gap-3 py-4 sm:flex-row sm:items-center sm:justify-between">
                            <div class="min-w-0 space-y-0.5">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-mono text-xs font-semibold text-stone-950 dark:text-white">
                                        {{ $receipt['invoiceNumber'] }}
                                    </span>
                                    <span class="rounded-full bg-emerald-500/12 px-2 py-0.5 text-[10px] font-semibold text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300">
                                        Paid
                                    </span>
                                </div>
                                <p class="text-sm font-medium text-stone-800 dark:text-stone-200">
                                    {{ $receipt['description'] }}
                                </p>
                                <p class="text-xs text-stone-500 dark:text-stone-400">
                                    {{ $receipt['paidAt'] }} &middot; {{ $receipt['provider'] }} &middot; <span class="font-mono">{{ $receipt['reference'] }}</span>
                                </p>
                            </div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="mr-1 text-base font-bold tabular-nums text-stone-950 dark:text-white">
                                    {{ $receipt['amountLabel'] }}
                                </span>
                                <button
                                    type="button"
                                    wire:click="openReceipt({{ $receipt['id'] }})"
                                    class="inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-full border border-stone-200 bg-white px-3 text-xs font-semibold text-stone-700 transition hover:bg-stone-50 dark:border-white/15 dark:bg-white/5 dark:text-stone-200"
                                >
                                    View
                                </button>
                                <button
                                    type="button"
                                    x-on:click="window.downloadLsiWorkspaceReceiptPdf(@js($receipt['payload']))"
                                    class="inline-flex h-9 cursor-pointer items-center gap-1.5 rounded-full bg-stone-950 px-3 text-xs font-semibold text-white transition hover:opacity-90 dark:bg-white dark:text-stone-950"
                                >
                                    <x-heroicon-m-arrow-down-tray class="h-3.5 w-3.5" />
                                    PDF
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @else
                <div class="rounded-2xl border border-dashed border-stone-200/90 px-6 py-10 text-center dark:border-white/10">
                    <p class="text-sm font-semibold text-stone-900 dark:text-white">No workspace receipts yet</p>
                    <p class="mt-1 text-xs text-stone-500 dark:text-stone-400">
                        Your official invoices and downloadable PDF receipts will appear here after activation.
                    </p>
                </div>
            @endif
        </section>
    </div>

    {{-- Demo Checkout Fallback Modal --}}
    @if ($showCheckoutModal)
        <div class="fixed inset-0 z-50 flex items-center justify-center bg-black/45 p-4 backdrop-blur-md" role="dialog" aria-modal="true">
            <div class="relative w-full max-w-md rounded-[28px] border border-stone-200/80 bg-white p-6 text-stone-950 shadow-2xl dark:border-white/10 dark:bg-[#171717] dark:text-white sm:p-7">
                <button
                    type="button"
                    wire:click="closeCheckoutModal"
                    class="absolute top-4 right-4 inline-flex h-9 w-9 cursor-pointer items-center justify-center rounded-full text-stone-500 hover:bg-stone-100 dark:hover:bg-white/10"
                >
                    <x-heroicon-m-x-mark class="h-5 w-5" />
                </button>
                <h3 class="text-xl font-bold">Confirm Plan Activation</h3>
                <p class="mt-1 text-xs text-stone-500 dark:text-stone-400">
                    {{ $workspaceName }} &middot; {{ $selectedSummary['label'] }} &middot; ₱{{ number_format($selectedSummary['totalPhp']) }}
                </p>
                <div class="mt-5 grid grid-cols-3 gap-2">
                    @foreach (['gcash' => 'GCash', 'maya' => 'Maya', 'card' => 'Card'] as $key => $label)
                        <button
                            type="button"
                            wire:click="$set('paymentMethod', '{{ $key }}')"
                            class="min-h-11 cursor-pointer rounded-2xl border text-xs font-semibold transition {{ $paymentMethod === $key ? 'border-stone-950 bg-stone-950 text-white dark:border-white dark:bg-white dark:text-stone-950' : 'border-stone-200 dark:border-white/10' }}"
                        >
                            {{ $label }}
                        </button>
                    @endforeach
                </div>
                <button
                    type="button"
                    wire:click="confirmDemoPayment"
                    class="mt-6 inline-flex min-h-11 w-full cursor-pointer items-center justify-center rounded-full bg-stone-950 px-4 text-sm font-semibold text-white dark:bg-white dark:text-stone-950"
                >
                    Confirm &middot; ₱{{ number_format($selectedSummary['totalPhp']) }}
                </button>
            </div>
        </div>
    @endif

    {{-- Apple HIG Payment Confirmation Sheet --}}
    @if ($paymentConfirmation)
        <div
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/45 p-4 backdrop-blur-md"
            role="dialog"
            aria-modal="true"
            data-testid="workspace-payment-confirmation"
        >
            <div class="relative w-full max-w-md overflow-hidden rounded-[28px] border border-stone-200/70 bg-white p-6 text-stone-950 shadow-[0_24px_64px_-16px_rgb(0_0_0/0.32)] dark:border-white/10 dark:bg-[#171717] dark:text-white sm:p-7">
                <button
                    type="button"
                    wire:click="dismissPaymentConfirmation"
                    aria-label="Close confirmation"
                    class="absolute top-4 right-4 inline-flex h-10 w-10 cursor-pointer items-center justify-center rounded-full text-stone-500 hover:bg-stone-100 dark:hover:bg-white/10"
                >
                    <x-heroicon-m-x-mark class="h-5 w-5" />
                </button>
                <div class="pt-2 text-center">
                    <span class="mx-auto flex h-14 w-14 items-center justify-center rounded-full bg-emerald-500/12 text-emerald-600 ring-8 ring-emerald-500/6 dark:text-emerald-400">
                        <x-heroicon-m-check class="h-7 w-7" />
                    </span>
                    <p class="mt-4 inline-flex items-center rounded-full border border-amber-500/30 bg-amber-500/10 px-2.5 py-0.5 text-[10px] font-bold tracking-[0.12em] text-amber-700 uppercase dark:text-amber-300">
                        {{ $paymentConfirmation['badgeLabel'] }}
                    </p>
                    <h3 class="mt-2.5 text-xl font-bold tracking-tight">{{ $paymentConfirmation['title'] }}</h3>
                </div>
                <dl class="mt-5 divide-y divide-stone-200/70 rounded-2xl border border-stone-200/70 bg-stone-50/75 text-xs dark:divide-white/10 dark:border-white/10 dark:bg-white/[0.03]">
                    <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-stone-500">Workspace</dt><dd class="font-semibold">{{ $paymentConfirmation['workspaceName'] }}</dd></div>
                    <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-stone-500">Plan</dt><dd class="font-medium">{{ $paymentConfirmation['planLabel'] }}</dd></div>
                    <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-stone-500">Amount Paid</dt><dd class="font-semibold tabular-nums">{{ $paymentConfirmation['amountLabel'] }}</dd></div>
                    <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-stone-500">Method</dt><dd class="font-medium">{{ $paymentConfirmation['provider'] }}</dd></div>
                    <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-stone-500">Invoice</dt><dd class="font-mono">{{ $paymentConfirmation['invoiceNumber'] }}</dd></div>
                    <div class="flex items-center justify-between gap-4 px-4 py-2.5">
                        <dt class="text-stone-500">Reference</dt>
                        <dd class="flex items-center gap-2">
                            <span class="max-w-[10rem] truncate font-mono">{{ $paymentConfirmation['reference'] }}</span>
                            <button
                                type="button"
                                x-data="{ copied: false }"
                                x-on:click="navigator.clipboard?.writeText(@js($paymentConfirmation['reference'])); copied = true; setTimeout(() => copied = false, 1600)"
                                class="cursor-pointer rounded-lg border border-stone-200 bg-white px-2 py-0.5 text-[10px] font-semibold text-stone-700 dark:border-white/15 dark:bg-white/5 dark:text-stone-200"
                            >
                                <span x-text="copied ? 'Copied' : 'Copy'">Copy</span>
                            </button>
                        </dd>
                    </div>
                    <div class="flex justify-between gap-4 px-4 py-2.5"><dt class="text-stone-500">Date</dt><dd class="tabular-nums">{{ $paymentConfirmation['paidAt'] }}</dd></div>
                </dl>
                <div class="mt-5 flex flex-col gap-2">
                    <button
                        type="button"
                        data-testid="workspace-download-pdf-btn"
                        x-on:click="window.downloadLsiWorkspaceReceiptPdf(@js($paymentConfirmation))"
                        class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-2xl border border-stone-300 bg-white px-4 text-sm font-semibold text-stone-900 dark:border-white/15 dark:bg-white/5 dark:text-white"
                    >
                        <x-heroicon-m-arrow-down-tray class="h-4 w-4" />
                        Download PDF Receipt
                    </button>
                    <button
                        type="button"
                        wire:click="dismissPaymentConfirmation"
                        class="inline-flex min-h-11 w-full cursor-pointer items-center justify-center rounded-2xl bg-stone-950 px-4 text-sm font-semibold text-white dark:bg-white dark:text-stone-950"
                    >
                        Done
                    </button>
                </div>
                <p class="mt-3 text-center text-[11px] text-stone-500">
                    Receipt sent to {{ ! empty($paymentConfirmation['receiptEmail']) ? $paymentConfirmation['receiptEmail'] : 'your email' }}
                </p>
            </div>
        </div>
    @endif

    @once
        <script>
            window.downloadLsiWorkspaceReceiptPdf = window.downloadLsiWorkspaceReceiptPdf || function (receipt) {
                const W = 1275, H = 1650;
                const canvas = document.createElement('canvas');
                canvas.width = W;
                canvas.height = H;
                const ctx = canvas.getContext('2d');
                if (!ctx) return;

                const sans = '-apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif';
                const mono = 'ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace';

                ctx.fillStyle = '#ffffff';
                ctx.fillRect(0, 0, W, H);
                const grad = ctx.createLinearGradient(0, 0, W, 0);
                grad.addColorStop(0, '#d97757');
                grad.addColorStop(1, '#10b981');
                ctx.fillStyle = grad;
                ctx.fillRect(0, 0, W, 14);

                ctx.fillStyle = '#71717a';
                ctx.font = `700 18px ${sans}`;
                ctx.fillText('OFFICIAL PAYMENT RECEIPT', 96, 118);
                ctx.fillStyle = '#09090b';
                ctx.font = `700 44px ${sans}`;
                ctx.fillText(receipt.workspaceName || 'LSI Workspace', 96, 174);
                ctx.fillStyle = '#059669';
                ctx.font = `700 22px ${sans}`;
                ctx.textAlign = 'right';
                ctx.fillText('PAID', W - 96, 118);
                ctx.fillStyle = '#09090b';
                ctx.font = `700 48px ${sans}`;
                ctx.fillText(receipt.amountLabel || '₱0', W - 96, 176);
                ctx.textAlign = 'left';

                ctx.strokeStyle = '#e4e4e7';
                ctx.lineWidth = 2;
                ctx.beginPath();
                ctx.moveTo(96, 224);
                ctx.lineTo(W - 96, 224);
                ctx.stroke();

                const rows = [
                    ['Workspace', receipt.workspaceName || '—'],
                    ['Plan', receipt.planLabel || 'Workspace Seat Plan'],
                    ['Seats', receipt.seatsLabel || '—'],
                    ['Duration', receipt.cycleLabel || '—'],
                    ['Amount Paid', receipt.amountLabel || '—'],
                    ['Payment Method', receipt.provider || 'Polar'],
                    ['Status', 'Paid'],
                    ['Invoice Number', receipt.invoiceNumber || '—'],
                    ['Reference', receipt.reference || '—'],
                    ['Date (PHT)', receipt.paidAt || '—'],
                    ['Receipt Email', receipt.receiptEmail || '—'],
                ];

                let y = 304;
                rows.forEach(([label, val], idx) => {
                    if (idx % 2 === 0) {
                        ctx.fillStyle = '#f8fafc';
                        ctx.fillRect(96, y - 34, W - 192, 68);
                    }
                    ctx.fillStyle = '#64748b';
                    ctx.font = `500 20px ${sans}`;
                    ctx.fillText(label, 122, y + 7);
                    ctx.fillStyle = '#0f172a';
                    ctx.font = (label === 'Invoice Number' || label === 'Reference') ? `600 18px ${mono}` : `600 20px ${sans}`;
                    ctx.textAlign = 'right';
                    ctx.fillText(String(val), W - 122, y + 7);
                    ctx.textAlign = 'left';
                    y += 74;
                });

                const jpegUrl = canvas.toDataURL('image/jpeg', 0.92);
                const binStr = atob(jpegUrl.split(',')[1]);
                const imgBytes = new Uint8Array(binStr.length);
                for (let i = 0; i < binStr.length; i++) imgBytes[i] = binStr.charCodeAt(i);
                const enc = new TextEncoder();
                const chunks = [];
                const offsets = [0];
                let len = 0;
                const push = (s) => { const b = typeof s === 'string' ? enc.encode(s) : s; chunks.push(b); len += b.length; };
                push('%PDF-1.4\n%\xFF\xFF\xFF\xFF\n');
                const obj = (n, body) => { offsets[n] = len; push(`${n} 0 obj\n${body}\nendobj\n`); };
                obj(1, '<< /Type /Catalog /Pages 2 0 R >>');
                obj(2, '<< /Type /Pages /Kids [3 0 R] /Count 1 >>');
                obj(3, '<< /Type /Page /Parent 2 0 R /Resources << /XObject << /Im0 4 0 R >> >> /MediaBox [0 0 612 792] /Contents 5 0 R >>');
                offsets[4] = len;
                push(`4 0 obj\n<< /Type /XObject /Subtype /Image /Width ${W} /Height ${H} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length ${imgBytes.length} >>\nstream\n`);
                push(imgBytes);
                push('\nendstream\nendobj\n');
                const content = 'q 612 0 0 792 0 0 cm /Im0 Do Q';
                obj(5, `<< /Length ${content.length} >>\nstream\n${content}\nendstream`);
                const xrefPos = len;
                push('xref\n0 6\n0000000000 65535 f \n');
                for (let i = 1; i <= 5; i++) push(String(offsets[i]).padStart(10, '0') + ' 00000 n \n');
                push(`trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n${xrefPos}\n%%EOF`);
                const blob = new Blob(chunks, { type: 'application/pdf' });
                const url = URL.createObjectURL(blob);
                const a = document.createElement('a');
                const safeName = (receipt.invoiceNumber || receipt.reference || 'LSI-Receipt').replace(/[^a-zA-Z0-9_-]/g, '');
                a.href = url;
                a.download = `${safeName}.pdf`;
                document.body.appendChild(a);
                a.click();
                a.remove();
                setTimeout(() => URL.revokeObjectURL(url), 1000);
            };
        </script>
    @endonce
</x-filament-panels::page>
