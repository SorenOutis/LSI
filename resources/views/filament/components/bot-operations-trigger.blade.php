@if (\App\Filament\Resources\PlatformAiBots\PlatformAiBotResource::canAccess() && ! request()->boolean('embed'))
    <a
        href="{{ \App\Filament\Resources\PlatformAiBots\PlatformAiBotResource::getUrl('operations') }}"
        wire:navigate
        data-bot-operations-trigger
        title="Open Bot Operations"
        aria-label="Open Bot Operations"
        x-data="{ active: window.location.pathname.endsWith('/platform-ai-bots/operations') }"
        x-on:livewire:navigated.window="active = window.location.pathname.endsWith('/platform-ai-bots/operations')"
        :class="active
            ? 'border-amber-500/60 bg-amber-50/80 text-zinc-950 dark:border-amber-400/50 dark:bg-amber-500/15 dark:text-white'
            : 'border-zinc-200/90 bg-white/80 text-zinc-700 hover:border-amber-500/40 hover:bg-amber-50/70 hover:text-zinc-950 dark:border-zinc-700/80 dark:bg-zinc-900/80 dark:text-zinc-200 dark:hover:border-amber-400/40 dark:hover:bg-amber-500/10 dark:hover:text-white'"
        class="inline-flex h-9 w-9 shrink-0 cursor-pointer items-center justify-center gap-2 whitespace-nowrap rounded-full border px-0 py-1.5 text-xs font-medium shadow-2xs transition focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500/50 sm:h-auto sm:w-auto sm:px-3"
    >
        <x-filament::icon icon="heroicon-o-signal" class="h-4 w-4 shrink-0 text-amber-500 sm:h-3.5 sm:w-3.5 dark:text-amber-400" />
        <span class="hidden sm:inline">Bot Operations</span>
    </a>
@endif
