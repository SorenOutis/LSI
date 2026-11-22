@props([
    'options' => [],
    'selected' => null,
    'onSelect' => '',
    'placeholder' => 'Select...',
    'searchable' => false,
    'searchPlaceholder' => 'Search...',
    'minWidth' => 220,
    'buttonClass' => '',
])

@php
    $normalizedOptions = [];
    foreach ($options as $optKey => $optLabel) {
        $normalizedOptions[(string) $optKey] = (string) $optLabel;
    }

    $selectedKey = $selected !== null ? (string) $selected : '';
    $selectedLabel = $normalizedOptions[$selectedKey] ?? $placeholder;
@endphp

<div
    x-data="{
        open: false,
        q: '',
        top: 0,
        left: 0,
        menuWidth: {{ (int) $minWidth }},
        toggle() {
            if (this.open) {
                this.open = false;
                return;
            }
            const rect = this.$refs.trigger.getBoundingClientRect();
            const width = Math.min(Math.max(rect.width, {{ (int) $minWidth }}), window.innerWidth - 16);
            const spaceBelow = window.innerHeight - rect.bottom;
            this.menuWidth = width;
            this.left = Math.max(8, Math.min(rect.left, window.innerWidth - width - 8));
            this.top = spaceBelow < 260 ? Math.max(8, rect.top - 252) : rect.bottom + 6;
            this.q = '';
            this.open = true;
            this.$nextTick(() => this.$refs.search?.focus());
        },
        choose(value) {
            this.open = false;
            {{ $onSelect }}
        },
    }"
    x-on:keydown.escape.window="open = false"
    x-on:scroll.window="open = false"
    {{ $attributes->class(['relative']) }}
>
    <button
        x-ref="trigger"
        type="button"
        x-on:click="toggle()"
        class="flex w-full items-center justify-between gap-2 rounded-lg border border-gray-300 bg-white px-3 py-2 text-left text-xs font-medium text-gray-900 shadow-sm transition hover:border-amber-500/60 dark:border-white/15 dark:bg-gray-800 dark:text-white dark:hover:border-amber-500/60 {{ $buttonClass }}"
        aria-haspopup="listbox"
        :aria-expanded="open"
    >
        <span class="truncate">{{ $selectedLabel }}</span>
        <x-filament::icon
            icon="heroicon-m-chevron-down"
            class="h-3.5 w-3.5 shrink-0 text-gray-400 transition"
            ::class="open ? 'rotate-180' : ''"
        />
    </button>

    <template x-teleport="body">
        <div
            x-show="open"
            x-cloak
            x-on:click.outside="if (! $refs.trigger.contains($event.target)) open = false"
            :style="`position: fixed; top: ${top}px; left: ${left}px; width: ${menuWidth}px;`"
            class="z-50 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-2xl dark:border-white/10 dark:bg-gray-900"
        >
            @if ($searchable)
                <div class="border-b border-gray-200 p-2 dark:border-white/10">
                    <div class="flex items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-2.5 py-1.5 dark:border-white/10 dark:bg-white/5">
                        <x-filament::icon icon="heroicon-m-magnifying-glass" class="h-3.5 w-3.5 shrink-0 text-gray-400" />
                        <input
                            x-ref="search"
                            type="search"
                            x-model="q"
                            placeholder="{{ $searchPlaceholder }}"
                            style="background-color: transparent;"
                            class="w-full border-0 !bg-transparent p-0 text-xs text-gray-900 placeholder:text-gray-400 focus:outline-none focus:ring-0 dark:text-white dark:placeholder:text-gray-500"
                        />
                    </div>
                </div>
            @endif

            <div class="max-h-60 overflow-y-auto py-1">
                @forelse ($normalizedOptions as $optKey => $optLabel)
                    <button
                        type="button"
                        @if ($searchable)
                            x-show="! q.trim() || {{ Illuminate\Support\Js::from(mb_strtolower($optLabel)) }}.includes(q.trim().toLowerCase())"
                        @endif
                        x-on:click="choose({{ Illuminate\Support\Js::from($optKey) }})"
                        class="flex w-full items-center justify-between gap-2 px-3.5 py-2 text-left text-xs transition hover:bg-gray-100 dark:hover:bg-white/5 {{ $selectedKey === $optKey ? 'bg-amber-500/10 font-semibold text-amber-700 dark:text-amber-300' : 'font-medium text-gray-700 dark:text-gray-200' }}"
                    >
                        <span class="truncate">{{ $optLabel }}</span>
                        @if ($selectedKey === $optKey)
                            <x-filament::icon icon="heroicon-m-check" class="h-4 w-4 shrink-0 text-amber-500" />
                        @endif
                    </button>
                @empty
                    <p class="px-3.5 py-2.5 text-center text-xs text-gray-500 dark:text-gray-400">No options available</p>
                @endforelse
            </div>
        </div>
    </template>
</div>
