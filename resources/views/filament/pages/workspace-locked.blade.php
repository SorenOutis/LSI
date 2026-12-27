<x-filament-panels::page>
    <div
        class="mx-auto max-w-3xl rounded-3xl border border-stone-200/80 bg-white p-6 shadow-sm dark:border-white/10 dark:bg-[#171717] sm:p-8"
        data-testid="workspace-locked-page"
    >
        <div class="flex flex-col items-center text-center">
            <span class="flex h-14 w-14 items-center justify-center rounded-full bg-rose-500/12 text-rose-600 ring-8 ring-rose-500/6 dark:text-rose-400">
                <x-heroicon-m-lock-closed class="h-7 w-7" />
            </span>

            <span class="mt-4 inline-flex items-center rounded-full bg-rose-500/12 px-3 py-0.5 text-[11px] font-bold tracking-wider text-rose-700 uppercase dark:bg-rose-400/15 dark:text-rose-300">
                {{ $statusLabel }}
            </span>

            <h2 class="mt-2.5 text-2xl font-bold tracking-tight text-stone-950 dark:text-white">
                {{ $workspaceName }} is paused
            </h2>
            <p class="mt-2 max-w-md text-sm leading-relaxed text-stone-600 dark:text-stone-400">
                {{ $reasonLabel }}
            </p>
            <p class="mt-1.5 text-xs text-stone-500 dark:text-stone-400">
                All courses, exams, sections, and student grades are safely preserved for 30 days after locking so you can export or reactivate at any time.
                <a href="{{ url('/terms#trial-and-retention') }}" target="_blank" rel="noopener" class="font-medium underline underline-offset-2 hover:text-stone-900 dark:hover:text-white">Data retention policy</a>
            </p>
        </div>

        @if (! $isManuallyLocked)
            <div class="mt-7 space-y-4">
                <div class="rounded-2xl border border-stone-200/80 bg-white p-4 dark:border-white/10 dark:bg-white/[0.02]">
                    <div class="flex items-center justify-between text-xs">
                        <span class="font-bold text-stone-950 tabular-nums dark:text-white">
                            {{ $selectedSummary['label'] }}
                        </span>
                        @if ($selectedSummary['badge'])
                            <span class="rounded-full bg-emerald-500/12 px-2 py-0.5 text-[10px] font-bold text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300">
                                {{ $selectedSummary['badge'] }}
                            </span>
                        @endif
                    </div>
                    <input
                        type="range"
                        min="1"
                        max="12"
                        step="1"
                        wire:model.live="selectedMonths"
                        aria-label="Choose number of months"
                        class="mt-3 h-2 w-full cursor-pointer appearance-none rounded-full bg-stone-200 accent-stone-950 dark:bg-white/15 dark:accent-white"
                    />
                    <div class="mt-1.5 flex justify-between text-[10px] text-stone-400 tabular-nums">
                        <span>1m</span>
                        <span>3m</span>
                        <span>6m</span>
                        <span>9m</span>
                        <span>12m</span>
                    </div>
                </div>

                <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                    @foreach ($durationOptions as $option)
                        @php($isSelected = $selectedSummary['months'] === $option['months'])
                        <button
                            type="button"
                            wire:click="selectMonths({{ $option['months'] }})"
                            class="flex cursor-pointer flex-col items-start rounded-2xl border p-3.5 text-left transition {{ $isSelected ? 'border-stone-950 bg-stone-50 ring-2 ring-stone-950/10 dark:border-white dark:bg-white/10 dark:ring-white/15' : 'border-stone-200 bg-white hover:border-stone-400 dark:border-white/10 dark:bg-white/[0.02]' }}"
                        >
                            <span class="text-sm font-bold text-stone-950 dark:text-white">{{ $option['label'] }}</span>
                            @if ($option['badge'])
                                <span class="mt-1 rounded-full bg-emerald-500/12 px-2 py-0.5 text-[10px] font-bold text-emerald-700 dark:bg-emerald-400/15 dark:text-emerald-300">
                                    {{ $option['badge'] }}
                                </span>
                            @endif
                            <span class="mt-2 text-xs font-semibold tabular-nums text-stone-700 dark:text-stone-300">
                                ₱{{ number_format($option['totalPhp']) }}
                            </span>
                        </button>
                    @endforeach
                </div>

                <div class="rounded-2xl border border-stone-200/80 bg-stone-50/75 p-4 dark:border-white/10 dark:bg-white/[0.03]">
                    <div class="flex items-baseline justify-between gap-4">
                        <span class="text-xs text-stone-500 dark:text-stone-400">
                            {{ $seatCount }} {{ \Illuminate\Support\Str::plural('seat', $seatCount) }} &middot; {{ $selectedSummary['label'] }}
                            @if ($selectedSummary['savingsPhp'] > 0)
                                &middot; Save ₱{{ number_format($selectedSummary['savingsPhp']) }}
                            @endif
                        </span>
                        <span class="text-2xl font-bold tracking-tight text-stone-950 tabular-nums dark:text-white">
                            ₱{{ number_format($selectedSummary['totalPhp']) }}
                        </span>
                    </div>

                    <button
                        type="button"
                        wire:click="activatePlan"
                        wire:loading.attr="disabled"
                        data-testid="workspace-locked-pay-btn"
                        class="mt-4 inline-flex min-h-11 w-full cursor-pointer items-center justify-center gap-2 rounded-full bg-stone-950 px-5 text-sm font-semibold text-white transition hover:opacity-90 disabled:opacity-60 dark:bg-white dark:text-stone-950"
                    >
                        <x-heroicon-m-credit-card class="h-4.5 w-4.5" />
                        <span>
                            {{ $stripeConfigured ? 'Pay ₱'.number_format($selectedSummary['totalPhp']).' via Stripe to Unlock' : 'Activate Plan (₱'.number_format($selectedSummary['totalPhp']).')' }}
                        </span>
                    </button>
                </div>
            </div>
        @endif

        <div class="mt-5 flex flex-col items-center justify-center gap-3 sm:flex-row">
            <button
                type="button"
                wire:click="exportGradesCsv"
                data-testid="workspace-locked-export-csv"
                class="inline-flex min-h-10 cursor-pointer items-center justify-center gap-2 rounded-full border border-stone-300 bg-white px-4 text-xs font-semibold text-stone-700 transition hover:bg-stone-50 dark:border-white/15 dark:bg-white/5 dark:text-stone-200 dark:hover:bg-white/10"
            >
                <x-heroicon-m-arrow-down-tray class="h-4 w-4" />
                Export Gradebook CSV
            </button>
        </div>
    </div>
</x-filament-panels::page>
