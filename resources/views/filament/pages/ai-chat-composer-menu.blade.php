{{-- Slash Commands (/) and Workspace @Mentions Autocomplete Menu --}}
<div
    x-show="composerMenuOpen && composerMenuItems.length > 0"
    x-cloak
    data-ai-composer-menu
    class="absolute inset-x-0 bottom-full z-40 mb-2 overflow-hidden rounded-2xl border border-zinc-200/90 bg-white p-1.5 text-left shadow-xl dark:border-zinc-800 dark:bg-zinc-900"
    role="listbox"
>
    <div class="flex items-center justify-between gap-2 px-2.5 py-1 text-[10px] font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">
        <span class="whitespace-nowrap" x-text="composerMenuMode === 'slash' ? 'Slash commands' : 'Workspace @@mentions'"></span>
        <span class="shrink-0 whitespace-nowrap">Enter to insert · Esc to close</span>
    </div>
    <div class="max-h-56 space-y-0.5 overflow-y-auto" :style="'max-height: ' + composerMenuMaxHeight + 'px'">
        <template x-for="(item, mIdx) in composerMenuItems" :key="(item.key || item.type + '_' + item.id) + '_' + mIdx">
            <button
                type="button"
                @mousedown.prevent="selectComposerMenuItem(item)"
                class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-xl px-2.5 py-1.5 text-left text-xs transition"
                :class="mIdx === composerMenuIndex
                    ? 'bg-amber-500/12 text-zinc-950 dark:bg-amber-400/15 dark:text-white'
                    : 'text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800/80'"
            >
                <div class="flex min-w-0 items-center gap-2">
                    <span
                        class="shrink-0 rounded-md px-1.5 py-0.5 font-mono text-[10px] font-semibold"
                        :class="composerMenuMode === 'slash'
                            ? 'bg-amber-500/15 text-amber-700 dark:bg-amber-400/15 dark:text-amber-300'
                            : 'bg-zinc-200/80 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300'"
                        x-text="composerMenuMode === 'slash' ? item.command : ('@' + (item.subtitle || item.type))"
                    ></span>
                    <span class="truncate font-medium" x-text="item.label"></span>
                </div>
                <span class="hidden shrink-0 truncate text-[11px] text-zinc-400 sm:inline dark:text-zinc-500" x-text="item.description || ''"></span>
            </button>
        </template>
    </div>
</div>
