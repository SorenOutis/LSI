<x-filament-panels::page>
    @php($summary = $this->getSalesSummary())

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

        {{-- Transactions Ledger --}}
        <div class="overflow-hidden rounded-2xl border border-stone-200/80 bg-white shadow-sm dark:border-white/10 dark:bg-[#171717]">
            {{ $this->table }}
        </div>
    </div>
</x-filament-panels::page>
