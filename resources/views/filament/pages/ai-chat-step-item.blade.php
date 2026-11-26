<div class="echo-trace-step flex items-stretch gap-3">
    {{-- Left 16px semantic icon + stretchy 1px vertical stem --}}
    <div class="flex w-4 shrink-0 flex-col items-center">
        <div
            class="flex h-5 w-4 shrink-0 items-center justify-center"
            :class="step.status === 'failed'
                ? 'text-red-500 dark:text-red-400'
                : (step.status === 'running' ? 'text-zinc-700 dark:text-zinc-200' : 'text-zinc-500 dark:text-zinc-400')"
        >
            {{-- file-text --}}
            <template x-if="(step.icon || 'file-text') === 'file-text'">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z" />
                    <path d="M14 2v4a2 2 0 0 0 2 2h4" />
                    <path d="M10 9H8" />
                    <path d="M16 13H8" />
                    <path d="M16 17H8" />
                </svg>
            </template>

            {{-- image --}}
            <template x-if="step.icon === 'image'">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <rect width="18" height="18" x="3" y="3" rx="2" ry="2" />
                    <circle cx="9" cy="9" r="2" />
                    <path d="m21 15-3.086-3.086a2 2 0 0 0-2.828 0L6 21" />
                </svg>
            </template>

            {{-- pen --}}
            <template x-if="step.icon === 'pen'">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 20h9" />
                    <path d="M16.376 3.622a1 1 0 0 1 3.002 3.002L7.368 18.635a2 2 0 0 1-.855.506l-2.872.838a.5.5 0 0 1-.62-.62l.838-2.872a2 2 0 0 1 .506-.854z" />
                </svg>
            </template>

            {{-- users --}}
            <template x-if="step.icon === 'users'">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
                    <circle cx="9" cy="7" r="4" />
                    <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
                    <path d="M16 3.13a4 4 0 0 1 0 7.75" />
                </svg>
            </template>

            {{-- globe --}}
            <template x-if="step.icon === 'globe'">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="12" r="10" />
                    <path d="M12 2a14.5 14.5 0 0 0 0 20 14.5 14.5 0 0 0 0-20" />
                    <path d="M2 12h20" />
                </svg>
            </template>

            {{-- calendar --}}
            <template x-if="step.icon === 'calendar'">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M8 2v4" />
                    <path d="M16 2v4" />
                    <rect width="18" height="18" x="3" y="4" rx="2" />
                    <path d="M3 10h18" />
                </svg>
            </template>

            {{-- trophy --}}
            <template x-if="step.icon === 'trophy'">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6" />
                    <path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18" />
                    <path d="M4 22h16" />
                    <path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22" />
                    <path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22" />
                    <path d="M18 2H6v7a6 6 0 0 0 12 0V2Z" />
                </svg>
            </template>

            {{-- book --}}
            <template x-if="step.icon === 'book'">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 7v14" />
                    <path d="M3 18a1 1 0 0 1-1-1V4a1 1 0 0 1 1-1h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5a1 1 0 0 1 1 1v13a1 1 0 0 1-1 1h-6a3 3 0 0 0-3 3 3 3 0 0 0-3-3z" />
                </svg>
            </template>

            {{-- chart --}}
            <template x-if="step.icon === 'chart'">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 3v16a2 2 0 0 0 2 2h16" />
                    <path d="M18 17V9" />
                    <path d="M13 17V5" />
                    <path d="M8 17v-3" />
                </svg>
            </template>

            {{-- shield --}}
            <template x-if="step.icon === 'shield'">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z" />
                    <path d="m9 12 2 2 4-4" />
                </svg>
            </template>

            {{-- megaphone --}}
            <template x-if="step.icon === 'megaphone'">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="m3 11 18-5v12L3 14v-3z" />
                    <path d="M11.6 16.8a3 3 0 1 1-5.8-1.6" />
                </svg>
            </template>

            {{-- sparkles --}}
            <template x-if="step.icon === 'sparkles'">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z" />
                    <path d="M20 3v4" />
                    <path d="M22 5h-4" />
                </svg>
            </template>
        </div>

        <div
            x-show="sIdx < traceSteps(msg).length - 1 || Boolean(msg.thinking)"
            class="my-1 w-px flex-1 bg-zinc-200 dark:bg-zinc-800"
        ></div>
    </div>

    {{-- Right step label + optional inline entity/bot micro-pills --}}
    <div
        class="min-w-0 flex-1"
        :class="(sIdx < traceSteps(msg).length - 1 || Boolean(msg.thinking)) ? 'pb-3' : 'pb-0.5'"
    >
        <div class="flex flex-wrap items-center gap-2">
            <span
                class="text-[13.5px] leading-snug"
                :class="step.status === 'running'
                    ? 'echo-step-active font-medium text-zinc-800 dark:text-zinc-100'
                    : (step.status === 'failed' ? 'text-red-600 dark:text-red-400' : 'text-zinc-600 dark:text-zinc-400')"
                x-text="step.label"
            ></span>

            <template x-if="step.badge">
                <span
                    class="rounded-full border border-amber-500/25 bg-amber-500/10 px-2 py-0.5 text-[10px] font-medium text-amber-700 dark:text-amber-300"
                    x-text="step.badge"
                ></span>
            </template>
        </div>

        <template x-if="step.pills && step.pills.length > 0">
            <div class="mt-2 flex flex-wrap items-center gap-1.5">
                <template x-for="(pill, pIdx) in step.pills" :key="pIdx">
                    <div class="inline-flex">
                        <template x-if="pillHref(pill)">
                            <a
                                :href="pillHref(pill)"
                                target="_top"
                                class="inline-flex items-center gap-1.5 rounded-full border border-zinc-200/90 bg-white px-2.5 py-0.5 text-[11px] font-medium text-zinc-800 shadow-2xs transition hover:border-amber-500/45 hover:bg-amber-50/50 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:border-amber-400/40 dark:hover:bg-amber-500/10"
                            >
                                <span
                                    class="h-1.5 w-1.5 shrink-0 rounded-full"
                                    :class="{
                                        'bg-violet-500': pill.dot === 'violet',
                                        'bg-slate-600 dark:bg-slate-400': pill.dot === 'slate',
                                        'bg-emerald-500': pill.dot === 'emerald',
                                        'bg-amber-500': pill.dot === 'amber',
                                        'bg-blue-500': pill.dot === 'blue',
                                    }"
                                ></span>
                                <span x-show="pill.code" class="text-[10px] font-semibold tracking-wide text-zinc-500 dark:text-zinc-400" x-text="pill.code"></span>
                                <span class="max-w-[190px] truncate" x-text="pill.label"></span>
                                <span x-show="pill.tag" class="font-normal text-zinc-400 dark:text-zinc-500" x-text="pill.tag"></span>
                            </a>
                        </template>
                        <template x-if="!pillHref(pill)">
                            <span class="inline-flex items-center gap-1.5 rounded-full border border-zinc-200/90 bg-white px-2.5 py-0.5 text-[11px] font-medium text-zinc-800 shadow-2xs dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200">
                                <span
                                    class="h-1.5 w-1.5 shrink-0 rounded-full"
                                    :class="{
                                        'bg-violet-500': pill.dot === 'violet',
                                        'bg-slate-600 dark:bg-slate-400': pill.dot === 'slate',
                                        'bg-emerald-500': pill.dot === 'emerald',
                                        'bg-amber-500': pill.dot === 'amber',
                                        'bg-blue-500': pill.dot === 'blue',
                                    }"
                                ></span>
                                <span x-show="pill.code" class="text-[10px] font-semibold tracking-wide text-zinc-500 dark:text-zinc-400" x-text="pill.code"></span>
                                <span class="max-w-[190px] truncate" x-text="pill.label"></span>
                                <span x-show="pill.tag" class="font-normal text-zinc-400 dark:text-zinc-500" x-text="pill.tag"></span>
                            </span>
                        </template>
                    </div>
                </template>
            </div>
        </template>
    </div>
</div>
