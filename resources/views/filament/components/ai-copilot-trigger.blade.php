@if (\App\Filament\Pages\AdminAiChat::canAccess() && ! request()->boolean('embed') && ! request()->routeIs('filament.admin.pages.ai-chat', 'filament.admin.pages.ai-assistant-app'))
    <button
        type="button"
        data-echo-copilot-trigger
        x-data
        @click="$dispatch('echo-copilot-toggle')"
        class="inline-flex cursor-pointer items-center gap-2 rounded-full border border-zinc-200/90 bg-white/80 px-3 py-1.5 text-xs font-medium text-zinc-700 shadow-2xs transition hover:border-amber-500/40 hover:bg-amber-50/70 hover:text-zinc-950 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500/50 dark:border-zinc-700/80 dark:bg-zinc-900/80 dark:text-zinc-200 dark:hover:border-amber-400/40 dark:hover:bg-amber-500/10 dark:hover:text-white"
        title="Open Echo AI Copilot (Ctrl+J / Cmd+J)"
        aria-label="Open Echo AI Copilot"
    >
        <span class="relative flex h-2 w-2">
            <span class="relative inline-flex h-2 w-2 rounded-full bg-emerald-500"></span>
        </span>
        <x-filament::icon icon="heroicon-o-sparkles" class="h-3.5 w-3.5 text-amber-500 dark:text-amber-400" />
        <span>Echo AI</span>
        <kbd class="hidden rounded bg-zinc-100 px-1.5 py-px font-mono text-[10px] text-zinc-400 sm:inline-block dark:bg-zinc-800 dark:text-zinc-500">⌘J</kbd>
    </button>
@endif
