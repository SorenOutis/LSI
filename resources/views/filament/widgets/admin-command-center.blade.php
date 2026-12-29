<x-filament-widgets::widget class="admin-command-center-widget">
    <section class="admin-command-center">
        <div class="admin-command-center__content">
            <div class="admin-command-center__eyebrow">
                <span class="admin-command-center__status-dot"></span>
                Admin control center{{ $workspaceName ? ' · '.$workspaceName : '' }}
            </div>

            <h2 class="admin-command-center__title">
                Welcome back, {{ $adminName }}
            </h2>

            <p class="admin-command-center__description">
                {{ $activeSeason ? $activeSeason->name : 'No active season' }} is running with
                {{ number_format($totalStudents) }} students across {{ number_format($sectionsCount) }} sections.
            </p>

            @if ($streakLeaders->isNotEmpty())
                <div class="admin-command-center__streaks">
                    <span class="admin-command-center__streak-label">Streak leaders</span>
                    <div class="admin-command-center__streak-leaders">
                        @foreach ($streakLeaders as $leader)
                            <span class="admin-command-center__streak-badge">
                                {{ $leader['name'] }} — {{ $leader['streak'] }}d
                            </span>
                        @endforeach
                    </div>
                </div>
            @endif

            <div class="admin-command-center__actions">
                <a class="admin-command-center__primary-action" href="/admin/exam-submissions">
                    <x-filament::icon icon="heroicon-o-document-chart-bar" />
                    Review submissions
                </a>

                <a class="admin-command-center__secondary-action" href="/admin/exams">
                    <x-filament::icon icon="heroicon-o-plus-circle" />
                    Manage exams
                </a>

                @if (\App\Filament\Pages\AdminAiChat::canAccess())
                    <button
                        type="button"
                        data-dashboard-echo-trigger
                        x-data
                        @click="$dispatch('echo-copilot-open')"
                        class="admin-command-center__secondary-action cursor-pointer"
                    >
                        <x-filament::icon icon="heroicon-o-sparkles" />
                        Ask Echo AI
                    </button>
                @endif
            </div>
        </div>

        @if ($showQuickStart)
            <div
                x-data="{
                    dismissed: false,
                    copiedCode: false,
                    copiedLink: false,
                    storageKey: 'lsi_quickstart_dismissed_{{ $workspaceId ?? 'default' }}',
                    init() {
                        try {
                            this.dismissed = localStorage.getItem(this.storageKey) === '1';
                        } catch (e) {}
                    },
                    dismiss() {
                        this.dismissed = true;
                        try {
                            localStorage.setItem(this.storageKey, '1');
                        } catch (e) {}
                    },
                    async copyText(value, flag) {
                        if (!value) return;
                        try {
                            await navigator.clipboard.writeText(value);
                            this[flag] = true;
                            setTimeout(() => { this[flag] = false; }, 1800);
                        } catch (e) {}
                    }
                }"
                x-show="!dismissed"
                x-cloak
                data-testid="educator-quickstart-card"
                class="col-span-full mt-2 rounded-2xl border border-stone-200/80 bg-white/80 p-4 shadow-xs backdrop-blur-sm dark:border-white/10 dark:bg-white/[0.04]"
            >
                <div class="mb-3 flex items-center justify-between gap-2">
                    <div>
                        <p class="text-[11px] font-bold tracking-wider text-amber-700 uppercase dark:text-amber-300">
                            Quick Start
                        </p>
                        <h3 class="text-sm font-bold text-stone-950 dark:text-white">
                            Get your class live in 3 steps
                        </h3>
                    </div>
                    <button
                        type="button"
                        @click="dismiss()"
                        class="cursor-pointer rounded-full px-2.5 py-1 text-xs font-medium text-stone-500 transition hover:bg-stone-100 hover:text-stone-900 dark:text-stone-400 dark:hover:bg-white/10 dark:hover:text-white"
                    >
                        Dismiss
                    </button>
                </div>

                <div class="grid gap-3 md:grid-cols-3">
                    <div class="rounded-xl border border-stone-200/70 bg-stone-50/70 p-3 dark:border-white/10 dark:bg-white/[0.03]">
                        <div class="flex items-center gap-2 text-xs font-semibold text-stone-900 dark:text-white">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full text-[11px] font-bold {{ $hasStudents ? 'bg-emerald-500 text-white' : 'bg-stone-900 text-white dark:bg-white dark:text-stone-900' }}">
                                {{ $hasStudents ? '✓' : '1' }}
                            </span>
                            Share join code
                        </div>
                        @if ($formattedJoinCode)
                            <p class="mt-1.5 text-xs text-stone-500 dark:text-stone-400">
                                Section: <strong class="text-stone-800 dark:text-stone-200">{{ $firstSectionName }}</strong>
                            </p>
                            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                                <span class="rounded-lg bg-white px-2 py-1 font-mono text-xs font-bold tracking-wider text-stone-950 ring-1 ring-stone-200 dark:bg-stone-900 dark:text-white dark:ring-white/10">
                                    {{ $formattedJoinCode }}
                                </span>
                                <button
                                    type="button"
                                    @click="copyText(@js($formattedJoinCode), 'copiedCode')"
                                    class="cursor-pointer rounded-lg border border-stone-200 bg-white px-2 py-1 text-[11px] font-semibold text-stone-700 transition hover:bg-stone-100 dark:border-white/15 dark:bg-white/5 dark:text-stone-200"
                                >
                                    <span x-text="copiedCode ? 'Copied!' : 'Copy code'">Copy code</span>
                                </button>
                                @if ($joinShareUrl)
                                    <button
                                        type="button"
                                        @click="copyText(@js($joinShareUrl), 'copiedLink')"
                                        class="cursor-pointer rounded-lg bg-stone-900 px-2 py-1 text-[11px] font-semibold text-white transition hover:opacity-90 dark:bg-white dark:text-stone-900"
                                    >
                                        <span x-text="copiedLink ? 'Link copied!' : 'Copy link'">Copy link</span>
                                    </button>
                                @endif
                            </div>
                        @else
                            <a href="/admin/sections" class="mt-2 inline-flex text-xs font-semibold text-amber-700 hover:underline dark:text-amber-300">
                                Create a section &rarr;
                            </a>
                        @endif
                    </div>

                    <div class="rounded-xl border border-stone-200/70 bg-stone-50/70 p-3 dark:border-white/10 dark:bg-white/[0.03]">
                        <div class="flex items-center gap-2 text-xs font-semibold text-stone-900 dark:text-white">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full text-[11px] font-bold {{ $hasPublishedExam ? 'bg-emerald-500 text-white' : 'bg-stone-900 text-white dark:bg-white dark:text-stone-900' }}">
                                {{ $hasPublishedExam ? '✓' : '2' }}
                            </span>
                            Publish your first quiz
                        </div>
                        <p class="mt-1.5 text-xs text-stone-500 dark:text-stone-400">
                            Customize the starter diagnostic quiz and publish it to your class.
                        </p>
                        <a href="/admin/exams" class="mt-2 inline-flex text-xs font-semibold text-amber-700 hover:underline dark:text-amber-300">
                            Open Exams &rarr;
                        </a>
                    </div>

                    <div class="rounded-xl border border-stone-200/70 bg-stone-50/70 p-3 dark:border-white/10 dark:bg-white/[0.03]">
                        <div class="flex items-center gap-2 text-xs font-semibold text-stone-900 dark:text-white">
                            <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-stone-900 text-[11px] font-bold text-white dark:bg-white dark:text-stone-900">
                                3
                            </span>
                            Try Echo AI Copilot
                        </div>
                        <p class="mt-1.5 text-xs text-stone-500 dark:text-stone-400">
                            Draft exam questions, lesson outlines, or announcements in seconds.
                        </p>
                        @if (\App\Filament\Pages\AdminAiChat::canAccess())
                            <button
                                type="button"
                                @click="$dispatch('echo-copilot-open')"
                                class="mt-2 inline-flex cursor-pointer text-xs font-semibold text-amber-700 hover:underline dark:text-amber-300"
                            >
                                Ask Echo AI &rarr;
                            </button>
                        @endif
                    </div>
                </div>
            </div>
        @endif

        <div class="admin-command-center__metrics" aria-label="Admin dashboard summary">
            <div class="admin-command-center__metric">
                <span class="admin-command-center__metric-label">Active today</span>
                <strong>{{ number_format($activeToday) }}</strong>
            </div>

            <div class="admin-command-center__metric">
                <span class="admin-command-center__metric-label">New this week</span>
                <strong>+{{ number_format($newStudentsThisWeek) }}</strong>
            </div>

            <div class="admin-command-center__metric">
                <span class="admin-command-center__metric-label">Live exams</span>
                <strong>{{ number_format($liveExamsCount) }}</strong>
            </div>

            <div class="admin-command-center__metric">
                <span class="admin-command-center__metric-label">Today submissions</span>
                <strong>{{ number_format($submissionsToday) }}</strong>
            </div>

            <div class="admin-command-center__metric">
                <span class="admin-command-center__metric-label">Avg score (7d)</span>
                <strong>{{ $avgScore }}%</strong>
            </div>

            <div class="admin-command-center__metric">
                <span class="admin-command-center__metric-label">Total XP earned</span>
                <strong>{{ number_format($totalXpEarned) }}</strong>
            </div>
        </div>

        <div class="admin-command-center__queue">
            <div class="admin-command-center__queue-header">
                <span>Upcoming deadlines</span>
                <a href="/admin/assignments">View all</a>
            </div>

            @forelse ($upcomingAssignments as $assignment)
                @php
                    $dueDate = $assignment->due_date ? \Illuminate\Support\Carbon::parse($assignment->due_date) : null;
                    $isUrgent = $dueDate && $dueDate->diffInHours(now()) <= 24;
                @endphp

                <div class="admin-command-center__deadline @if ($isUrgent) admin-command-center__deadline--urgent @endif">
                    <span>{{ $assignment->title }}</span>
                    <time>{{ $dueDate?->format('M d, g:i A') ?? 'No deadline' }}</time>
                </div>
            @empty
                <div class="admin-command-center__empty">
                    No upcoming assignment deadlines.
                </div>
            @endforelse
        </div>
    </section>
</x-filament-widgets::widget>
