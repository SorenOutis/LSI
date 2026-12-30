@php
    $embedded = request()->boolean('embed');
@endphp

<div
    x-data="adminAiChat({
        csrfToken: '{{ csrf_token() }}',
        provider: '{{ $provider }}',
        providerLabel: '{{ $providerLabel }}',
        modelName: '{{ $modelName }}',
        availableModels: {{ Js::from($availableModels ?? []) }},
        isSuperAdmin: {{ Js::from($isSuperAdmin ?? false) }},
        pdfDocumentsEnabled: {{ Js::from($pdfDocumentsEnabled ?? false) }},
        userPreferences: {{ Js::from($userPreferences ?? ['responseStyle' => 'balanced', 'customInstructions' => '']) }},
        workspaceEntities: {{ Js::from($workspaceEntities ?? []) }},
        aiSettingsUrl: {{ Js::from($aiBotsSettingsUrl) }},
        workspace: {{ Js::from($workspace) }},
        adminUser: {{ Js::from($adminUser) }},
        initialSessions: {{ Js::from($initialSessions) }},
        initialActiveSession: {{ Js::from($initialActiveSession) }},
        initialMessages: {{ Js::from($initialMessages ?? null) }},
        botPicker: {{ Js::from($botPicker) }},
        workspaceStats: {{ Js::from($workspaceStats) }},
        workspaceSections: {{ Js::from($workspaceSections ?? []) }},
        workspaceStudents: {{ Js::from($workspaceStudents ?? []) }},
    })"
    class="relative flex h-dvh w-full overflow-hidden bg-[#fafafa] text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100"
    data-ai-chat
    @if ($embedded) data-ai-chat-embed @endif
>
        <div class="sr-only" aria-live="polite" x-text="isStreaming ? 'Echo is responding' : (aiActions.some(a => a.status === 'pending') ? 'An action is waiting for your approval.' : '')"></div>

        @if (! $embedded)
        {{-- Left Sidebar: Quiet Editorial History Rail ------------------------ --}}
        <aside
            data-ai-chat-sidebar
            :class="sidebarOpen ? 'w-68 translate-x-0' : 'w-0 -translate-x-full md:w-0 md:translate-x-0'"
            class="absolute inset-y-0 start-0 z-40 flex flex-col border-r border-zinc-200/70 bg-[#f4f4f5]/85 backdrop-blur-sm transition-all duration-200 ease-in-out md:static md:z-auto dark:border-zinc-800/70 dark:bg-[#111113]"
            style="min-width: 0;"
        >
            <div x-show="sidebarOpen" class="flex h-full flex-col p-3" style="width: 17rem;">
                {{-- Sidebar Header & New Chat button --}}
                <div class="mb-2 flex items-center justify-between gap-1.5">
                    <button
                        type="button"
                        @click="newChat()"
                        class="flex flex-1 cursor-pointer items-center justify-between rounded-xl px-2.5 py-2 text-xs font-medium text-zinc-700 transition hover:bg-zinc-200/65 hover:text-zinc-950 dark:text-zinc-300 dark:hover:bg-zinc-800/75 dark:hover:text-white"
                    >
                        <span class="flex items-center gap-2">
                            <svg class="h-3.5 w-3.5 text-zinc-500 dark:text-zinc-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4" />
                            </svg>
                            <span>New Chat</span>
                        </span>
                        <span class="rounded-md bg-zinc-200/70 px-1.5 py-0.5 text-[10px] font-mono text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400">+</span>
                    </button>

                    <button
                        type="button"
                        @click="sidebarOpen = false"
                        class="rounded-lg p-1.5 text-zinc-400 hover:bg-zinc-200/60 hover:text-zinc-700 md:hidden dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                        title="Close sidebar" aria-label="Close sidebar"
                    >
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {{-- Bot picker (unboxed admin teammate selector) --}}
                @if ($botsDisabled ?? false)
                    <div class="mb-2.5 rounded-xl bg-amber-500/10 p-2.5 text-xs text-amber-900 dark:text-amber-200" role="alert">
                        <p class="font-semibold">AI bots are disabled</p>
                        <p class="mt-0.5 leading-snug text-amber-800/90 dark:text-amber-200/80">The bot roster is switched off platform-wide.</p>
                        <a href="{{ $aiBotsSettingsUrl }}" class="mt-1.5 inline-block font-semibold underline underline-offset-2">Re-enable in Platform Settings</a>
                    </div>
                @else
                <div x-show="botPicker && (botPicker.coordinator || (botPicker.specialists || []).length)" x-cloak class="mb-2 rounded-xl bg-zinc-200/50 px-2.5 py-2 text-xs dark:bg-zinc-900/90">
                    <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Teammate</label>
                    <select
                        x-model="selectedBot"
                        :disabled="activeSessionId !== null"
                        class="w-full rounded-lg border-0 bg-white/90 px-2 py-1.5 text-xs text-zinc-800 focus:ring-2 focus:ring-amber-500/40 focus:outline-none dark:bg-zinc-800/90 dark:text-zinc-200"
                    >
                        <option value="">Echo (default)</option>
                        <template x-if="botPicker.coordinator">
                            <option value="team">Team chat — Chief of Staff + specialists</option>
                        </template>
                        <template x-for="bot in (botPicker.specialists || [])" :key="bot.id">
                            <option :value="String(bot.id)" x-text="bot.name"></option>
                        </template>
                    </select>
                    <div x-show="selectedBot === 'team'" class="mt-2 space-y-1">
                        <p class="text-[10px] text-zinc-500 dark:text-zinc-400">Participants (max 6)</p>
                        <template x-for="bot in (botPicker.specialists || []).slice(0, 6)" :key="bot.id">
                            <label class="flex items-center gap-2 text-xs text-zinc-700 dark:text-zinc-300">
                                <input type="checkbox" :value="String(bot.id)" x-model="teamBotIds" class="rounded border-zinc-300 text-amber-500 focus:ring-amber-500/50" />
                                <span x-text="bot.name"></span>
                            </label>
                        </template>
                    </div>
                </div>
                @endif

                @if (\Filament\Facades\Filament::auth()->user()?->isSuperAdmin())
                    <div class="mb-2 rounded-xl bg-zinc-200/45 px-2.5 py-2 text-xs dark:bg-zinc-900/75" data-ai-app-install>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[11px] font-medium text-zinc-600 dark:text-zinc-300">Desktop App</span>
                            <button type="button" data-ai-app-install-button class="cursor-pointer rounded-full bg-amber-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-amber-700 transition hover:bg-amber-500/25 dark:bg-amber-400/15 dark:text-amber-300">Install {{ $assistantName ?? 'Echo' }}</button>
                        </div>
                        <p data-ai-app-install-help class="mt-1.5 text-[11px] leading-relaxed text-zinc-500 dark:text-zinc-400" role="status" hidden></p>
                    </div>
                @endif

                {{-- Search Filter --}}
                <div class="relative mb-2.5">
                    <input
                        type="text"
                        x-model="searchQuery"
                        @input.debounce.300ms="fetchSearchResults()"
                        placeholder="Search chats..."
                        class="w-full rounded-xl border-0 bg-zinc-200/55 py-1.5 pe-3 ps-8 text-xs text-zinc-800 placeholder:text-zinc-400 focus:bg-white focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500/40 dark:bg-zinc-900/90 dark:text-zinc-200 dark:placeholder:text-zinc-500 dark:focus:bg-zinc-900"
                    />
                    <svg class="pointer-events-none absolute start-2.5 top-2 h-3.5 w-3.5 text-zinc-400 dark:text-zinc-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                    <button
                        type="button"
                        x-show="searchQuery"
                        @click="searchQuery = ''; searchResults = [];"
                        class="absolute end-2 top-2 text-zinc-400 hover:text-zinc-600 dark:hover:text-zinc-200"
                    >
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                        </svg>
                    </button>
                </div>

                {{-- Sessions List Grouped by Timeline --}}
                <div class="flex-1 space-y-3.5 overflow-y-auto pe-1 text-xs">
                    <template x-if="filteredSessions.length === 0">
                        <div class="p-4 text-center text-xs text-zinc-400 dark:text-zinc-500">
                            <span x-text="searchQuery ? 'No chats matching search.' : 'No conversations yet.'"></span>
                        </div>
                    </template>

                    {{-- Group: Today --}}
                    <div x-show="groupedSessions.today.length > 0" x-cloak>
                        <p class="px-2.5 pb-1 text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Today</p>
                        @include('filament.pages.ai-chat-session-list', ['source' => 'groupedSessions.today'])
                    </div>

                    {{-- Group: Yesterday --}}
                    <div x-show="groupedSessions.yesterday.length > 0" x-cloak>
                        <p class="px-2.5 pb-1 text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Yesterday</p>
                        @include('filament.pages.ai-chat-session-list', ['source' => 'groupedSessions.yesterday'])
                    </div>

                    {{-- Group: Previous 7 Days --}}
                    <div x-show="groupedSessions.previousWeek.length > 0" x-cloak>
                        <p class="px-2.5 pb-1 text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Previous 7 Days</p>
                        @include('filament.pages.ai-chat-session-list', ['source' => 'groupedSessions.previousWeek'])
                    </div>

                    {{-- Group: Older --}}
                    <div x-show="groupedSessions.older.length > 0" x-cloak>
                        <p class="px-2.5 pb-1 text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Older</p>
                        @include('filament.pages.ai-chat-session-list', ['source' => 'groupedSessions.older'])
                    </div>
                </div>

                {{-- Sidebar Footer: Admin profile + AI Settings shortcut --}}
                <div class="mt-auto border-t border-zinc-200/70 pt-2.5 dark:border-zinc-800/70">
                    <div class="flex items-center gap-2 px-1">
                        <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-zinc-200/80 text-xs font-semibold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                            <span x-text="adminUser.name ? adminUser.name.charAt(0).toUpperCase() : 'A'"></span>
                        </div>
                        <div class="min-w-0 flex-1">
                            <p class="truncate text-xs font-medium text-zinc-800 dark:text-zinc-200" x-text="adminUser.name"></p>
                            <p class="truncate text-[10px] text-zinc-500 dark:text-zinc-400" x-text="adminUser.email"></p>
                        </div>
                        <a
                            href="{{ $aiBotsSettingsUrl }}"
                            class="rounded-lg p-1.5 text-zinc-400 transition hover:bg-zinc-200/60 hover:text-zinc-700 dark:text-zinc-500 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                            title="AI Settings" aria-label="AI Settings"
                        >
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                            </svg>
                        </a>
                    </div>
                </div>
            </div>
        </aside>

        <div
            x-show="sidebarOpen"
            x-cloak
            x-transition.opacity
            @click="sidebarOpen = false"
            class="fixed inset-0 z-30 bg-zinc-950/50 md:hidden"
            aria-hidden="true"
        ></div>
        @endif

        {{-- Main Chat Area ------------------------------------------------------ --}}
        <main
            class="{{ ! $embedded ? 'echo-chat-main' : '' }} relative flex min-w-0 flex-1 flex-col bg-[#fafafa] dark:bg-zinc-950"
            @dragenter.prevent="dragDepth++"
            @dragover.prevent="isDragging = true"
            @dragleave.prevent="dragDepth = Math.max(0, dragDepth - 1); if (dragDepth === 0) isDragging = false"
            @drop.prevent="handleDrop($event)"
        >
            {{-- Subtle Drag-and-Drop Overlay --}}
            <div
                x-show="isDragging"
                x-cloak
                class="pointer-events-none absolute inset-4 z-50 flex flex-col items-center justify-center gap-2 rounded-3xl border-2 border-dashed border-amber-500/60 bg-amber-50/85 backdrop-blur-xs dark:bg-zinc-900/90"
            >
                <svg class="h-8 w-8 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12" />
                </svg>
                <p class="text-xs font-semibold text-zinc-800 dark:text-zinc-100">Drop files or images to attach</p>
                <p class="text-[11px] text-zinc-500 dark:text-zinc-400">Up to 4 files · Max 5 MB each</p>
            </div>

            @if (! $embedded)
            {{-- Top Navbar / Quiet Editorial Copilot Header --}}
            <header class="relative z-30 flex h-12 shrink-0 items-center justify-between border-b border-zinc-200/60 bg-[#fafafa]/85 px-3.5 backdrop-blur-md dark:border-zinc-800/60 dark:bg-zinc-950/85">
                <div class="flex items-center gap-1.5">
                    <a
                        href="/admin"
                        class="flex items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-medium text-zinc-500 transition hover:bg-zinc-200/50 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800/70 dark:hover:text-white"
                        title="Return to Admin Panel Dashboard" aria-label="Return to Admin Panel Dashboard"
                    >
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                        </svg>
                        <span class="hidden md:inline">Dashboard</span>
                    </a>

                    <button
                        type="button"
                        @click="sidebarOpen = !sidebarOpen"
                        class="cursor-pointer rounded-lg p-1.5 text-zinc-500 transition hover:bg-zinc-200/50 hover:text-zinc-800 dark:text-zinc-400 dark:hover:bg-zinc-800/70 dark:hover:text-zinc-200"
                        title="Toggle chat history" aria-label="Toggle chat history"
                    >
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h7" />
                        </svg>
                    </button>

                    {{-- Echo brand mark — follows Platform Settings school logo, falls back to fox mark --}}
                    <div class="flex items-center gap-2 ps-1">
                        <div class="flex h-6 w-6 items-center justify-center overflow-hidden rounded-full bg-zinc-200/60 text-amber-500 dark:bg-zinc-800/80 dark:text-amber-400">
                            @if (! empty($assistantLogoUrl ?? null))
                                <img src="{{ $assistantLogoUrl }}" alt="{{ ($schoolName ?? 'School') }} logo" class="h-6 w-6 object-contain" />
                            @else
                            <div class="wolf-persona relative h-4 w-4" :data-motion="isStreaming ? 'thinking' : 'welcome'">
                                <svg class="h-full w-full" viewBox="0 0 120 120" fill="none" focusable="false" data-wolf-mark>
                                    <circle class="wolf-circle" cx="60" cy="60" r="30" fill="currentColor"/>
                                    <g class="wolf-spark">
                                        <path d="M60 16 L68 52 L104 60 L68 68 L60 104 L52 68 L16 60 L52 52Z" fill="currentColor"/>
                                        <path d="M60 36 L64 56 L84 60 L64 64 L60 84 L56 64 L36 60 L56 56Z" fill="var(--wolf-inner, #ffffff)" opacity=".35"/>
                                    </g>
                                    <g class="wolf-head">
                                        <g class="wolf-ear wolf-ear-left">
                                            <path d="M22 52 18 14 45 35 37 50Z" fill="currentColor" />
                                            <path d="M24 26 36 37 27 44Z" fill="var(--wolf-inner, #ffffff)" opacity=".65" />
                                        </g>
                                        <g class="wolf-ear wolf-ear-right">
                                            <path d="M98 52 102 14 75 35 83 50Z" fill="currentColor" />
                                            <path d="M96 26 84 37 93 44Z" fill="var(--wolf-inner, #ffffff)" opacity=".65" />
                                        </g>
                                        <path d="M24 51 46 33 60 40 53 64 39 55 34 66 18 59Z" fill="currentColor" />
                                        <path d="M96 51 74 33 60 40 67 64 81 55 86 66 102 59Z" fill="currentColor" />
                                        <path d="M46 35 60 40 74 35 65 69 60 79 55 69Z" fill="currentColor" opacity=".65" />
                                        <path d="M18 64 33 69 42 65 51 77 52 91 32 81Z M102 64 87 69 78 65 69 77 68 91 88 81Z" fill="currentColor" opacity=".8" />
                                        <g class="wolf-muzzle">
                                            <path d="M44 68 57 80 63 80 76 68 65 95 60 103 55 95Z" fill="currentColor" />
                                            <path d="M53 80 67 80 60 87Z" fill="var(--wolf-inner, #ffffff)" />
                                        </g>
                                        <path d="M39 58 49 63 41 63Z M81 58 71 63 79 63Z" fill="var(--wolf-inner, #ffffff)" />
                                    </g>
                                </svg>
                            </div>
                            @endif
                        </div>
                        <div class="flex items-center gap-1.5">
                            <span class="text-xs font-semibold tracking-tight text-zinc-900 dark:text-zinc-100">{{ $assistantName ?? 'Echo' }}</span>
                        </div>
                    </div>
                </div>

                {{-- Status pill, Model Switcher, Style Preferences & ghost actions --}}
                <div class="flex items-center gap-1">
                    {{-- Inline Model Switcher (Super Admin) / Read-only pill (Workspace Admin) --}}
                    <div class="relative hidden sm:block" @keydown.escape.window="modelMenuOpen = false">
                        @if ($isSuperAdmin ?? false)
                            <div>
                                <button
                                    type="button"
                                    @click="modelMenuOpen = !modelMenuOpen; styleMenuOpen = false"
                                    data-ai-model-switcher
                                    class="flex cursor-pointer items-center gap-1.5 rounded-full bg-zinc-200/50 px-2.5 py-1 text-[11px] text-zinc-600 transition hover:bg-zinc-200/80 hover:text-zinc-900 dark:bg-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                                    title="Switch active AI model"
                                >
                                    <span class="font-medium" x-text="providerLabel">{{ $providerLabel }}</span>
                                    <span class="text-zinc-300 dark:text-zinc-700">·</span>
                                    <span class="max-w-[140px] truncate font-mono text-[10px] text-zinc-500 dark:text-zinc-400" x-text="modelName">{{ $modelName }}</span>
                                    <svg class="h-3 w-3 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                    </svg>
                                </button>

                                <div
                                    x-show="modelMenuOpen"
                                    x-cloak
                                    @click.outside="modelMenuOpen = false"
                                    data-ai-model-menu
                                    class="absolute end-0 top-full z-50 mt-1.5 w-72 rounded-2xl border border-zinc-200/90 bg-white p-2 shadow-xl dark:border-zinc-800 dark:bg-zinc-900"
                                >
                                    <div class="px-2 py-1 text-[10px] font-semibold uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Switch Model</div>
                                    <div class="mt-1 max-h-52 space-y-0.5 overflow-y-auto">
                                        <template x-for="m in availableModels" :key="m.id">
                                            <button
                                                type="button"
                                                @click="selectModel(m.id)"
                                                :disabled="modelSwitching"
                                                class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-xl px-2.5 py-1.5 text-left text-xs transition hover:bg-zinc-100 dark:hover:bg-zinc-800"
                                                :class="modelName === m.id ? 'bg-amber-500/10 text-zinc-950 dark:bg-amber-400/12 dark:text-white' : 'text-zinc-700 dark:text-zinc-300'"
                                            >
                                                <div class="min-w-0">
                                                    <p class="truncate font-medium" x-text="m.label"></p>
                                                    <p class="truncate font-mono text-[10px] text-zinc-500 dark:text-zinc-400" x-text="m.id"></p>
                                                </div>
                                                <div class="flex shrink-0 items-center gap-1.5">
                                                    <span class="rounded-full bg-zinc-100 px-1.5 py-0.5 text-[10px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400" x-text="m.tier"></span>
                                                    <svg x-show="modelName === m.id" class="h-3.5 w-3.5 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                                    </svg>
                                                </div>
                                            </button>
                                        </template>
                                    </div>
                                    <div class="mt-2 border-t border-zinc-200/80 pt-2 dark:border-zinc-800">
                                        <form @submit.prevent="if (customModelInput.trim()) selectModel(customModelInput.trim())" class="flex items-center gap-1.5">
                                            <input
                                                type="text"
                                                x-model="customModelInput"
                                                placeholder="Custom model ID..."
                                                class="min-w-0 flex-1 rounded-lg border border-zinc-200 bg-zinc-50 px-2 py-1 font-mono text-[11px] text-zinc-800 focus:border-amber-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-200"
                                            />
                                            <button type="submit" :disabled="modelSwitching || !customModelInput.trim()" class="cursor-pointer rounded-lg bg-zinc-900 px-2 py-1 text-[11px] font-medium text-white disabled:opacity-40 dark:bg-zinc-100 dark:text-zinc-900">Use</button>
                                        </form>
                                        <a href="{{ $aiBotsSettingsUrl }}" class="mt-1.5 block px-1 text-[11px] font-medium text-amber-600 hover:underline dark:text-amber-400">Open full Platform Settings →</a>
                                    </div>
                                </div>
                            </div>
                        @else
                            <a
                                href="{{ $aiBotsSettingsUrl }}"
                                class="flex items-center gap-1.5 rounded-full bg-zinc-200/50 px-2.5 py-1 text-[11px] text-zinc-600 transition hover:bg-zinc-200/80 hover:text-zinc-900 dark:bg-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                                title="AI provider & model"
                            >
                                <span class="font-medium" x-text="providerLabel">{{ $providerLabel }}</span>
                                <span class="text-zinc-300 dark:text-zinc-700">·</span>
                                <span class="font-mono text-[10px] text-zinc-500 dark:text-zinc-400" x-text="modelName">{{ $modelName }}</span>
                            </a>
                        @endif
                    </div>

                    {{-- Saved Response-Style Preferences Popover --}}
                    <div class="relative" @keydown.escape.window="styleMenuOpen = false">
                        <button
                            type="button"
                            @click="styleMenuOpen = !styleMenuOpen; modelMenuOpen = false; if (styleMenuOpen) { styleDraft = userPreferences.responseStyle || 'balanced'; }"
                            data-ai-style-trigger
                            class="inline-flex cursor-pointer items-center gap-1 rounded-full border border-zinc-200/80 bg-white/80 px-2.5 py-1 text-[11px] font-medium text-zinc-600 transition hover:border-zinc-300 hover:text-zinc-900 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:border-zinc-700"
                            title="Response style & custom instructions"
                        >
                            <svg class="h-3 w-3 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4" />
                            </svg>
                            <span class="capitalize" x-text="userPreferences.responseStyle || 'balanced'"></span>
                        </button>

                        <div
                            x-show="styleMenuOpen"
                            x-cloak
                            @click.outside="styleMenuOpen = false"
                            data-ai-style-popover
                            class="absolute end-0 top-full z-50 mt-1.5 w-76 rounded-2xl border border-zinc-200/90 bg-white p-3 shadow-xl dark:border-zinc-800 dark:bg-zinc-900"
                        >
                            <p class="text-[11px] font-semibold text-zinc-900 dark:text-zinc-100">Response Style</p>
                            <div class="mt-1.5 grid grid-cols-3 gap-1 rounded-xl bg-zinc-100 p-0.5 text-[11px] dark:bg-zinc-800">
                                <template x-for="styleOpt in ['concise', 'balanced', 'detailed']" :key="styleOpt">
                                    <button
                                        type="button"
                                        @click="styleDraft = styleOpt"
                                        class="cursor-pointer rounded-lg py-1 font-medium capitalize transition"
                                        :class="styleDraft === styleOpt
                                            ? 'bg-white text-zinc-950 shadow-2xs dark:bg-zinc-900 dark:text-white'
                                            : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200'"
                                        x-text="styleOpt"
                                    ></button>
                                </template>
                            </div>
                            <label class="mt-3 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Custom Instructions</label>
                            <textarea
                                rows="3"
                                maxlength="600"
                                x-model="userPreferences.customInstructions"
                                placeholder="e.g. Default to 2nd Sem College, use bulleted summaries..."
                                class="mt-1 w-full resize-none rounded-xl border border-zinc-200 bg-zinc-50 px-2.5 py-2 text-xs text-zinc-800 focus:border-amber-500 focus:outline-none dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-200"
                            ></textarea>
                            <p x-show="preferencesError" x-cloak class="mt-1 text-[11px] text-red-600 dark:text-red-400" x-text="preferencesError"></p>
                            <div class="mt-2.5 flex items-center justify-between gap-2">
                                <span x-show="preferencesSavedMessage" x-cloak class="text-[11px] font-medium text-emerald-600 dark:text-emerald-400" x-text="preferencesSavedMessage"></span>
                                <button
                                    type="button"
                                    @click="userPreferences.responseStyle = styleDraft || userPreferences.responseStyle; saveUserPreferences()"
                                    :disabled="preferencesSaving"
                                    class="ms-auto cursor-pointer rounded-lg bg-zinc-900 px-3 py-1 text-xs font-medium text-white transition hover:bg-zinc-800 disabled:opacity-50 dark:bg-amber-500 dark:text-amber-950 dark:hover:bg-amber-400"
                                >
                                    <span x-text="preferencesSaving ? 'Saving...' : 'Save'"></span>
                                </button>
                            </div>
                        </div>
                    </div>

                    <span class="hidden rounded-full bg-zinc-200/40 px-2.5 py-1 text-[11px] font-medium text-zinc-500 lg:block dark:bg-zinc-900/70 dark:text-zinc-400" x-text="workspace.name"></span>

                    <template x-if="latestArtifactAction || activeMessageArtifact">
                        <button
                            type="button"
                            @click="toggleArtifactPreview()"
                            data-ai-artifact-preview-toggle
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-medium transition"
                            :class="artifactPreviewOpen
                                ? 'border-amber-500/45 bg-amber-500/12 text-amber-800 dark:border-amber-400/40 dark:bg-amber-400/15 dark:text-amber-200'
                                : 'border-zinc-200/80 bg-white/80 text-zinc-700 hover:border-zinc-300 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300'"
                        >
                            <span>Draft Canvas</span>
                        </button>
                    </template>

                    <template x-if="latestExamAction">
                        <button
                            type="button"
                            @click="toggleExamPreview()"
                            data-ai-exam-preview-toggle
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-medium transition"
                            :class="examPreviewOpen
                                ? 'border-amber-500/45 bg-amber-500/12 text-amber-800 dark:border-amber-400/40 dark:bg-amber-400/15 dark:text-amber-200'
                                : 'border-zinc-200/80 bg-white/80 text-zinc-700 hover:border-zinc-300 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300'"
                        >
                            <svg class="h-3.5 w-3.5 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                            </svg>
                            <span>Exam Preview</span>
                            <span class="rounded-full bg-zinc-200/80 px-1.5 py-px font-mono text-[10px] text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300" x-text="latestExamAction.examDraft?.questionCount || 0"></span>
                        </button>
                    </template>

                    <template x-if="latestStudyDeckAction">
                        <button
                            type="button"
                            @click="toggleStudyDeckPreview()"
                            data-ai-study-deck-preview-toggle
                            class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border px-2.5 py-1 text-[11px] font-medium transition"
                            :class="studyDeckPreviewOpen
                                ? 'border-amber-500/45 bg-amber-500/12 text-amber-800 dark:border-amber-400/40 dark:bg-amber-400/15 dark:text-amber-200'
                                : 'border-zinc-200/80 bg-white/80 text-zinc-700 hover:border-zinc-300 dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-300'"
                        >
                            <svg class="h-3.5 w-3.5 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                            </svg>
                            <span>Deck Preview</span>
                            <span class="rounded-full bg-zinc-200/80 px-1.5 py-px font-mono text-[10px] text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300" x-text="latestStudyDeckAction.studyDeckDraft?.cardCount || 0"></span>
                        </button>
                    </template>

                    <template x-if="activeSessionId || activeSessionUuid">
                        <button
                            type="button"
                            @click="copyConversationLink()"
                            class="flex cursor-pointer items-center gap-1.5 rounded-lg px-2 py-1 text-xs font-medium transition"
                            :class="linkCopied
                                ? 'bg-emerald-500/10 text-emerald-600 dark:text-emerald-400'
                                : 'text-zinc-500 hover:bg-zinc-200/50 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800/70 dark:hover:text-zinc-200'"
                            :title="linkCopied ? 'Link copied to clipboard!' : 'Copy link to this conversation'" :aria-label="linkCopied ? 'Link copied to clipboard!' : 'Copy link to this conversation'"
                        >
                            <template x-if="!linkCopied">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 00-5.656 0l-4 4a4 4 0 105.656 5.656l1.102-1.101m-.758-4.899a4 4 0 005.656 0l4-4a4 4 0 00-5.656-5.656l-1.1 1.1" />
                                </svg>
                            </template>
                            <template x-if="linkCopied">
                                <svg class="h-3.5 w-3.5 text-emerald-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                </svg>
                            </template>
                            <span x-text="linkCopied ? 'Copied!' : 'Copy link'" class="hidden text-[11px] sm:inline"></span>
                        </button>
                    </template>

                    <a
                        href="/admin/ai-chat"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="rounded-lg p-1.5 text-zinc-500 transition hover:bg-zinc-200/50 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800/70 dark:hover:text-zinc-200"
                        title="Open in new window / tab" aria-label="Open in new window / tab"
                    >
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14" />
                        </svg>
                    </a>

                    <button
                        type="button"
                        @click="newChat()"
                        class="cursor-pointer rounded-lg p-1.5 text-zinc-500 transition hover:bg-zinc-200/50 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800/70 dark:hover:text-zinc-200"
                        title="Start fresh conversation" aria-label="Start fresh conversation"
                    >
                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                        </svg>
                    </button>
                </div>
            </header>
            @else
                <div
                    x-show="latestExamAction"
                    x-cloak
                    class="flex h-10 shrink-0 items-center justify-between border-b border-zinc-200/70 bg-[#fafafa]/90 px-3 text-xs dark:border-zinc-800/70 dark:bg-zinc-950/90"
                >
                    <span class="truncate font-medium text-zinc-700 dark:text-zinc-300" x-text="latestExamAction?.examDraft?.title || 'Draft Exam'"></span>
                    <button
                        type="button"
                        @click="toggleExamPreview()"
                        class="inline-flex shrink-0 cursor-pointer items-center gap-1 rounded-full border border-amber-500/35 bg-amber-500/10 px-2.5 py-1 text-[11px] font-medium text-amber-800 transition hover:bg-amber-500/20 dark:text-amber-200"
                    >
                        <span x-text="examPreviewOpen ? 'Back to chat' : 'Open Exam Preview'"></span>
                    </button>
                </div>
                <div
                    x-show="latestStudyDeckAction && !latestExamAction"
                    x-cloak
                    class="flex h-10 shrink-0 items-center justify-between border-b border-zinc-200/70 bg-[#fafafa]/90 px-3 text-xs dark:border-zinc-800/70 dark:bg-zinc-950/90"
                >
                    <span class="truncate font-medium text-zinc-700 dark:text-zinc-300" x-text="latestStudyDeckAction?.studyDeckDraft?.title || 'Draft Study Deck'"></span>
                    <button
                        type="button"
                        @click="toggleStudyDeckPreview()"
                        class="inline-flex shrink-0 cursor-pointer items-center gap-1 rounded-full border border-amber-500/35 bg-amber-500/10 px-2.5 py-1 text-[11px] font-medium text-amber-800 transition hover:bg-amber-500/20 dark:text-amber-200"
                    >
                        <span x-text="studyDeckPreviewOpen ? 'Back to chat' : 'Open Deck Preview'"></span>
                    </button>
                </div>
            @endif

            {{-- Message Stream Container --}}
            <div
                x-ref="messageContainer"
                @scroll="handleScroll()"
                class="flex-1 overflow-y-auto px-4 py-6 sm:px-8"
            >
                {{-- Welcome Screen (when no messages exist and not loading a session) --}}
                <template x-if="!isLoadingSession && messages.length === 0">
                    <div class="relative flex min-h-full flex-col items-center justify-center px-4 py-8 text-center sm:py-12">
                        <div class="relative z-10 m-auto flex w-full max-w-xl flex-col items-center">
                            {{-- Brand mark — school logo when uploaded, fox mark otherwise --}}
                            <div class="welcome-logo mb-5 flex flex-col items-center">
                                <div class="flex h-12 w-12 items-center justify-center overflow-hidden rounded-2xl bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-zinc-100 sm:h-14 sm:w-14">
                                    @if (! empty($assistantLogoUrl ?? null))
                                        <img src="{{ $assistantLogoUrl }}" alt="{{ ($schoolName ?? 'School') }} logo" class="h-12 w-12 object-contain sm:h-14 sm:w-14" />
                                    @else
                                    <div
                                        class="wolf-persona relative h-7 w-7 text-amber-500 dark:text-amber-400 sm:h-8 sm:w-8"
                                        :data-motion="isStreaming ? 'thinking' : (isListening ? 'listening' : 'welcome')"
                                        aria-hidden="true"
                                    >
                                        <svg
                                            class="h-full w-full"
                                            viewBox="0 0 120 120"
                                            fill="none"
                                            focusable="false"
                                            data-wolf-mark
                                        >
                                            <circle
                                                class="wolf-circle"
                                                cx="60"
                                                cy="60"
                                                r="30"
                                                fill="currentColor"
                                            />
                                            <!-- Geometric 4-point star/spark of insight -->
                                            <g class="wolf-spark">
                                                <path
                                                    d="M60 16 L68 52 L104 60 L68 68 L60 104 L52 68 L16 60 L52 52Z"
                                                    fill="currentColor"
                                                />
                                                <path
                                                    d="M60 36 L64 56 L84 60 L64 64 L60 84 L56 64 L36 60 L56 56Z"
                                                    fill="var(--wolf-inner, #ffffff)"
                                                    opacity=".35"
                                                />
                                            </g>
                                            <g class="wolf-head">
                                                <g class="wolf-ear wolf-ear-left">
                                                    <path d="M22 52 18 14 45 35 37 50Z" fill="currentColor" />
                                                    <path
                                                        d="M24 26 36 37 27 44Z"
                                                        fill="var(--wolf-inner, #ffffff)"
                                                        opacity=".65"
                                                    />
                                                </g>
                                                <g class="wolf-ear wolf-ear-right">
                                                    <path d="M98 52 102 14 75 35 83 50Z" fill="currentColor" />
                                                    <path
                                                        d="M96 26 84 37 93 44Z"
                                                        fill="var(--wolf-inner, #ffffff)"
                                                        opacity=".65"
                                                    />
                                                </g>
                                                <path
                                                    d="M24 51 46 33 60 40 53 64 39 55 34 66 18 59Z"
                                                    fill="currentColor"
                                                />
                                                <path
                                                    d="M96 51 74 33 60 40 67 64 81 55 86 66 102 59Z"
                                                    fill="currentColor"
                                                />
                                                <path
                                                    d="M46 35 60 40 74 35 65 69 60 79 55 69Z"
                                                    fill="currentColor"
                                                    opacity=".65"
                                                />
                                                <path
                                                    d="M18 64 33 69 42 65 51 77 52 91 32 81Z M102 64 87 69 78 65 69 77 68 91 88 81Z"
                                                    fill="currentColor"
                                                    opacity=".8"
                                                />
                                                <g class="wolf-muzzle">
                                                    <path
                                                        d="M44 68 57 80 63 80 76 68 65 95 60 103 55 95Z"
                                                        fill="currentColor"
                                                    />
                                                    <path d="M53 80 67 80 60 87Z" fill="var(--wolf-inner, #ffffff)" />
                                                </g>
                                                <path
                                                    d="M39 58 49 63 41 63Z M81 58 71 63 79 63Z"
                                                    fill="var(--wolf-inner, #ffffff)"
                                                />
                                            </g>
                                        </svg>
                                    </div>
                                    @endif
                                </div>
                            </div>

                            {{-- Clean, Simple Greeting --}}
                            <div class="welcome-greeting space-y-1 text-center">
                                <h1 class="text-2xl font-semibold tracking-tight text-zinc-900 sm:text-3xl dark:text-zinc-100">
                                    <span x-text="greetingLine"></span>
                                </h1>
                                <p class="mx-auto max-w-md text-xs text-zinc-500 sm:text-sm dark:text-zinc-400" x-text="greetingSubtext"></p>
                                <span class="hidden" x-text="timeGreeting"></span>
                            </div>

                            {{-- Floating Editorial Composer --}}
                            <form
                                class="welcome-input mt-7 w-full max-w-xl"
                                @submit.prevent="sendMessage()"
                            >
                                <input
                                    type="file"
                                    x-ref="welcomeFileInput"
                                    multiple
                                    accept="image/png,image/jpeg,image/webp,image/gif,application/pdf,text/plain,text/csv,text/markdown,text/html,.doc,.docx,.xls,.xlsx,.ppt,.pptx"
                                    class="hidden"
                                    @change="addFiles($event.target.files); $event.target.value = ''"
                                />

                                <div
                                    class="group relative rounded-3xl border border-zinc-200/80 bg-white px-4 py-3 shadow-[0_2px_16px_-4px_rgba(0,0,0,0.06)] transition focus-within:border-zinc-300 dark:border-zinc-800/90 dark:bg-zinc-900/95 dark:focus-within:border-zinc-700"
                                >
                                    @include('filament.pages.ai-chat-composer-menu')
                                    {{-- Staged Attachment Chips --}}
                                    <div x-show="attachments.length > 0" x-cloak class="mb-2.5 flex flex-wrap gap-1.5">
                                        <template x-for="(att, aIdx) in attachments" :key="att.name + aIdx">
                                            <div class="inline-flex max-w-[210px] items-center gap-1.5 rounded-full border border-zinc-200/80 bg-zinc-50 py-1 ps-1.5 pe-2 text-[11px] dark:border-zinc-700/80 dark:bg-zinc-800/80">
                                                <template x-if="att.kind === 'image' && att.url">
                                                    <img :src="att.url" :alt="att.name" class="h-4 w-4 shrink-0 rounded-full object-cover" />
                                                </template>
                                                <template x-if="att.kind !== 'image'">
                                                    <svg class="h-3.5 w-3.5 shrink-0 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                                                    </svg>
                                                </template>
                                                <span class="truncate font-medium text-zinc-700 dark:text-zinc-200" x-text="att.name"></span>
                                                <button
                                                    type="button"
                                                    @click="removeAttachment(aIdx)"
                                                    class="cursor-pointer rounded-full p-0.5 text-zinc-400 transition hover:bg-zinc-200/70 hover:text-zinc-700 dark:hover:bg-zinc-700 dark:hover:text-zinc-200"
                                                    title="Remove file" aria-label="Remove file"
                                                >
                                                    <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                                    </svg>
                                                </button>
                                            </div>
                                        </template>
                                    </div>

                                    <textarea
                                        x-ref="welcomeComposerInput"
                                        x-model="inputMessage"
                                        @keydown="handleKeyDown($event)"
                                        @input="autoGrowTextarea($event); handleComposerInput($event)"
                                        @paste="handlePaste($event)"
                                        rows="2"
                                        placeholder="Ask Echo or type / for commands, @ to tag a section or student..."
                                        class="min-h-[58px] w-full resize-none border-0 bg-transparent p-0 text-left text-xs text-zinc-900 placeholder:text-zinc-400 focus:outline-none focus-visible:ring-0 focus:ring-0 sm:text-sm dark:text-zinc-100 dark:placeholder:text-zinc-500"
                                    ></textarea>

                                    <div x-show="attachmentError" x-cloak class="mt-2 rounded-xl bg-red-500/10 px-2.5 py-1.5 text-left text-[11px] text-red-600 dark:text-red-400" x-text="attachmentError"></div>

                                    {{-- Listening feedback banner (free browser dictation) --}}
                                    <div x-show="isListening" x-cloak class="mt-2 flex items-center justify-between gap-2 rounded-xl border border-red-500/20 bg-red-500/5 px-2.5 py-1.5 text-xs text-red-500 dark:text-red-400">
                                        <div class="flex items-center gap-2">
                                            <span class="relative flex h-2 w-2">
                                                <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-red-400 opacity-75"></span>
                                                <span class="relative inline-flex h-2 w-2 rounded-full bg-red-500"></span>
                                            </span>
                                            <span class="font-medium animate-pulse">Listening... speak into your microphone</span>
                                        </div>
                                        <button
                                            type="button"
                                            @click.stop.prevent="toggleVoice()"
                                            class="rounded-md bg-red-600 px-2 py-0.5 text-[11px] font-medium text-white shadow-xs hover:bg-red-700 dark:bg-red-500 dark:hover:bg-red-600"
                                        >
                                            Done
                                        </button>
                                    </div>

                                    <div x-show="voiceError" x-cloak class="mt-2 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50/90 p-2 text-left text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200">
                                        <svg class="h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                                        </svg>
                                        <div class="flex-1 leading-relaxed" x-text="voiceError"></div>
                                        <button type="button" @click="voiceError = null" class="text-amber-600 hover:text-amber-800 dark:text-amber-400 dark:hover:text-amber-200">
                                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                            </svg>
                                        </button>
                                    </div>

                                    <div class="mt-2 flex items-center justify-between pt-1">
                                        <div class="flex items-center gap-1.5 text-[11px] text-zinc-500 dark:text-zinc-400">
                                            <button
                                                type="button"
                                                @click="$refs.welcomeFileInput.click()"
                                                :disabled="isStreaming || attachments.length >= 4"
                                                class="flex h-7 w-7 cursor-pointer items-center justify-center rounded-full text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-800 disabled:cursor-not-allowed disabled:opacity-40 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                                                title="Attach file or image (max 4)" aria-label="Attach file or image"
                                            >
                                                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                                                </svg>
                                            </button>
                                            <button
                                                type="button"
                                                role="switch"
                                                :aria-checked="autoApprove"
                                                data-ai-auto-approve-toggle
                                                @click="toggleAutoApprove()"
                                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] font-medium transition"
                                                :class="autoApprove
                                                    ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:border-emerald-400/35 dark:bg-emerald-400/12 dark:text-emerald-300'
                                                    : 'border-zinc-200/80 bg-zinc-100/70 text-zinc-500 hover:text-zinc-800 dark:border-zinc-700/80 dark:bg-zinc-800/70 dark:text-zinc-400 dark:hover:text-zinc-200'"
                                                :title="autoApprove ? 'Auto-approve is ON for standard changes (high-impact actions still ask)' : 'Turn on Auto-approve to run standard staged actions without clicking Approve each time'"
                                            >
                                                <span
                                                    class="relative inline-flex h-3.5 w-6 shrink-0 items-center rounded-full transition-colors"
                                                    :class="autoApprove ? 'bg-emerald-500' : 'bg-zinc-300 dark:bg-zinc-700'"
                                                >
                                                    <span
                                                        class="inline-block h-2.5 w-2.5 rounded-full bg-white shadow-2xs transition-transform"
                                                        :class="autoApprove ? 'translate-x-3' : 'translate-x-0.5'"
                                                    ></span>
                                                </span>
                                                <span>Auto-approve</span>
                                            </button>
                                            <span class="hidden items-center gap-1.5 sm:flex">
                                                <span class="font-medium text-zinc-500 dark:text-zinc-400" x-text="providerLabel"></span>
                                                <span class="text-zinc-300 dark:text-zinc-700">·</span>
                                                <span class="font-mono text-[10px]" x-text="modelName"></span>
                                            </span>
                                        </div>

                                        <div class="flex items-center gap-1.5">
                                            {{-- Voice dictation button (free, runs in your browser) --}}
                                            <button
                                                type="button"
                                                @click.stop.prevent="toggleVoice()"
                                                :disabled="isStreaming"
                                                class="relative flex h-7 w-7 cursor-pointer items-center justify-center rounded-full transition"
                                                :class="isListening ? 'bg-red-500 text-white shadow-md shadow-red-500/40 ring-2 ring-red-400/50' : 'text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100'"
                                                :title="isListening ? 'Stop listening (Microphone active)' : 'Voice dictation (free, uses your browser microphone)'" :aria-label="isListening ? 'Stop listening (Microphone active)' : 'Voice dictation (free, uses your browser microphone)'"
                                            >
                                                <span x-show="isListening" x-cloak class="absolute -inset-0.5 animate-ping rounded-full bg-red-400 opacity-75"></span>
                                                <svg class="relative h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6a3 3 0 01-3 3z" />
                                                </svg>
                                            </button>

                                            {{-- Send Button --}}
                                            <button
                                                type="submit"
                                                :disabled="(!inputMessage.trim() && attachments.length === 0) || isStreaming"
                                                class="flex h-7 w-7 cursor-pointer items-center justify-center rounded-full bg-zinc-900 text-white transition hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-30 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-white"
                                                title="Send" aria-label="Send"
                                            >
                                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 10l7-7m0 0l7 7m-7-7v18" />
                                                </svg>
                                            </button>
                                        </div>
                                    </div>
                                </div>
                                <p class="mt-2.5 text-center text-[11px] text-zinc-500 dark:text-zinc-400">
                                    Echo stages workspace writes. High-impact operations require your explicit confirmation.
                                </p>
                            </form>

                            {{-- Prompt starters: one click fills the message box (never sends) --}}
                            @php
                                $promptStarters = [
                                    [
                                        'title' => 'Draft a Quiz',
                                        'category' => 'Exams',
                                        'icon' => 'heroicon-o-document-text',
                                        'prompt' => 'Create a 20-minute draft quiz for Section 10-A with 5 multiple-choice questions.',
                                    ],
                                    [
                                        'title' => 'Review Submissions',
                                        'category' => 'Grading',
                                        'icon' => 'heroicon-o-clipboard-document-check',
                                        'prompt' => 'List all pending student submissions and suggest scores based on the answer key.',
                                    ],
                                    [
                                        'title' => 'Score Insights',
                                        'category' => 'Analytics',
                                        'icon' => 'heroicon-o-chart-bar',
                                        'prompt' => 'Summarize recent student grades and flag topics where students need extra support.',
                                    ],
                                    [
                                        'title' => 'Exam Notice',
                                        'category' => 'Announcements',
                                        'icon' => 'heroicon-o-megaphone',
                                        'prompt' => 'Draft an encouraging announcement reminding students about exam dates and rules.',
                                    ],
                                    [
                                        'title' => 'Priority Check',
                                        'category' => 'Advisor',
                                        'icon' => 'heroicon-o-sparkles',
                                        'prompt' => 'What needs my attention in my workspace today? Give me prioritized recommendations.',
                                    ],
                                ];
                            @endphp
                            <div class="welcome-suggestions mt-6 w-full max-w-xl">
                                <p class="mb-2 text-left text-[11px] font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Try one of these</p>
                                <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
                                    @foreach ($promptStarters as $starter)
                                        <button
                                            type="button"
                                            @click="prefillPrompt({{ Js::from($starter['prompt']) }})"
                                            class="group flex w-full cursor-pointer items-start gap-2.5 rounded-2xl border border-zinc-200/75 bg-white/80 p-3 text-left transition hover:border-amber-500/40 hover:bg-amber-50/40 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500/50 dark:border-zinc-800/80 dark:bg-zinc-900/50 dark:hover:border-amber-500/30 dark:hover:bg-amber-500/5"
                                            aria-label="Use this prompt: {{ $starter['title'] }}"
                                        >
                                            <span class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-xl bg-amber-500/10 text-amber-600 dark:bg-amber-400/10 dark:text-amber-400">
                                                <x-dynamic-component :component="$starter['icon']" class="h-4 w-4" />
                                            </span>
                                            <span class="min-w-0 flex-1">
                                                <span class="flex flex-wrap items-center gap-1.5">
                                                    <span class="text-xs font-medium text-zinc-800 dark:text-zinc-200">{{ $starter['title'] }}</span>
                                                    <span class="rounded-full bg-zinc-100 px-1.5 py-px text-[10px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">{{ $starter['category'] }}</span>
                                                </span>
                                                <span class="mt-0.5 line-clamp-1 block text-[11px] text-zinc-500 dark:text-zinc-400">{{ $starter['prompt'] }}</span>
                                            </span>
                                        </button>
                                    @endforeach
                                </div>
                            </div>

                            {{-- Recent chats quick access (mobile only; desktop has the sidebar) --}}
                            @if (count($initialSessions) > 0)
                                <div class="mt-5 w-full max-w-xl text-left md:hidden">
                                    <p class="mb-2 text-[11px] font-medium uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Continue where you left off</p>
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach (array_slice($initialSessions, 0, 2) as $session)
                                            <button
                                                type="button"
                                                @click="selectSession({{ Js::from(['id' => $session['id'], 'uuid' => $session['uuid'], 'title' => $session['title']]) }})"
                                                class="flex max-w-full items-center gap-2 rounded-full border border-zinc-200/80 bg-zinc-50/60 px-3 py-1.5 transition hover:border-zinc-300 hover:bg-zinc-100/70 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-amber-500/50 dark:border-zinc-800 dark:bg-zinc-900/40 dark:hover:border-zinc-700 dark:hover:bg-zinc-800/60"
                                            >
                                                <svg class="h-3 w-3 shrink-0 text-zinc-400" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z" />
                                                </svg>
                                                <span class="truncate text-[11px] font-medium text-zinc-600 dark:text-zinc-300">{{ $session['title'] }}</span>
                                                <span class="shrink-0 text-[10px] text-zinc-500 dark:text-zinc-400">{{ $session['updated_at_human'] }}</span>
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                </template>

                {{-- Loading Skeleton while switching conversations --}}
                <div x-show="isLoadingSession" x-cloak class="mx-auto max-w-3xl space-y-6 py-4" data-ai-session-loading aria-busy="true">
                    <div class="flex justify-end">
                        <div class="h-10 w-48 animate-pulse rounded-2xl bg-zinc-200/70 dark:bg-zinc-800/70"></div>
                    </div>
                    <div class="flex items-start gap-3">
                        <div class="h-7 w-7 shrink-0 animate-pulse rounded-lg bg-zinc-200/70 dark:bg-zinc-800/70"></div>
                        <div class="flex-1 space-y-2 pt-1">
                            <div class="h-3.5 w-3/4 animate-pulse rounded bg-zinc-200/70 dark:bg-zinc-800/70"></div>
                            <div class="h-3.5 w-1/2 animate-pulse rounded bg-zinc-200/60 dark:bg-zinc-800/60"></div>
                        </div>
                    </div>
                </div>

                {{-- Messages List --}}
                <div class="mx-auto max-w-3xl space-y-6">
                    <template x-for="(msg, index) in messages" :key="index">
                        <div class="flex flex-col gap-2">
                            {{-- User Message (with hover Edit & Re-Run branching) --}}
                            <template x-if="msg.role === 'user'">
                                <div class="group/user flex items-start justify-end gap-2.5">
                                    <button
                                        x-show="editingMessageIndex !== index && !isStreaming"
                                        type="button"
                                        @click="startEditMessage(index)"
                                        data-ai-edit-message
                                        class="mt-2 cursor-pointer rounded-lg p-1.5 text-zinc-400 opacity-0 transition group-hover/user:opacity-100 focus:opacity-100 hover:bg-zinc-200/60 hover:text-zinc-700 dark:text-zinc-500 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                                        title="Edit & re-run from this message" aria-label="Edit message"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z" />
                                        </svg>
                                    </button>
                                    <div class="max-w-[85%] rounded-2xl rounded-tr-xs bg-zinc-200/80 px-4 py-2.5 text-xs leading-relaxed text-zinc-900 shadow-2xs sm:text-sm dark:bg-zinc-800/90 dark:text-zinc-100">
                                        <div x-show="msg.attachments && msg.attachments.length > 0" x-cloak class="mb-1.5 flex flex-wrap gap-1.5">
                                            <template x-for="(att, aIdx) in (msg.attachments || [])" :key="att.name + aIdx">
                                                <div class="inline-flex items-center gap-1 rounded-full bg-white/75 px-2 py-0.5 text-[10px] font-medium text-zinc-700 dark:bg-zinc-900/70 dark:text-zinc-200">
                                                    <template x-if="att.kind === 'image' && att.url">
                                                        <img :src="att.url" :alt="att.name" class="h-3.5 w-3.5 rounded-full object-cover" />
                                                    </template>
                                                    <template x-if="att.kind !== 'image' || !att.url">
                                                        <svg class="h-3 w-3 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                                                        </svg>
                                                    </template>
                                                    <span class="max-w-[120px] truncate" x-text="att.name"></span>
                                                </div>
                                            </template>
                                        </div>
                                        <template x-if="editingMessageIndex === index">
                                            <div class="w-72 space-y-2 sm:w-96">
                                                <textarea
                                                    rows="3"
                                                    x-model="editingMessageText"
                                                    @keydown.escape.prevent="cancelEditMessage()"
                                                    class="w-full resize-y rounded-xl border border-zinc-300 bg-white px-3 py-2 text-xs text-zinc-900 focus:border-amber-500 focus:outline-none sm:text-sm dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                                                ></textarea>
                                                <div class="flex items-center justify-end gap-1.5">
                                                    <button type="button" @click="cancelEditMessage()" class="cursor-pointer rounded-lg px-2.5 py-1 text-[11px] font-medium text-zinc-600 hover:bg-zinc-300/60 dark:text-zinc-300 dark:hover:bg-zinc-700">Cancel</button>
                                                    <button type="button" @click="submitEditedMessage(index)" :disabled="!editingMessageText.trim() || isStreaming" class="cursor-pointer rounded-lg bg-zinc-900 px-2.5 py-1 text-[11px] font-semibold text-white hover:bg-zinc-800 disabled:opacity-40 dark:bg-amber-500 dark:text-amber-950">Save &amp; Submit</button>
                                                </div>
                                            </div>
                                        </template>
                                        <template x-if="editingMessageIndex !== index">
                                            <div class="whitespace-pre-wrap font-sans" x-text="msg.content"></div>
                                        </template>
                                    </div>
                                    <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-zinc-200/90 text-xs font-semibold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300">
                                        <span x-text="adminUser.name ? adminUser.name.charAt(0).toUpperCase() : 'A'"></span>
                                    </div>
                                </div>
                            </template>

                            {{-- Assistant Message --}}
                            <template x-if="msg.role === 'assistant'">
                                <div class="flex items-start gap-3">
                                    <div class="mt-0.5 flex h-7 w-7 shrink-0 items-center justify-center overflow-hidden rounded-lg bg-zinc-100 text-amber-500 dark:bg-zinc-800 dark:text-amber-400">
                                        @if (! empty($assistantLogoUrl ?? null))
                                            <img src="{{ $assistantLogoUrl }}" alt="{{ ($schoolName ?? 'School') }} logo" class="h-7 w-7 object-contain" />
                                        @else
                                        <div class="wolf-persona relative h-4.5 w-4.5" :data-motion="msg.typing ? 'thinking' : 'speaking'">
                                            <svg class="h-full w-full" viewBox="0 0 120 120" fill="none" focusable="false" data-wolf-mark>
                                                <circle class="wolf-circle" cx="60" cy="60" r="30" fill="currentColor"/>
                                                <g class="wolf-spark">
                                                    <path d="M60 16 L68 52 L104 60 L68 68 L60 104 L52 68 L16 60 L52 52Z" fill="currentColor"/>
                                                    <path d="M60 36 L64 56 L84 60 L64 64 L60 84 L56 64 L36 60 L56 56Z" fill="var(--wolf-inner, #ffffff)" opacity=".35"/>
                                                </g>
                                                <g class="wolf-head">
                                                    <g class="wolf-ear wolf-ear-left">
                                                        <path d="M22 52 18 14 45 35 37 50Z" fill="currentColor" />
                                                        <path d="M24 26 36 37 27 44Z" fill="var(--wolf-inner, #ffffff)" opacity=".65" />
                                                    </g>
                                                    <g class="wolf-ear wolf-ear-right">
                                                        <path d="M98 52 102 14 75 35 83 50Z" fill="currentColor" />
                                                        <path d="M96 26 84 37 93 44Z" fill="var(--wolf-inner, #ffffff)" opacity=".65" />
                                                    </g>
                                                    <path d="M24 51 46 33 60 40 53 64 39 55 34 66 18 59Z" fill="currentColor" />
                                                    <path d="M96 51 74 33 60 40 67 64 81 55 86 66 102 59Z" fill="currentColor" />
                                                    <path d="M46 35 60 40 74 35 65 69 60 79 55 69Z" fill="currentColor" opacity=".65" />
                                                    <path d="M18 64 33 69 42 65 51 77 52 91 32 81Z M102 64 87 69 78 65 69 77 68 91 88 81Z" fill="currentColor" opacity=".8" />
                                                    <g class="wolf-muzzle">
                                                        <path d="M44 68 57 80 63 80 76 68 65 95 60 103 55 95Z" fill="currentColor" />
                                                        <path d="M53 80 67 80 60 87Z" fill="var(--wolf-inner, #ffffff)" />
                                                    </g>
                                                    <path d="M39 58 49 63 41 63Z M81 58 71 63 79 63Z" fill="var(--wolf-inner, #ffffff)" />
                                                </g>
                                            </svg>
                                        </div>
                                        @endif
                                    </div>

                                    <div class="min-w-0 flex-1 space-y-2.5">
                                        {{-- Unified Quiet Thought & Activity Trace ("Thinking 0.8s" -> "Thought for 3s") --}}
                                        <div x-show="hasTrace(msg)" class="space-y-2.5">
                                            <button
                                                type="button"
                                                @click="msg.traceOpen = !(msg.traceOpen !== false)"
                                                class="group inline-flex cursor-pointer items-center gap-2 rounded-lg py-0.5 text-[13px] font-medium text-zinc-500 transition hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200"
                                                :aria-expanded="msg.traceOpen !== false"
                                            >
                                                <svg
                                                    class="h-3.5 w-3.5 shrink-0 text-zinc-400 transition-transform duration-200 group-hover:text-zinc-600 dark:text-zinc-500 dark:group-hover:text-zinc-300"
                                                    :class="msg.traceOpen === false ? '-rotate-90' : ''"
                                                    viewBox="0 0 24 24"
                                                    fill="none"
                                                    stroke="currentColor"
                                                    stroke-width="2"
                                                    stroke-linecap="round"
                                                    stroke-linejoin="round"
                                                >
                                                    <path d="m6 9 6 6 6-6" />
                                                </svg>
                                                <span
                                                    :class="(msg.typing && !msg.content) ? 'echo-thinking-shimmer' : 'text-zinc-500 dark:text-zinc-400'"
                                                    x-text="(msg.typing && !msg.content) ? 'Thinking' : ('Thought for ' + (msg.thinkingMs || msg.elapsedSeconds || 1) + 's')"
                                                ></span>
                                                <span
                                                    x-show="msg.typing && !msg.content"
                                                    class="font-mono text-xs tabular-nums text-zinc-400 dark:text-zinc-500"
                                                    x-text="msg.elapsedLabel || '0.1s'"
                                                ></span>
                                            </button>

                                            <div x-show="msg.traceOpen !== false" class="pl-0.5">
                                                <template x-for="(step, sIdx) in traceSteps(msg)" :key="step.id || sIdx">
                                                    @include('filament.pages.ai-chat-step-item')
                                                </template>

                                                {{-- Reasoning notes tucked cleanly onto the same vertical rail --}}
                                                <div x-show="msg.thinking" class="echo-trace-step flex items-stretch gap-3">
                                                    <div class="flex w-4 shrink-0 flex-col items-center">
                                                        <div class="flex h-5 w-4 shrink-0 items-center justify-center text-zinc-500 dark:text-zinc-400">
                                                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                                                                <path d="M9.937 15.5A2 2 0 0 0 8.5 14.063l-6.135-1.582a.5.5 0 0 1 0-.962L8.5 9.936A2 2 0 0 0 9.937 8.5l1.582-6.135a.5.5 0 0 1 .963 0L14.063 8.5A2 2 0 0 0 15.5 9.937l6.135 1.581a.5.5 0 0 1 0 .964L15.5 14.063a2 2 0 0 0-1.437 1.437l-1.582 6.135a.5.5 0 0 1-.963 0z" />
                                                            </svg>
                                                        </div>
                                                    </div>
                                                    <div class="min-w-0 flex-1 pb-0.5">
                                                        <p class="whitespace-pre-wrap text-xs leading-relaxed text-zinc-500 dark:text-zinc-400" x-text="msg.thinking"></p>
                                                    </div>
                                                </div>

                                                <div x-show="msg.activity?.hasStaging" class="mt-2 flex items-center gap-1.5 pl-7 text-[11px] text-zinc-500 dark:text-zinc-400">
                                                    <svg class="h-3 w-3 text-emerald-500" viewBox="0 0 20 20" fill="currentColor">
                                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                                                    </svg>
                                                    <span>Safety checks active</span>
                                                </div>
                                            </div>
                                        </div>

                                        {{-- Theme-aware Staged Approval Card --}}
                                        <template x-for="action in getActionsForMessage(msg, index)" :key="action.id">
                                            <div class="my-3 overflow-hidden rounded-2xl border border-zinc-200/90 bg-white text-zinc-900 shadow-sm dark:border-zinc-800 dark:bg-zinc-900/95 dark:text-zinc-100">
                                                {{-- Card Header --}}
                                                <div class="flex items-center justify-between border-b border-zinc-200/80 px-4 py-3 sm:px-5 dark:border-zinc-800">
                                                    <div class="flex min-w-0 items-center gap-2.5">
                                                        <h3 class="truncate text-xs font-semibold tracking-tight text-zinc-900 sm:text-sm dark:text-white" x-text="action.title"></h3>
                                                        {{-- Dynamic Status Pill --}}
                                                        <span
                                                            x-show="action.status === 'pending'"
                                                            class="inline-flex shrink-0 items-center rounded-full bg-amber-500/10 px-2 py-0.5 text-[10px] font-medium text-amber-700 ring-1 ring-amber-500/25 ring-inset dark:text-amber-300"
                                                        >
                                                            Needs you
                                                        </span>
                                                        <span
                                                            x-show="action.status === 'executing' || action._loading || actionLoading[action.id]"
                                                            class="inline-flex shrink-0 items-center gap-1 rounded-full bg-blue-500/10 px-2 py-0.5 text-[10px] font-medium text-blue-700 ring-1 ring-blue-500/25 ring-inset dark:text-blue-300"
                                                        >
                                                            <span class="h-1.5 w-1.5 animate-pulse rounded-full bg-blue-500"></span>
                                                            Executing
                                                        </span>
                                                        <span
                                                            x-show="action.status === 'executed'"
                                                            class="inline-flex shrink-0 items-center rounded-full bg-emerald-500/10 px-2 py-0.5 text-[10px] font-medium text-emerald-700 ring-1 ring-emerald-500/25 ring-inset dark:text-emerald-300"
                                                        >
                                                            Completed
                                                        </span>
                                                        <span
                                                            x-show="action.status === 'rejected'"
                                                            class="inline-flex shrink-0 items-center rounded-full bg-red-500/10 px-2 py-0.5 text-[10px] font-medium text-red-700 ring-1 ring-red-500/25 ring-inset dark:text-red-300"
                                                        >
                                                            Rejected
                                                        </span>
                                                        <span
                                                            x-show="action.status === 'expired' || action.status === 'failed'"
                                                            class="inline-flex shrink-0 items-center rounded-full bg-zinc-100 px-2 py-0.5 text-[10px] font-medium text-zinc-600 ring-1 ring-zinc-300/60 ring-inset dark:bg-zinc-800 dark:text-zinc-400 dark:ring-zinc-700"
                                                            x-text="action.status === 'expired' ? 'Expired' : 'Failed'"
                                                        ></span>
                                                    </div>

                                                    <div class="flex items-center gap-1 text-zinc-400">
                                                        <button
                                                            type="button"
                                                            @click="action._collapsed = !action._collapsed"
                                                            class="rounded-md p-1 transition hover:bg-zinc-100 hover:text-zinc-700 dark:hover:bg-zinc-800 dark:hover:text-white"
                                                            :title="action._collapsed ? 'Expand details' : 'Collapse details'" :aria-label="action._collapsed ? 'Expand details' : 'Collapse details'"
                                                        >
                                                            <svg class="h-4 w-4 transition-transform duration-150" :class="action._collapsed ? '-rotate-90' : ''" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                                                            </svg>
                                                        </button>
                                                    </div>
                                                </div>

                                                {{-- Card Body --}}
                                                <div x-show="!action._collapsed" class="space-y-3.5 p-4 sm:p-5">
                                                    {{-- Interactive Exam Draft Artifact Banner --}}
                                                    <template x-if="action.examDraft">
                                                        <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-500/25 bg-amber-500/6 px-3.5 py-2.5 dark:border-amber-400/20 dark:bg-amber-400/8" data-ai-exam-artifact-card>
                                                            <div class="flex min-w-0 items-center gap-2.5">
                                                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-amber-500/15 text-amber-600 dark:bg-amber-400/15 dark:text-amber-300">
                                                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                                                    </svg>
                                                                </span>
                                                                <div class="min-w-0">
                                                                    <div class="flex items-center gap-1.5">
                                                                        <p class="truncate text-xs font-semibold text-zinc-900 dark:text-zinc-100" x-text="action.examDraft.title"></p>
                                                                        <span x-show="(action.examDraft.revision || 1) > 1" class="rounded-full bg-zinc-200/80 px-1.5 py-px font-mono text-[10px] text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300" x-text="'v' + action.examDraft.revision"></span>
                                                                    </div>
                                                                    <p class="text-[11px] text-zinc-500 dark:text-zinc-400" x-text="action.examDraft.questionCount + ' items · ' + action.examDraft.totalPoints + ' pts · ' + action.examDraft.durationMinutes + ' min · ' + (action.examDraft.term || 'Midterm')"></p>
                                                                </div>
                                                            </div>
                                                            <div class="flex shrink-0 items-center gap-1.5">
                                                                <button
                                                                    type="button"
                                                                    @click="openExamPreview(action)"
                                                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-zinc-900 px-2.5 py-1.5 text-[11px] font-medium text-white transition hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-white"
                                                                >
                                                                    <span x-text="examPreviewOpen && examPreviewActionId === action.id ? 'Preview Open' : (action.status === 'pending' ? 'Preview & Edit Exam' : 'View Exam Preview')"></span>
                                                                    <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                                                    </svg>
                                                                </button>
                                                                <a
                                                                    x-show="action.status === 'executed' && action.examDraft.editorUrl"
                                                                    :href="action.examDraft.editorUrl"
                                                                    target="_top"
                                                                    class="inline-flex items-center gap-1 rounded-lg border border-emerald-500/35 bg-emerald-500/10 px-2.5 py-1.5 text-[11px] font-semibold text-emerald-700 transition hover:bg-emerald-500/20 dark:text-emerald-300"
                                                                >
                                                                    <span>Open Editor</span>
                                                                </a>
                                                            </div>
                                                        </div>
                                                    </template>

                                                     {{-- Interactive Study Deck Draft Banner --}}
                                                     <template x-if="action.studyDeckDraft">
                                                         <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-500/25 bg-amber-500/6 px-3.5 py-2.5 dark:border-amber-400/20 dark:bg-amber-400/8" data-ai-study-deck-artifact-card>
                                                             <div class="flex min-w-0 items-center gap-2.5">
                                                                 <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-amber-500/15 text-amber-600 dark:bg-amber-400/15 dark:text-amber-300">
                                                                     <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                                         <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                                                                     </svg>
                                                                 </span>
                                                                 <div class="min-w-0">
                                                                     <div class="flex items-center gap-1.5">
                                                                         <p class="truncate text-xs font-semibold text-zinc-900 dark:text-zinc-100" x-text="action.studyDeckDraft.title"></p>
                                                                         <span x-show="(action.studyDeckDraft.revision || 1) > 1" class="rounded-full bg-zinc-200/80 px-1.5 py-px font-mono text-[10px] text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300" x-text="'v' + action.studyDeckDraft.revision"></span>
                                                                     </div>
                                                                     <p class="text-[11px] text-zinc-500 dark:text-zinc-400" x-text="action.studyDeckDraft.cardCount + ' cards · ' + action.studyDeckDraft.practiceCardCount + ' practice-ready · ' + (action.studyDeckDraft.subject || 'General')"></p>
                                                                 </div>
                                                             </div>
                                                             <div class="flex shrink-0 items-center gap-1.5">
                                                                 <button
                                                                     type="button"
                                                                     @click="openStudyDeckPreview(action)"
                                                                     class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-zinc-900 px-2.5 py-1.5 text-[11px] font-medium text-white transition hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-white"
                                                                 >
                                                                     <span x-text="studyDeckPreviewOpen && studyDeckPreviewActionId === action.id ? 'Preview Open' : (action.status === 'pending' ? 'Preview & Edit Deck' : 'View Deck Preview')"></span>
                                                                     <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                         <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                                                                     </svg>
                                                                 </button>
                                                                 <a
                                                                     x-show="action.status === 'executed' && action.studyDeckDraft.editorUrl"
                                                                     :href="action.studyDeckDraft.editorUrl"
                                                                     target="_top"
                                                                     class="inline-flex items-center gap-1 rounded-lg border border-emerald-500/35 bg-emerald-500/10 px-2.5 py-1.5 text-[11px] font-semibold text-emerald-700 transition hover:bg-emerald-500/20 dark:text-emerald-300"
                                                                 >
                                                                     <span>Open Editor</span>
                                                                 </a>
                                                             </div>
                                                         </div>
                                                     </template>

                                                     {{-- Interactive Non-Exam Artifact Banner (Announcements, Assignments, Reports) --}}
                                                     <template x-if="action.artifactDraft">
                                                         <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-amber-500/25 bg-amber-500/6 px-3.5 py-2.5 dark:border-amber-400/20 dark:bg-amber-400/8" data-ai-artifact-card>
                                                             <div class="flex min-w-0 items-center gap-2.5">
                                                                 <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-xl bg-amber-500/15 text-amber-600 dark:bg-amber-400/15 dark:text-amber-300">
                                                                     <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                                                         <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                                                                     </svg>
                                                                 </span>
                                                                 <div class="min-w-0">
                                                                     <div class="flex items-center gap-1.5">
                                                                         <p class="truncate text-xs font-semibold text-zinc-900 dark:text-zinc-100" x-text="action.artifactDraft.title"></p>
                                                                         <span x-show="(action.artifactDraft.revision || 1) > 1" class="rounded-full bg-zinc-200/80 px-1.5 py-px font-mono text-[10px] text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300" x-text="'v' + action.artifactDraft.revision"></span>
                                                                     </div>
                                                                     <p class="text-[11px] capitalize text-zinc-500 dark:text-zinc-400" x-text="action.artifactDraft.kind + ' draft'"></p>
                                                                 </div>
                                                             </div>
                                                             <div class="flex shrink-0 items-center gap-1.5">
                                                                 <button
                                                                     type="button"
                                                                     @click="openArtifactPreview(action)"
                                                                     class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-zinc-900 px-2.5 py-1.5 text-[11px] font-medium text-white transition hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-white"
                                                                 >
                                                                     <span x-text="artifactPreviewOpen && artifactPreviewActionId === action.id ? 'Preview Open' : 'Preview & Edit Draft'"></span>
                                                                 </button>
                                                             </div>
                                                         </div>
                                                     </template>

                                                     <p class="text-xs leading-relaxed text-zinc-600 dark:text-zinc-300" x-text="action.summary"></p>

                                                    {{-- Pending Review Panel --}}
                                                    <div x-show="action.status === 'pending'" class="rounded-xl border border-zinc-200/80 bg-zinc-50/70 p-3.5 dark:border-zinc-800 dark:bg-zinc-950/60">
                                                        <div class="flex items-center justify-between gap-2 border-b border-zinc-200/80 pb-2.5 dark:border-zinc-800">
                                                            <div class="flex min-w-0 items-center gap-2">
                                                                <svg class="h-4 w-4 shrink-0" :class="action.impact?.level === 'high' ? 'text-red-500 dark:text-red-400' : 'text-zinc-500 dark:text-zinc-400'" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"/>
                                                                </svg>
                                                                <span class="text-xs font-semibold text-zinc-900 sm:text-sm dark:text-white">Needs your approval</span>
                                                            </div>
                                                            <span
                                                                x-show="action.impact?.level === 'high'"
                                                                x-cloak
                                                                class="shrink-0 rounded-md border border-red-500/30 bg-red-500/10 px-2 py-0.5 text-[10px] font-medium text-red-600 dark:text-red-400"
                                                                x-text="action.impact?.label"
                                                            ></span>
                                                        </div>

                                                        <p class="mt-2 text-xs leading-relaxed text-zinc-600 dark:text-zinc-300">
                                                            Echo prepared this change for your review. Nothing is saved to the workspace until you approve.
                                                        </p>
                                                        <p
                                                            x-show="autoApprove && action.impact?.level === 'high'"
                                                            x-cloak
                                                            class="mt-1 text-[11px] font-medium text-amber-700 dark:text-amber-300"
                                                        >
                                                            Auto-approve is skipped for high-impact operations; manual confirmation is required.
                                                        </p>
                                                        <p
                                                            x-show="action.impact?.level === 'high'"
                                                            x-cloak
                                                            class="mt-1 text-[11px] font-medium text-red-600 dark:text-red-400"
                                                            x-text="action.impact?.note"
                                                        ></p>

                                                        {{-- Verified Policy Checks Badge & List --}}
                                                        <template x-if="action.policy">
                                                            <div class="mt-2.5 rounded-lg border border-emerald-500/20 bg-emerald-500/5 p-2.5 text-xs">
                                                                <div class="flex items-center gap-1.5 font-medium text-emerald-700 dark:text-emerald-400">
                                                                    <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor">
                                                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                                                                    </svg>
                                                                    <span>Safety checks passed</span>
                                                                </div>
                                                                <template x-if="action.policyChecks && action.policyChecks.length > 0">
                                                                    <div class="mt-2 space-y-1.5 ps-5 text-[11px] text-zinc-500 dark:text-zinc-400">
                                                                        <template x-for="chk in action.policyChecks" :key="chk.label">
                                                                            <div class="group flex items-start justify-between gap-3" :title="chk.explanation || chk.label">
                                                                                <div class="flex items-center gap-1.5">
                                                                                    <span class="shrink-0 font-bold text-emerald-600 dark:text-emerald-400">✓</span>
                                                                                    <span class="font-medium text-zinc-700 dark:text-zinc-300" x-text="chk.label"></span>
                                                                                </div>
                                                                                <template x-if="chk.explanation">
                                                                                    <span class="max-w-[280px] shrink-0 text-right text-[10px] italic text-zinc-400 transition-colors group-hover:text-zinc-600 dark:text-zinc-500 dark:group-hover:text-zinc-300" x-text="chk.explanation"></span>
                                                                                </template>
                                                                            </div>
                                                                        </template>
                                                                    </div>
                                                                </template>
                                                            </div>
                                                        </template>

                                                        {{-- Changes Diff Table --}}
                                                        <div x-show="action.changes && action.changes.length > 0" class="mt-2.5 overflow-x-auto rounded-lg border border-zinc-200/80 bg-white p-2.5 dark:border-zinc-800 dark:bg-zinc-900/90">
                                                            <table class="w-full text-left text-xs">
                                                                <thead>
                                                                    <tr class="border-b border-zinc-200/80 text-[11px] text-zinc-500 dark:border-zinc-800">
                                                                        <th class="pe-2 pb-1.5 font-medium">Field</th>
                                                                        <th class="px-2 pb-1.5 font-medium">Current</th>
                                                                        <th class="ps-2 pb-1.5 font-medium text-amber-600 dark:text-amber-400">Proposed</th>
                                                                    </tr>
                                                                </thead>
                                                                <tbody class="divide-y divide-zinc-100 font-mono text-[11px] dark:divide-zinc-800/60">
                                                                    <template x-for="change in action.changes" :key="change.field">
                                                                        <tr>
                                                                            <td class="pe-2 py-1.5 font-sans font-medium text-zinc-700 dark:text-zinc-300" x-text="change.field"></td>
                                                                            <td class="px-2 py-1.5 text-zinc-400 dark:text-zinc-500" x-text="change.before || '—'"></td>
                                                                            <td class="ps-2 py-1.5 font-semibold text-amber-700 dark:text-amber-300" x-text="change.after"></td>
                                                                        </tr>
                                                                    </template>
                                                                </tbody>
                                                            </table>
                                                        </div>

                                                        {{-- Inline Instruction / Clarification Bar --}}
                                                        <div class="mt-3 flex items-center gap-2">
                                                            <input
                                                                type="text"
                                                                x-model="action._inlineAnswer"
                                                                @keydown.enter.stop.prevent="sendAdjustment(action)"
                                                                placeholder="Type adjustments or instructions for Echo..."
                                                                class="flex-1 rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs text-zinc-900 placeholder:text-zinc-400 focus:border-zinc-400 focus:outline-none focus-visible:ring-2 focus-visible:ring-amber-500/50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-100 dark:placeholder:text-zinc-500 dark:focus:border-zinc-500"
                                                            />
                                                            <button
                                                                type="button"
                                                                @click.stop.prevent="sendAdjustment(action)"
                                                                :disabled="!action._inlineAnswer || !action._inlineAnswer.trim() || isStreaming"
                                                                class="cursor-pointer rounded-lg border border-zinc-200 bg-zinc-100 px-3 py-1.5 text-xs font-medium text-zinc-700 transition hover:bg-zinc-200 hover:text-zinc-900 disabled:cursor-not-allowed disabled:opacity-40 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700 dark:hover:text-white"
                                                            >
                                                                Send
                                                            </button>
                                                        </div>

                                                        {{-- Error Alert --}}
                                                        <div x-show="action.error" class="mt-2.5 rounded-lg border border-red-500/30 bg-red-500/10 p-2 text-xs text-red-700 dark:text-red-300">
                                                            <span class="font-medium">Error:</span> <span x-text="action.error"></span>
                                                        </div>

                                                        {{-- Action Buttons --}}
                                                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-zinc-200/80 pt-2.5 dark:border-zinc-800">
                                                            <div class="flex items-center gap-2">
                                                                <span class="text-[11px] text-zinc-500" x-text="expiresInLabel(action) || 'Approval window closed'"></span>
                                                                <template x-if="!action.nonce && action.status === 'pending'">
                                                                    <span class="rounded border border-amber-500/30 bg-amber-500/10 px-2 py-0.5 text-[10px] text-amber-700 dark:text-amber-300">
                                                                        Window expired
                                                                    </span>
                                                                </template>
                                                            </div>
                                                            <div class="flex items-center gap-2">
                                                                <button
                                                                    type="button"
                                                                    @click.stop.prevent="rejectAction(action)"
                                                                    :disabled="action._loading || actionLoading[action.id] || isStreaming"
                                                                    class="cursor-pointer rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-medium text-zinc-700 transition hover:bg-zinc-100 hover:text-zinc-900 active:scale-95 disabled:cursor-not-allowed disabled:opacity-50 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300 dark:hover:bg-zinc-700 dark:hover:text-white"
                                                                >
                                                                    <span x-text="(action._loading || actionLoading[action.id]) ? 'Rejecting...' : 'Reject'"></span>
                                                                </button>
                                                                <button
                                                                    type="button"
                                                                    @click.stop.prevent="approveAction(action)"
                                                                    :disabled="action._loading || actionLoading[action.id] || isStreaming"
                                                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-zinc-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-zinc-800 active:scale-95 disabled:cursor-not-allowed disabled:opacity-50 dark:bg-amber-500 dark:text-amber-950 dark:hover:bg-amber-400"
                                                                >
                                                                    <svg x-show="action._loading || actionLoading[action.id]" class="h-3.5 w-3.5 animate-spin" fill="none" viewBox="0 0 24 24">
                                                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                                                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path>
                                                                    </svg>
                                                                    <span x-text="(action._loading || actionLoading[action.id]) ? 'Executing...' : 'Approve & Execute'"></span>
                                                                </button>
                                                            </div>
                                                        </div>
                                                    </div>

                                                    {{-- Executed Successfully --}}
                                                    <div x-show="action.status === 'executed'" class="space-y-2.5 text-xs">
                                                        <div class="flex items-start justify-between gap-3">
                                                            <div class="flex min-w-0 items-start gap-2.5">
                                                                <svg class="mt-0.5 h-4 w-4 shrink-0 text-emerald-500 dark:text-emerald-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                    <circle cx="12" cy="12" r="9" />
                                                                    <path d="m9 12 2 2 4-4" stroke-linecap="round" stroke-linejoin="round"/>
                                                                </svg>
                                                                <div class="min-w-0">
                                                                    <span class="font-medium text-emerald-700 dark:text-emerald-300">Change saved to the workspace</span>
                                                                    <p class="mt-1 font-mono text-xs text-emerald-600 dark:text-emerald-400" x-text="action.result || 'Execution completed successfully'"></p>
                                                                </div>
                                                            </div>
                                                        </div>

                                                        <div x-show="continuationActionId === action.id" x-cloak class="flex items-center justify-between gap-2 rounded-lg border border-emerald-500/25 bg-emerald-500/8 px-3 py-1.5 text-[11px] text-emerald-700 dark:text-emerald-300">
                                                            <span class="font-medium">Continuing to next step with Echo...</span>
                                                            <button
                                                                type="button"
                                                                @click.stop.prevent="cancelAutoProceed()"
                                                                class="cursor-pointer rounded-md bg-white px-2 py-0.5 text-[11px] font-medium text-zinc-700 ring-1 ring-zinc-200 transition hover:bg-zinc-50 dark:bg-zinc-900 dark:text-zinc-200 dark:ring-zinc-700"
                                                            >
                                                                Cancel
                                                            </button>
                                                        </div>

                                                        <div x-show="!autoApprove && continuationActionId !== action.id && !isStreaming && hasRemainingMultiStepWork(action)" x-cloak class="flex justify-end pt-0.5">
                                                            <button
                                                                type="button"
                                                                @click.stop.prevent="manualContinue(action)"
                                                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg border border-zinc-200 bg-zinc-50 px-2.5 py-1 text-[11px] font-medium text-zinc-700 transition hover:border-emerald-500/40 hover:bg-emerald-50/60 hover:text-emerald-700 active:scale-95 dark:border-zinc-700/80 dark:bg-zinc-800/70 dark:text-zinc-300 dark:hover:border-emerald-500/50 dark:hover:bg-zinc-800 dark:hover:text-emerald-300"
                                                            >
                                                                <span>Proceed to next steps with Echo</span>
                                                                <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                                                                </svg>
                                                            </button>
                                                        </div>
                                                    </div>

                                                    {{-- Rejected --}}
                                                    <div x-show="action.status === 'rejected'" class="flex items-start gap-2.5 text-xs">
                                                        <svg class="mt-0.5 h-4 w-4 shrink-0 text-red-500 dark:text-red-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                            <circle cx="12" cy="12" r="9" />
                                                            <path d="m15 9-6 6M9 9l6 6" stroke-linecap="round" stroke-linejoin="round"/>
                                                        </svg>
                                                        <div class="min-w-0">
                                                            <span class="font-medium text-red-700 dark:text-red-300">Action rejected by administrator</span>
                                                            <p class="mt-0.5 text-[11px] text-zinc-500 dark:text-zinc-400">The change was discarded and nothing was saved.</p>
                                                        </div>
                                                    </div>

                                                    {{-- Expired --}}
                                                    <div x-show="action.status === 'expired'" class="flex items-start gap-2.5 text-xs">
                                                        <svg class="mt-0.5 h-4 w-4 shrink-0 text-amber-500 dark:text-amber-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                            <circle cx="12" cy="12" r="9" />
                                                            <path d="M12 8v4l2.5 2.5" stroke-linecap="round" stroke-linejoin="round"/>
                                                        </svg>
                                                        <div class="min-w-0">
                                                            <span class="font-medium text-amber-700 dark:text-amber-300">Approval window expired</span>
                                                            <p class="mt-0.5 text-[11px] text-zinc-500 dark:text-zinc-400">The approval window lapsed before this was reviewed. Ask Echo to prepare this action again.</p>
                                                        </div>
                                                    </div>

                                                    {{-- Failed --}}
                                                    <div x-show="action.status === 'failed'" class="flex items-start gap-2.5 text-xs">
                                                        <svg class="mt-0.5 h-4 w-4 shrink-0 text-red-500 dark:text-red-400" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                            <circle cx="12" cy="12" r="9" />
                                                            <line x1="15" y1="9" x2="9" y2="15" />
                                                            <line x1="9" y1="9" x2="15" y2="15" />
                                                        </svg>
                                                        <div class="min-w-0">
                                                            <span class="font-medium text-red-700 dark:text-red-300">Action execution failed</span>
                                                            <p class="mt-0.5 text-[11px] text-red-600 dark:text-red-400" x-text="action.error || 'Execution encountered an error'"></p>
                                                        </div>
                                                    </div>
                                                </div>

                                                {{-- Card Footer --}}
                                                <div class="flex items-center justify-between border-t border-zinc-200/80 bg-zinc-50/70 px-4 py-2 text-[11px] sm:px-5 dark:border-zinc-800/80 dark:bg-zinc-950/60">
                                                    <span class="text-zinc-500" x-text="(action.status === 'pending' ? 'Awaiting your approval' : (action.status === 'rejected' ? 'Stopped before any changes' : 'Completed'))"></span>
                                                    <span class="inline-flex items-center gap-1.5 text-zinc-500 dark:text-zinc-400">
                                                        <svg class="h-3 w-3 text-emerald-500 dark:text-emerald-400" viewBox="0 0 20 20" fill="currentColor">
                                                            <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd" />
                                                        </svg>
                                                        <span>Safety checks passed</span>
                                                    </span>
                                                </div>
                                            </div>
                                        </template>

                                        {{-- Message Body (Markdown formatted) with streaming cursor --}}
                                        <div x-show="msg.content" class="flex items-start">
                                            <div
                                                class="echo-markdown max-w-none pt-0.5 text-[14px] leading-[1.7] text-zinc-800 sm:text-[15px] dark:text-zinc-200"
                                                x-html="formatMarkdown(msg.content)"
                                            ></div>
                                            <span
                                                x-show="msg.typing"
                                                class="mt-1.5 ml-0.5 inline-block h-4 w-1.5 animate-pulse rounded-xs bg-amber-500"
                                                title="Generating..." aria-label="Generating..."
                                            ></span>
                                        </div>

                                        {{-- Admin Provider Recovery Bar (only on error replies) --}}
                                        <div
                                            x-show="isErrorReply(msg)"
                                            x-cloak
                                            class="mt-1 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-amber-500/25 bg-amber-500/8 px-3 py-2 text-[11px] text-zinc-600 dark:border-amber-400/20 dark:bg-amber-400/8 dark:text-zinc-300"
                                            data-ai-error-hint
                                        >
                                            <span>
                                                Provider could not complete this request (<span class="font-medium" x-text="providerLabel"></span> · <span class="font-mono text-[10px]" x-text="modelName"></span>).
                                            </span>
                                            <div class="flex items-center gap-2">
                                                <button
                                                    type="button"
                                                    @click="retryFromError(index)"
                                                    :disabled="isStreaming"
                                                    class="cursor-pointer rounded-lg bg-white px-2 py-0.5 font-medium text-zinc-800 shadow-2xs ring-1 ring-zinc-200 transition hover:bg-zinc-50 dark:bg-zinc-900 dark:text-zinc-100 dark:ring-zinc-700 dark:hover:bg-zinc-800"
                                                >
                                                    Retry
                                                </button>
                                                <a
                                                    :href="aiSettingsUrl"
                                                    target="_top"
                                                    class="font-semibold text-amber-700 underline underline-offset-2 hover:text-amber-800 dark:text-amber-300 dark:hover:text-amber-200"
                                                >
                                                    Check AI Settings
                                                </a>
                                            </div>
                                        </div>

                                        {{-- Generated Document / Table / CSV Artifact Card --}}
                                        <div
                                            x-show="!msg.typing && getMessageArtifact(msg)"
                                            x-cloak
                                            class="mt-1 flex flex-wrap items-center justify-between gap-2 rounded-xl border border-zinc-200/90 bg-white px-3 py-2 text-xs shadow-2xs dark:border-zinc-800 dark:bg-zinc-900/90"
                                            data-ai-message-artifact-card
                                        >
                                            <div class="min-w-0">
                                                <p class="truncate font-semibold text-zinc-900 dark:text-zinc-100" x-text="getMessageArtifact(msg)?.title || 'Generated Artifact'"></p>
                                                <p class="text-[10px] uppercase tracking-wider text-zinc-400 dark:text-zinc-500" x-text="getMessageArtifact(msg)?.kind || 'document'"></p>
                                            </div>
                                            <div class="flex shrink-0 items-center gap-1.5">
                                                <button type="button" @click="openMessageArtifact(msg)" class="cursor-pointer rounded-lg bg-zinc-900 px-2.5 py-1 text-[11px] font-medium text-white hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900">Open in Canvas</button>
                                            </div>
                                        </div>

                                        {{-- Message Actions (Copy, Listen, Regenerate, Feedback) --}}
                                        <div x-show="!msg.typing && msg.content" class="space-y-1.5 pt-0.5">
                                            <div class="flex flex-wrap items-center gap-2">
                                                <button
                                                    type="button"
                                                    @click="copyText(msg.content); copiedMessageId = msg.content; setTimeout(() => { if (copiedMessageId === msg.content) copiedMessageId = null }, 1500)"
                                                    class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[11px] text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-700 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-300"
                                                    title="Copy message" aria-label="Copy message"
                                                >
                                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 16H6a2 2 0 01-2-2V6a2 2 0 012-2h8a2 2 0 012 2v2m-6 12h8a2 2 0 002-2v-8a2 2 0 00-2-2h-8a2 2 0 00-2 2v8a2 2 0 002 2z" />
                                                    </svg>
                                                    <span x-text="copiedMessageId === msg.content ? 'Copied' : 'Copy'"></span>
                                                </button>

                                                <button
                                                    type="button"
                                                    @click="speakText(msg.content)"
                                                    class="inline-flex items-center gap-1 rounded px-1.5 py-0.5 text-[11px] text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-700 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-300"
                                                    :title="speakingContent === msg.content ? 'Stop speaking' : 'Read aloud with voice'" :aria-label="speakingContent === msg.content ? 'Stop speaking' : 'Read aloud with voice'"
                                                >
                                                    <svg x-show="speakingContent !== msg.content" class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.536 8.464a5 5 0 010 7.072m2.828-9.9a9 9 0 010 12.728M5.586 15H4a1 1 0 01-1-1v-4a1 1 0 011-1h1.586l4.707-4.707C10.923 3.663 12 4.109 12 5v14c0 .891-1.077 1.337-1.707.707L5.586 15z" />
                                                    </svg>
                                                    <svg x-show="speakingContent === msg.content" class="h-3.5 w-3.5 text-amber-500 animate-pulse" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 10a1 1 0 011-1h4a1 1 0 011 1v4a1 1 0 01-1 1h-4a1 1 0 01-1-1v-4z" />
                                                    </svg>
                                                    <span x-text="speakingContent === msg.content ? 'Speaking...' : 'Listen'"></span>
                                                </button>

                                                <button
                                                    x-show="index === messages.length - 1"
                                                    type="button"
                                                    @click="regenerateReply(index)"
                                                    :disabled="isStreaming"
                                                    class="inline-flex cursor-pointer items-center gap-1 rounded px-1.5 py-0.5 text-[11px] text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-700 disabled:cursor-not-allowed disabled:opacity-40 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-300"
                                                    title="Regenerate response" aria-label="Regenerate response"
                                                >
                                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15" />
                                                    </svg>
                                                    <span>Regenerate</span>
                                                </button>

                                                <template x-if="msg.id">
                                                    <div class="inline-flex items-center gap-1">
                                                        <button
                                                            type="button"
                                                            @click="submitMessageFeedback(msg, msg.feedback === 'up' ? null : 'up')"
                                                            data-ai-feedback-up
                                                            class="inline-flex cursor-pointer items-center rounded p-1 transition"
                                                            :class="msg.feedback === 'up' ? 'bg-emerald-500/12 text-emerald-600 dark:text-emerald-400' : 'text-zinc-500 hover:bg-zinc-100 hover:text-zinc-700 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-300'"
                                                            title="Helpful" aria-label="Helpful"
                                                        >
                                                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M14 9V5a3 3 0 00-3-3l-4 9v11h11.28a2 2 0 002-1.7l1.38-9a2 2 0 00-2-2.3H14zM7 22H4a2 2 0 01-2-2v-7a2 2 0 012-2h3" />
                                                            </svg>
                                                        </button>
                                                        <button
                                                            type="button"
                                                            @click="submitMessageFeedback(msg, msg.feedback === 'down' ? null : 'down')"
                                                            data-ai-feedback-down
                                                            class="inline-flex cursor-pointer items-center rounded p-1 transition"
                                                            :class="msg.feedback === 'down' ? 'bg-red-500/12 text-red-600 dark:text-red-400' : 'text-zinc-500 hover:bg-zinc-100 hover:text-zinc-700 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-300'"
                                                            title="Not helpful" aria-label="Not helpful"
                                                        >
                                                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                                                <path stroke-linecap="round" stroke-linejoin="round" d="M10 15v4a3 3 0 003 3l4-9V2H5.72a2 2 0 00-2 1.7l-1.38 9a2 2 0 002 2.3H10zM17 2h2.67A2.31 2.31 0 0122 4v7a2.31 2.31 0 01-2.33 2H17" />
                                                            </svg>
                                                        </button>
                                                    </div>
                                                </template>
                                            </div>

                                            <div x-show="msg.feedback === 'down'" x-cloak class="flex flex-wrap items-center gap-1.5">
                                                <span class="text-[10px] text-zinc-400 dark:text-zinc-500">What felt off?</span>
                                                <template x-for="reason in ['Too verbose', 'Inaccurate', 'Formatting', 'Missed context']" :key="reason">
                                                    <button
                                                        type="button"
                                                        @click="submitMessageFeedback(msg, 'down', reason)"
                                                        class="cursor-pointer rounded-full border px-2 py-0.5 text-[10px] transition"
                                                        :class="msg.feedbackNote === reason
                                                            ? 'border-red-500/40 bg-red-500/10 text-red-700 dark:text-red-300'
                                                            : 'border-zinc-200 text-zinc-500 hover:border-zinc-300 dark:border-zinc-700 dark:text-zinc-400'"
                                                        x-text="reason"
                                                    ></button>
                                                </template>
                                            </div>
                                        </div>

                                        {{-- Suggested Next Prompts (prefill only, never auto-send) --}}
                                        <div
                                            x-show="!msg.typing && msg.content && index === messages.length - 1 && !isErrorReply(msg) && getActionsForMessage(msg, index).length === 0 && followUpPrompts(msg, index).length > 0"
                                            x-cloak
                                            class="flex flex-wrap items-center gap-1.5 pt-1"
                                            data-ai-followups
                                        >
                                            <template x-for="(suggestion, sIdx) in followUpPrompts(msg, index)" :key="sIdx">
                                                <button
                                                    type="button"
                                                    @click="prefillPrompt(suggestion.prompt)"
                                                    class="cursor-pointer rounded-full border border-zinc-200/80 bg-white/80 px-2.5 py-1 text-[11px] font-medium text-zinc-600 transition hover:border-amber-500/40 hover:bg-amber-50/60 hover:text-zinc-900 dark:border-zinc-800 dark:bg-zinc-900/70 dark:text-zinc-400 dark:hover:border-amber-400/30 dark:hover:bg-amber-500/10 dark:hover:text-zinc-100"
                                                    x-text="suggestion.label"
                                                ></button>
                                            </template>
                                        </div>
                                    </div>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>
            </div>

            <button
                x-show="showNewMessages"
                x-cloak
                type="button"
                @click="pinnedToBottom = true; showNewMessages = false; scrollToBottom(true)"
                class="absolute bottom-28 left-1/2 z-20 -translate-x-1/2 rounded-full border border-zinc-200/90 bg-white px-3 py-1.5 text-xs font-medium text-zinc-700 shadow-md transition hover:bg-zinc-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200 dark:hover:bg-zinc-800"
            >
                New messages
            </button>

            {{-- Docked Floating Composer ---------------------------------------- --}}
            <div
                x-show="messages.length > 0 || isLoadingSession"
                x-cloak
                class="bg-gradient-to-t from-[#fafafa] via-[#fafafa]/95 to-transparent px-3 pb-3 pt-2 backdrop-blur-xs dark:from-zinc-950 dark:via-zinc-950/95"
            >
                <div class="mx-auto max-w-3xl">
                    <form @submit.prevent="sendMessage()" class="relative flex flex-col rounded-3xl border border-zinc-200/80 bg-white px-4 py-2.5 shadow-[0_2px_16px_-4px_rgba(0,0,0,0.06)] transition focus-within:border-zinc-300 dark:border-zinc-800/90 dark:bg-zinc-900/95 dark:focus-within:border-zinc-700">
                        @include('filament.pages.ai-chat-composer-menu')
                        <input
                            type="file"
                            x-ref="fileInput"
                            multiple
                            accept="image/png,image/jpeg,image/webp,image/gif,application/pdf,text/plain,text/csv,text/markdown,text/html,.doc,.docx,.xls,.xlsx,.ppt,.pptx"
                            class="hidden"
                            @change="addFiles($event.target.files); $event.target.value = ''"
                        />

                        {{-- Staged Attachment Chips --}}
                        <div x-show="attachments.length > 0" x-cloak class="mb-2 flex flex-wrap gap-1.5">
                            <template x-for="(att, aIdx) in attachments" :key="att.name + aIdx">
                                <div class="inline-flex max-w-[210px] items-center gap-1.5 rounded-full border border-zinc-200/80 bg-zinc-50 py-1 ps-1.5 pe-2 text-[11px] dark:border-zinc-700/80 dark:bg-zinc-800/80">
                                    <template x-if="att.kind === 'image' && att.url">
                                        <img :src="att.url" :alt="att.name" class="h-4 w-4 shrink-0 rounded-full object-cover" />
                                    </template>
                                    <template x-if="att.kind !== 'image'">
                                        <svg class="h-3.5 w-3.5 shrink-0 text-amber-500" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z" />
                                        </svg>
                                    </template>
                                    <span class="truncate font-medium text-zinc-700 dark:text-zinc-200" x-text="att.name"></span>
                                    <button
                                        type="button"
                                        @click="removeAttachment(aIdx)"
                                        class="cursor-pointer rounded-full p-0.5 text-zinc-400 transition hover:bg-zinc-200/70 hover:text-zinc-700 dark:hover:bg-zinc-700 dark:hover:text-zinc-200"
                                        title="Remove file" aria-label="Remove file"
                                    >
                                        <svg class="h-3 w-3" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                        </svg>
                                    </button>
                                </div>
                            </template>
                        </div>

                        <textarea
                            x-ref="composerInput"
                            x-model="inputMessage"
                            @keydown="handleKeyDown($event)"
                            @input="autoGrowTextarea($event); handleComposerInput($event)"
                            @paste="handlePaste($event)"
                            rows="2"
                            placeholder="Reply to Echo (or type / for commands, @ to mention)..."
                            class="w-full resize-none border-0 bg-transparent px-0 py-1 text-xs text-zinc-900 placeholder:text-zinc-400 focus:outline-none focus-visible:ring-0 focus:ring-0 sm:text-sm dark:text-zinc-100 dark:placeholder:text-zinc-500"
                        ></textarea>

                        <div x-show="attachmentError" x-cloak class="mb-2 rounded-xl bg-red-500/10 px-2.5 py-1.5 text-[11px] text-red-600 dark:text-red-400" x-text="attachmentError"></div>

                        {{-- Listening feedback banner (free browser dictation) --}}
                        <div x-show="isListening" x-cloak class="mb-2 flex items-center justify-between gap-2 rounded-xl border border-red-500/20 bg-red-500/5 px-2.5 py-1.5 text-xs text-red-500 dark:text-red-400">
                            <div class="flex items-center gap-2">
                                <span class="relative flex h-2 w-2">
                                    <span class="absolute inline-flex h-full w-full animate-ping rounded-full bg-red-400 opacity-75"></span>
                                    <span class="relative inline-flex h-2 w-2 rounded-full bg-red-500"></span>
                                </span>
                                <span class="font-medium animate-pulse">Listening... speak into your microphone</span>
                            </div>
                            <button
                                type="button"
                                @click.stop.prevent="toggleVoice()"
                                class="rounded-md bg-red-600 px-2 py-0.5 text-[11px] font-medium text-white shadow-xs hover:bg-red-700 dark:bg-red-500 dark:hover:bg-red-600"
                            >
                                Done
                            </button>
                        </div>

                        <div x-show="voiceError" x-cloak class="mb-2 flex items-start gap-2 rounded-xl border border-amber-200 bg-amber-50/90 p-2 text-xs text-amber-900 dark:border-amber-900/60 dark:bg-amber-950/40 dark:text-amber-200">
                            <svg class="h-4 w-4 shrink-0 text-amber-600 dark:text-amber-400 mt-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
                            </svg>
                            <div class="flex-1 leading-relaxed" x-text="voiceError"></div>
                            <button type="button" @click="voiceError = null" class="text-amber-600 hover:text-amber-800 dark:text-amber-400 dark:hover:text-amber-200">
                                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12" />
                                </svg>
                            </button>
                        </div>

                        <div class="flex items-center justify-between pt-1">
                            <div class="flex items-center gap-1.5 text-[11px] text-zinc-500 dark:text-zinc-400">
                                <button
                                    type="button"
                                    @click="$refs.fileInput.click()"
                                    :disabled="isStreaming || attachments.length >= 4"
                                    class="flex h-7 w-7 cursor-pointer items-center justify-center rounded-full text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-800 disabled:cursor-not-allowed disabled:opacity-40 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                                    title="Attach file or image (max 4)" aria-label="Attach file or image"
                                >
                                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M15.172 7l-6.586 6.586a2 2 0 102.828 2.828l6.414-6.586a4 4 0 00-5.656-5.656l-6.415 6.585a6 6 0 108.486 8.486L20.5 13" />
                                    </svg>
                                </button>
                                <button
                                    type="button"
                                    role="switch"
                                    :aria-checked="autoApprove"
                                    data-ai-auto-approve-toggle
                                    @click="toggleAutoApprove()"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-full border px-2 py-0.5 text-[11px] font-medium transition"
                                    :class="autoApprove
                                        ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:border-emerald-400/35 dark:bg-emerald-400/12 dark:text-emerald-300'
                                        : 'border-zinc-200/80 bg-zinc-100/70 text-zinc-500 hover:text-zinc-800 dark:border-zinc-700/80 dark:bg-zinc-800/70 dark:text-zinc-400 dark:hover:text-zinc-200'"
                                    :title="autoApprove ? 'Auto-approve is ON for standard changes (high-impact actions still ask)' : 'Turn on Auto-approve to run standard staged actions without clicking Approve each time'"
                                >
                                    <span
                                        class="relative inline-flex h-3.5 w-6 shrink-0 items-center rounded-full transition-colors"
                                        :class="autoApprove ? 'bg-emerald-500' : 'bg-zinc-300 dark:bg-zinc-700'"
                                    >
                                        <span
                                            class="inline-block h-2.5 w-2.5 rounded-full bg-white shadow-2xs transition-transform"
                                            :class="autoApprove ? 'translate-x-3' : 'translate-x-0.5'"
                                        ></span>
                                    </span>
                                    <span>Auto-approve</span>
                                </button>
                                <span class="hidden sm:inline" x-text="providerLabel + ' · ' + modelName"></span>
                            </div>

                            <div class="flex items-center gap-1.5">
                                {{-- Voice dictation button (free, runs in your browser) --}}
                                <button
                                    type="button"
                                    @click.stop.prevent="toggleVoice()"
                                    :disabled="isStreaming"
                                    class="relative flex h-7 w-7 cursor-pointer items-center justify-center rounded-full transition"
                                    :class="isListening ? 'bg-red-500 text-white shadow-md shadow-red-500/40 ring-2 ring-red-400/50' : 'text-zinc-500 hover:bg-zinc-100 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100'"
                                    :title="isListening ? 'Stop listening (Microphone active)' : 'Voice dictation (free, uses your browser microphone)'" :aria-label="isListening ? 'Stop listening (Microphone active)' : 'Voice dictation (free, uses your browser microphone)'"
                                >
                                    <span x-show="isListening" x-cloak class="absolute -inset-0.5 animate-ping rounded-full bg-red-400 opacity-75"></span>
                                    <svg class="relative h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 11a7 7 0 01-7 7m0 0a7 7 0 01-7-7m7 7v4m0 0H8m4 0h4m-4-8a3 3 0 01-3-3V5a3 3 0 116 0v6a3 3 0 01-3 3z" />
                                    </svg>
                                </button>

                                <button
                                    x-show="isStreaming"
                                    x-cloak
                                    type="button"
                                    @click="stopStreaming()"
                                    class="inline-flex cursor-pointer items-center gap-1.5 rounded-full bg-zinc-900 px-3 py-1 text-xs font-medium text-white transition hover:bg-zinc-800 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-white"
                                >
                                    <svg class="h-3 w-3" fill="currentColor" viewBox="0 0 24 24">
                                        <rect x="6" y="6" width="12" height="12" rx="2" />
                                    </svg>
                                    <span>Stop</span>
                                </button>

                                <button
                                    x-show="!isStreaming"
                                    x-cloak
                                    type="submit"
                                    :disabled="!inputMessage.trim() && attachments.length === 0"
                                    class="flex h-7 w-7 cursor-pointer items-center justify-center rounded-full bg-zinc-900 text-white transition hover:bg-zinc-800 disabled:cursor-not-allowed disabled:opacity-30 dark:bg-zinc-100 dark:text-zinc-900 dark:hover:bg-white"
                                    title="Send" aria-label="Send"
                                >
                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.2">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 10l7-7m0 0l7 7m-7-7v18" />
                                    </svg>
                                </button>
                            </div>
                        </div>
                    </form>

                    <p class="mt-2 text-center text-[11px] text-zinc-500 dark:text-zinc-400">
                        Echo stages workspace writes. High-impact operations require your explicit confirmation.
                    </p>
                </div>
            </div>
        </main>

        @include('filament.pages.ai-chat-exam-preview', ['embedded' => $embedded])
        @include('filament.pages.ai-chat-study-deck-preview', ['embedded' => $embedded])
        @include('filament.pages.ai-chat-artifact-preview', ['embedded' => $embedded])
    </div>

    @include('filament.pages.ai-chat-style')

    <script src="{{ asset('js/ai-chat-format.js') }}?v={{ @filemtime(public_path('js/ai-chat-format.js')) ?: 1 }}"></script>

    @include('filament.pages.ai-chat-script')
</div>
