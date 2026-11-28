@if (\App\Filament\Pages\AdminAiChat::canAccess() && ! request()->boolean('embed') && ! request()->routeIs('filament.admin.pages.ai-chat', 'filament.admin.pages.ai-assistant-app'))
    @php
        $copilotBaseUrl = \App\Filament\Pages\AdminAiChat::getUrl();
        $schoolLogoUrl = \App\Support\PublicFileUrl::resolve(\App\Models\Setting::get('school_logo_path'));
    @endphp

    <div
        data-echo-copilot-drawer
        x-data="{
            open: false,
            wide: false,
            frameSrc: '',
            baseUrl: @js($copilotBaseUrl),
            currentSession: '',
            locked: false,
            returnFocusTo: null,
            inertedNodes: [],
            init() {
                try {
                    this.currentSession = window.localStorage.getItem('echoAiChatHead.session') || '';
                } catch (e) {}

                this.onHostMessage = (event) => {
                    if (event.origin !== window.location.origin) return;

                    const type = event.data ? event.data.type : null;

                    if (type === 'echo-copilot:close') {
                        this.open = false;
                    } else if (type === 'echo-copilot:toggle') {
                        this.toggleDrawer();
                    }
                };

                window.addEventListener('message', this.onHostMessage);
                this.$watch('open', (value) => (value ? this.lockPage() : this.unlockPage()));
            },
            destroy() {
                window.removeEventListener('message', this.onHostMessage);
                this.unlockPage();
            },
            lockPage() {
                if (this.locked) return;

                this.locked = true;
                this.returnFocusTo = document.activeElement;

                document.documentElement.style.overflow = 'hidden';

                this.inertedNodes = Array.from(document.body.children).filter(
                    (node) => node !== this.$el && ! ['SCRIPT', 'STYLE', 'LINK', 'TEMPLATE'].includes(node.tagName),
                );

                this.inertedNodes.forEach((node) => node.setAttribute('inert', ''));
            },
            unlockPage() {
                if (! this.locked) return;

                this.locked = false;
                document.documentElement.style.overflow = '';
                this.inertedNodes.forEach((node) => node.removeAttribute('inert'));
                this.inertedNodes = [];

                const target = this.returnFocusTo;
                this.returnFocusTo = null;

                if (! target || typeof target.focus !== 'function' || target.closest?.('[data-echo-copilot-drawer]')) {
                    return;
                }

                // The drawer is still mid-hide here; focus it back once x-show has applied display:none.
                this.$nextTick(() => {
                    setTimeout(() => {
                        if (target.isConnected) {
                            target.focus({ preventScroll: true });
                        }
                    }, 0);
                });
            },
            buildUrl(session) {
                const sep = this.baseUrl.includes('?') ? '&' : '?';
                return this.baseUrl + sep + 'embed=1' + (session ? '&c=' + encodeURIComponent(session) : '');
            },
            fullPageUrl() {
                let session = '';
                try {
                    session = window.localStorage.getItem('echoAiChatHead.session') || this.currentSession || '';
                } catch (e) {}
                if (!session) return this.baseUrl;
                const sep = this.baseUrl.includes('?') ? '&' : '?';
                return this.baseUrl + sep + 'c=' + encodeURIComponent(session);
            },
            openDrawer() {
                try {
                    this.currentSession = window.localStorage.getItem('echoAiChatHead.session') || '';
                } catch (e) {}
                if (!this.frameSrc) {
                    this.frameSrc = this.buildUrl(this.currentSession);
                }
                this.open = true;
            },
            toggleDrawer() {
                if (this.open) {
                    this.open = false;
                } else {
                    this.openDrawer();
                }
            },
            startFresh() {
                try {
                    window.localStorage.removeItem('echoAiChatHead.session');
                } catch (e) {}
                this.currentSession = '';
                this.frameSrc = this.buildUrl('') + '&t=' + Date.now();
            },
            handleShortcut(event) {
                if ((event.metaKey || event.ctrlKey) && event.key.toLowerCase() === 'j') {
                    event.preventDefault();
                    this.toggleDrawer();
                } else if (event.key === 'Escape' && this.open) {
                    this.open = false;
                }
            }
        }"
        @echo-copilot-toggle.window="toggleDrawer()"
        @echo-copilot-open.window="openDrawer()"
        @keydown.window="handleShortcut($event)"
        x-cloak
    >
        {{-- Backdrop --}}
        <div
            x-show="open"
            x-transition.opacity.duration.200ms
            @click="open = false"
            class="fixed inset-0 z-40 bg-zinc-950/30 backdrop-blur-[1px]"
            aria-hidden="true"
        ></div>

        {{-- Right-side Slide-Over Panel --}}
        <aside
            x-show="open"
            x-transition:enter="transition ease-out duration-200"
            x-transition:enter-start="translate-x-full opacity-0"
            x-transition:enter-end="translate-x-0 opacity-100"
            x-transition:leave="transition ease-in duration-150"
            x-transition:leave-start="translate-x-0 opacity-100"
            x-transition:leave-end="translate-x-full opacity-0"
            :style="wide ? 'width: min(42rem, 100vw);' : 'width: min(27rem, 100vw);'"
            class="fixed inset-y-0 end-0 z-50 flex flex-col overscroll-contain border-s border-zinc-200/80 bg-[#fafafa] shadow-2xl dark:border-zinc-800/80 dark:bg-zinc-950"
            role="dialog"
            aria-modal="true"
            aria-labelledby="echo-copilot-title"
        >
            <header class="flex h-12 shrink-0 items-center justify-between border-b border-zinc-200/70 bg-[#fafafa]/95 px-3.5 dark:border-zinc-800/70 dark:bg-zinc-950/95">
                <div class="flex min-w-0 items-center gap-2">
                    <span class="flex h-7 w-7 shrink-0 items-center justify-center overflow-hidden rounded-full bg-amber-500/10 text-amber-500 dark:bg-amber-400/10 dark:text-amber-400">
                        @if (! empty($schoolLogoUrl))
                            <img src="{{ $schoolLogoUrl }}" alt="" class="h-6 w-6 object-contain" />
                        @else
                            <x-filament::icon icon="heroicon-o-sparkles" class="h-4 w-4" />
                        @endif
                    </span>
                    <div class="flex min-w-0 items-center gap-1.5">
                        <span id="echo-copilot-title" class="truncate text-xs font-semibold text-zinc-900 dark:text-zinc-100">Echo AI</span>
                        <span class="rounded-full bg-zinc-200/70 px-1.5 py-0.5 text-[10px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400">Copilot</span>
                    </div>
                </div>

                <div class="flex items-center gap-1">
                    <button
                        type="button"
                        @click="startFresh()"
                        class="cursor-pointer rounded-lg px-2 py-1 text-[11px] font-medium text-zinc-500 transition hover:bg-zinc-200/60 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                        title="Start fresh chat"
                        aria-label="Start fresh chat"
                    >
                        New chat
                    </button>

                    <button
                        type="button"
                        @click="wide = !wide"
                        class="hidden cursor-pointer rounded-lg p-1.5 text-zinc-500 transition hover:bg-zinc-200/60 hover:text-zinc-900 sm:flex dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                        :title="wide ? 'Compact width' : 'Expand width'"
                        :aria-label="wide ? 'Compact width' : 'Expand width'"
                    >
                        <x-filament::icon icon="heroicon-o-arrows-right-left" class="h-3.5 w-3.5" />
                    </button>

                    <a
                        :href="fullPageUrl()"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="rounded-lg p-1.5 text-zinc-500 transition hover:bg-zinc-200/60 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                        title="Open full page"
                        aria-label="Open full page"
                    >
                        <x-filament::icon icon="heroicon-o-arrow-top-right-on-square" class="h-3.5 w-3.5" />
                    </a>

                    <button
                        type="button"
                        @click="open = false"
                        class="cursor-pointer rounded-lg p-1.5 text-zinc-500 transition hover:bg-zinc-200/60 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-100"
                        title="Close Echo AI Copilot"
                        aria-label="Close Echo AI Copilot"
                    >
                        <x-filament::icon icon="heroicon-o-x-mark" class="h-4 w-4" />
                    </button>
                </div>
            </header>

            <div class="relative min-h-0 flex-1 bg-[#fafafa] dark:bg-zinc-950">
                <template x-if="frameSrc">
                    <iframe
                        :src="frameSrc"
                        title="Echo AI Copilot Workspace"
                        class="h-full w-full border-0 bg-transparent"
                        allow="microphone"
                    ></iframe>
                </template>
            </div>
        </aside>
    </div>
@endif