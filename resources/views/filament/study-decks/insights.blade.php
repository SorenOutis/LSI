<x-filament-panels::page>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Learners</p>
            <p class="mt-1 text-2xl font-bold text-gray-950 dark:text-white">{{ $analytics['learners'] }}</p>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Students with a card state in this deck</p>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Reviews</p>
            <p class="mt-1 text-2xl font-bold text-gray-950 dark:text-white">{{ number_format($analytics['reviews']) }}</p>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $analytics['reviewed_cards'] }} distinct cards reviewed</p>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Again rate</p>
            <p class="mt-1 text-2xl font-bold text-gray-950 dark:text-white">{{ $analytics['again_rate'] }}%</p>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">Ratings that asked to see the card again</p>
        </div>
        <div class="rounded-xl border border-gray-200 bg-white p-4 shadow-sm dark:border-white/10 dark:bg-gray-900">
            <p class="text-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Completion</p>
            <p class="mt-1 text-2xl font-bold text-gray-950 dark:text-white">{{ $analytics['completion_rate'] }}%</p>
            <p class="mt-1 text-xs text-gray-500 dark:text-gray-400">{{ $analytics['completed_sessions'] }} completed · {{ $analytics['abandoned_sessions'] }} ended early</p>
        </div>
    </div>

    <div class="mt-4 grid gap-4 xl:grid-cols-[2fr_1fr]">
        <x-filament::section heading="Reviews in the last 14 days" description="A quick read on whether the deck is being used between assessments.">
            <div class="flex h-40 items-end gap-1.5">
                @foreach ($analytics['activity'] as $day)
                    <div class="flex min-w-0 flex-1 flex-col items-center justify-end gap-1" title="{{ $day['count'] }} reviews on {{ $day['label'] }}">
                        <span class="text-[10px] font-semibold text-gray-500 dark:text-gray-400">{{ $day['count'] }}</span>
                        <div class="flex h-28 w-full items-end overflow-hidden rounded bg-gray-100 dark:bg-white/5">
                            <div class="w-full rounded bg-primary-500" style="height: {{ $day['height'] }}%"></div>
                        </div>
                        <span class="w-full truncate text-center text-[10px] text-gray-500 dark:text-gray-400">{{ $day['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </x-filament::section>

        <x-filament::section heading="Session health">
            <dl class="space-y-3 text-sm">
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-gray-500 dark:text-gray-400">Completed</dt>
                    <dd class="font-semibold text-gray-950 dark:text-white">{{ $analytics['completed_sessions'] }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-gray-500 dark:text-gray-400">Abandoned or expired</dt>
                    <dd class="font-semibold text-gray-950 dark:text-white">{{ $analytics['abandoned_sessions'] }}</dd>
                </div>
                <div class="flex items-center justify-between gap-3">
                    <dt class="text-gray-500 dark:text-gray-400">Active now</dt>
                    <dd class="font-semibold text-gray-950 dark:text-white">{{ $analytics['active_sessions'] }}</dd>
                </div>
            </dl>
            <p class="mt-4 text-xs text-gray-500 dark:text-gray-400">
                Completion counts review sessions that reached the end. Practice attempts are excluded.
            </p>
        </x-filament::section>
    </div>

    <div class="mt-4">
        <x-filament::section heading="Cards students miss most" description="Ranked by Again ratings and lapses first so trouble spots surface immediately.">
            @if ($analytics['cards'] === [])
                <p class="text-sm text-gray-500 dark:text-gray-400">No cards yet.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[32rem] text-left text-sm">
                        <thead>
                            <tr class="border-b border-gray-200 text-xs uppercase tracking-wide text-gray-500 dark:border-white/10 dark:text-gray-400">
                                <th class="py-2 pr-3 font-semibold">Prompt</th>
                                <th class="px-3 py-2 font-semibold">Type</th>
                                <th class="px-3 py-2 text-right font-semibold">Reviews</th>
                                <th class="px-3 py-2 text-right font-semibold">Again</th>
                                <th class="py-2 pl-3 text-right font-semibold">Lapses</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($analytics['cards'] as $card)
                                <tr class="border-b border-gray-100 last:border-0 dark:border-white/5">
                                    <td class="max-w-md py-2 pr-3 text-gray-950 dark:text-white">
                                        <span class="line-clamp-2">{{ $card['prompt'] }}</span>
                                    </td>
                                    <td class="px-3 py-2 text-gray-500 dark:text-gray-400">{{ $card['type'] }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums text-gray-950 dark:text-white">{{ $card['reviews'] }}</td>
                                    <td class="px-3 py-2 text-right tabular-nums text-gray-950 dark:text-white">{{ $card['again'] }}</td>
                                    <td class="py-2 pl-3 text-right tabular-nums text-gray-950 dark:text-white">{{ $card['lapses'] }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </x-filament::section>
    </div>
</x-filament-panels::page>
