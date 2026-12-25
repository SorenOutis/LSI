@if (\App\Filament\Pages\AdminAiChat::canAccess() && ! request()->boolean('embed') && ! request()->routeIs('filament.admin.pages.ai-chat', 'filament.admin.pages.ai-assistant-app'))
    <button
        type="button"
        data-echo-copilot-trigger
        x-data="{ shortcut: /Mac|iPhone|iPad|iPod/i.test(navigator.platform || navigator.userAgent) ? '⌘J' : 'Ctrl J' }"
        @click="$dispatch('echo-copilot-toggle')"
        class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center gap-2 whitespace-nowrap rounded-full border border-zinc-200/90 bg-white/80 px-0 py-1.5 text-xs font-medium text-zinc-700 shadow-2xs transition hover:border-amber-500/40 hover:bg-amber-50/70 hover:text-zinc-950 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500/50 sm:h-auto sm:w-auto sm:px-3 dark:border-zinc-700/80 dark:bg-zinc-900/80 dark:text-zinc-200 dark:hover:border-amber-400/40 dark:hover:bg-amber-500/10 dark:hover:text-white"
        :title="'Open Echo AI Copilot (' + (shortcut === 'Ctrl J' ? 'Ctrl+J' : '⌘J') + ')'"
        aria-label="Open Echo AI Copilot"
    >
        <x-filament::icon icon="heroicon-o-sparkles" class="h-4 w-4 shrink-0 text-amber-500 sm:h-3.5 sm:w-3.5 dark:text-amber-400" />
        <span class="hidden sm:inline">Echo AI</span>
        <kbd class="hidden rounded bg-zinc-100 px-1.5 py-px font-mono text-[10px] text-zinc-500 sm:inline-block dark:bg-zinc-800 dark:text-zinc-400" x-text="shortcut">Ctrl J</kbd>
    </button>
@endif
