<x-filament-panels::page>
    @php($summary = $this->getSalesSummary())
    @php($trend = $this->getDailyRevenueTrend(30))

    <div class="space-y-6">
        {{-- Revenue Overview Cards --}}
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-[#171717]">
                <p class="text-xs font-medium tracking-wide text-stone-500 uppercase dark:text-stone-400">
                    Total Sales (All Time)
                </p>
                <p class="mt-2 text-3xl font-bold tracking-tight text-stone-950 tabular-nums dark:text-white">
                    ₱{{ number_format($summary['totalSalesPhp']) }}
                </p>
                <p class="mt-1 text-xs text-stone-500 tabular-nums dark:text-stone-400">
                    {{ number_format($summary['totalCount']) }} verified transactions
                </p>
            </div>

            <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-[#171717]">
                <p class="text-xs font-medium tracking-wide text-stone-500 uppercase dark:text-stone-400">
                    Sales This Month
                </p>
                <p class="mt-2 text-3xl font-bold tracking-tight text-emerald-700 tabular-nums dark:text-emerald-400">
                    ₱{{ number_format($summary['thisMonthSalesPhp']) }}
                </p>
                <p class="mt-1 text-xs text-stone-500 dark:text-stone-400">
                    {{ now()->format('F Y') }}
                </p>
            </div>

            <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-[#171717]">
                <p class="text-xs font-medium tracking-wide text-stone-500 uppercase dark:text-stone-400">
                    Total Transactions
                </p>
                <p class="mt-2 text-3xl font-bold tracking-tight text-stone-950 tabular-nums dark:text-white">
                    {{ number_format($summary['totalCount']) }}
                </p>
                <p class="mt-1 text-xs text-stone-500 dark:text-stone-400">
                    Includes Stripe &amp; demo receipts
                </p>
            </div>

            <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-[#171717]">
                <p class="text-xs font-medium tracking-wide text-amber-700 uppercase dark:text-amber-300">
                    LSI Pro Unlocks
                </p>
                <p class="mt-2 text-2xl font-bold tracking-tight text-stone-950 tabular-nums dark:text-white">
                    ₱{{ number_format($summary['courseAccessPhp']) }}
                </p>
                <p class="mt-1 text-xs text-stone-500 tabular-nums dark:text-stone-400">
                    {{ number_format($summary['courseAccessCount']) }} learners unlocked
                </p>
            </div>

            <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-[#171717]">
                <p class="text-xs font-medium tracking-wide text-sky-700 uppercase dark:text-sky-300">
                    Certificate Releases
                </p>
                <p class="mt-2 text-2xl font-bold tracking-tight text-stone-950 tabular-nums dark:text-white">
                    ₱{{ number_format($summary['certificatePhp']) }}
                </p>
                <p class="mt-1 text-xs text-stone-500 tabular-nums dark:text-stone-400">
                    {{ number_format($summary['certificateCount']) }} certificates released
                </p>
            </div>

            <div class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-[#171717]">
                <p class="text-xs font-medium tracking-wide text-emerald-700 uppercase dark:text-emerald-300">
                    Workspace Seat Plans
                </p>
                <p class="mt-2 text-2xl font-bold tracking-tight text-stone-950 tabular-nums dark:text-white">
                    ₱{{ number_format($summary['workspaceSeatsPhp']) }}
                </p>
                <p class="mt-1 text-xs text-stone-500 tabular-nums dark:text-stone-400">
                    {{ number_format($summary['workspaceSeatsCount']) }} seat plan payments
                </p>
            </div>
        </div>

        {{-- 30-Day Revenue Trend --}}
        <div
            class="rounded-2xl border border-stone-200/80 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-[#171717]"
            data-testid="revenue-trend-chart"
        >
            <div class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <p class="text-xs font-medium tracking-wide text-stone-500 uppercase dark:text-stone-400">
                        30-Day Revenue Trend
                    </p>
                    <p class="mt-1 text-2xl font-bold tracking-tight text-stone-950 tabular-nums dark:text-white">
                        ₱{{ number_format($trend['periodTotalPhp']) }}
                    </p>
                </div>
                <p class="text-xs text-stone-500 tabular-nums dark:text-stone-400">
                    {{ number_format($trend['periodCount']) }} paid {{ \Illuminate\Support\Str::plural('transaction', $trend['periodCount']) }} &middot; Last 30 days (PHT)
                </p>
            </div>

            <div class="mt-5 flex h-36 items-end gap-1" role="img" aria-label="Daily revenue bar chart for the past 30 days">
                @foreach ($trend['days'] as $day)
                    <div
                        class="group relative flex h-full flex-1 items-end"
                        title="{{ $day['shortLabel'] }}: ₱{{ number_format($day['totalPhp']) }} ({{ $day['count'] }} {{ \Illuminate\Support\Str::plural('tx', $day['count']) }})"
                    >
                        @if ($day['heightPercent'] > 0)
                            <div
                                class="w-full rounded-t-md bg-emerald-500/85 transition-colors group-hover:bg-emerald-400 dark:bg-emerald-400/80"
                                style="height: {{ $day['heightPercent'] }}%;"
                            ></div>
                        @else
                            <div class="h-[2px] w-full rounded-full bg-stone-200/80 dark:bg-white/10"></div>
                        @endif
                    </div>
                @endforeach
            </div>

            <div class="mt-2 flex items-center justify-between text-[11px] text-stone-400 tabular-nums dark:text-stone-500">
                <span>{{ $trend['days'][0]['shortLabel'] ?? '' }}</span>
                <span>Peak: ₱{{ number_format($trend['maxDailyPhp']) }}</span>
                <span>{{ $trend['days'][count($trend['days']) - 1]['shortLabel'] ?? '' }}</span>
            </div>
        </div>

        {{-- Transactions Ledger --}}
        <div class="overflow-hidden rounded-2xl border border-stone-200/80 bg-white shadow-sm dark:border-white/10 dark:bg-[#171717]">
            {{ $this->table }}
        </div>
    </div>
</x-filament-panels::page>
