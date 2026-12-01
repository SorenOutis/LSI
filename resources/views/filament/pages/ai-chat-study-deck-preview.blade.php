{{-- Right-Sidebar Interactive Study Deck Draft & Student Flashcard Preview Canvas --}}
<aside
    data-ai-study-deck-preview
    @if ($embedded ?? false) data-embedded @endif
    x-show="studyDeckPreviewOpen && studyDeckEditor"
    x-cloak
    x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="translate-x-6 opacity-0"
    x-transition:enter-end="translate-x-0 opacity-100"
    x-transition:leave="transition ease-in duration-150"
    x-transition:leave-start="translate-x-0 opacity-100"
    x-transition:leave-end="translate-x-6 opacity-0"
    class="echo-exam-preview-pane {{ ($embedded ?? false) ? 'echo-exam-preview-pane--embed' : '' }} flex shrink-0 flex-col border-s border-zinc-200/80 bg-white dark:border-zinc-800/80 dark:bg-[#111113]"
    role="region"
    aria-label="Study Deck Draft Preview"
>
    <template x-if="studyDeckEditor">
        <div class="flex min-h-0 flex-1 flex-col">
            {{-- Canvas Header --}}
            <div class="flex shrink-0 items-center justify-between gap-2 border-b border-zinc-200/80 bg-[#fafafa]/90 px-4 py-2.5 backdrop-blur-sm dark:border-zinc-800/80 dark:bg-zinc-950/85">
                <div class="flex min-w-0 items-center gap-2">
                    @if ($embedded ?? false)
                        <button
                            type="button"
                            @click="closeStudyDeckPreview()"
                            class="inline-flex cursor-pointer items-center gap-1 rounded-lg px-2 py-1 text-xs font-medium text-zinc-600 transition hover:bg-zinc-200/60 hover:text-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800 dark:hover:text-white"
                        >
                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 19l-7-7 7-7" />
                            </svg>
                            <span>Chat</span>
                        </button>
                    @endif

                    <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-xl bg-amber-500/12 text-amber-600 dark:bg-amber-400/15 dark:text-amber-300">
                        <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10" />
                        </svg>
                    </div>

                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5">
                            <span class="truncate text-xs font-semibold text-zinc-900 dark:text-zinc-100">Study Deck Preview</span>
                            <span
                                x-show="(studyDeckEditor?.revision || 1) > 1"
                                class="rounded-full bg-zinc-200/80 px-1.5 py-px font-mono text-[10px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                                x-text="'v' + (studyDeckEditor?.revision || 1)"
                            ></span>
                            <span
                                x-show="studyDeckDraftDirty"
                                class="inline-flex items-center gap-1 rounded-full bg-amber-500/12 px-1.5 py-px text-[10px] font-medium text-amber-700 dark:text-amber-300"
                            >
                                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                                <span>Unsaved</span>
                            </span>
                        </div>
                        <p class="truncate text-[10px] text-zinc-500 dark:text-zinc-400" x-text="(studyDeckEditor?.cards?.length || 0) + ' cards · ' + computedStudyDeckPracticeCount() + ' practice-ready · ' + (studyDeckEditor?.deckStatus || 'draft')"></p>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-1.5">
                    <div class="inline-flex rounded-xl bg-zinc-200/70 p-0.5 text-[11px] dark:bg-zinc-800/90" role="tablist" aria-label="Study deck preview mode">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="studyDeckPreviewTab === 'key'"
                            @click="studyDeckPreviewTab = 'key'"
                            class="cursor-pointer rounded-lg px-2.5 py-1 font-medium transition"
                            :class="studyDeckPreviewTab === 'key'
                                ? 'bg-white text-zinc-900 shadow-2xs dark:bg-zinc-900 dark:text-zinc-100'
                                : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200'"
                        >
                            Cards &amp; Key
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="studyDeckPreviewTab === 'student'"
                            @click="studyDeckPreviewTab = 'student'; studyDeckPreviewFlipped = false"
                            class="cursor-pointer rounded-lg px-2.5 py-1 font-medium transition"
                            :class="studyDeckPreviewTab === 'student'
                                ? 'bg-white text-zinc-900 shadow-2xs dark:bg-zinc-900 dark:text-zinc-100'
                                : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200'"
                        >
                            Student View
                        </button>
                    </div>

                    @if (! ($embedded ?? false))
                        <button
                            type="button"
                            @click="closeStudyDeckPreview()"
                            class="cursor-pointer rounded-lg p-1.5 text-zinc-400 transition hover:bg-zinc-200/60 hover:text-zinc-700 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                            title="Close Study Deck Preview"
                            aria-label="Close Study Deck Preview"
                        >
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    @endif
                </div>
            </div>

            {{-- Scrollable Body --}}
            <div class="min-h-0 flex-1 overflow-y-auto px-4 py-4">
                {{-- TAB 1: CARDS & KEY INLINE EDITOR --}}
                <div x-show="studyDeckPreviewTab === 'key'" class="space-y-4">
                    {{-- Deck Settings Card --}}
                    <div class="space-y-3 rounded-2xl border border-zinc-200/80 bg-zinc-50/70 p-3.5 dark:border-zinc-800 dark:bg-zinc-900/60">
                        <div>
                            <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Deck Title</label>
                            <input
                                type="text"
                                x-model="studyDeckEditor.title"
                                @input="markStudyDeckDirty()"
                                :disabled="!canEditStudyDeckDraft"
                                placeholder="e.g. OSI Model & TCP/IP Essentials"
                                class="w-full rounded-xl border border-zinc-200 bg-white px-3 py-1.5 text-xs font-medium text-zinc-900 focus:border-amber-500 focus:outline-none disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                            />
                        </div>

                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Subject</label>
                                <input
                                    type="text"
                                    x-model="studyDeckEditor.subject"
                                    @input="markStudyDeckDirty()"
                                    :disabled="!canEditStudyDeckDraft"
                                    placeholder="e.g. Computer Science"
                                    class="w-full rounded-xl border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-900 focus:border-amber-500 focus:outline-none disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Status</label>
                                <select
                                    x-model="studyDeckEditor.deckStatus"
                                    @change="markStudyDeckDirty()"
                                    :disabled="!canEditStudyDeckDraft"
                                    class="w-full rounded-xl border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-900 focus:border-amber-500 focus:outline-none disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                                >
                                    <option value="draft">Draft</option>
                                    <option value="published">Published</option>
                                    <option value="archived">Archived</option>
                                </select>
                            </div>
                        </div>

                        <div>
                            <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Description</label>
                            <textarea
                                rows="2"
                                x-model="studyDeckEditor.description"
                                @input="markStudyDeckDirty()"
                                :disabled="!canEditStudyDeckDraft"
                                placeholder="Short guidance shown to students before studying..."
                                class="w-full rounded-xl border border-zinc-200 bg-white px-3 py-1.5 text-xs text-zinc-800 focus:border-amber-500 focus:outline-none disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-200"
                            ></textarea>
                        </div>

                        <div class="grid grid-cols-2 gap-2.5">
                            <div>
                                <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">New Cards / Day</label>
                                <input
                                    type="number"
                                    min="1"
                                    max="200"
                                    x-model.number="studyDeckEditor.newCardsPerDay"
                                    @input="markStudyDeckDirty()"
                                    :disabled="!canEditStudyDeckDraft"
                                    class="w-full rounded-xl border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-900 focus:border-amber-500 focus:outline-none disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-[10px] font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Reviews / Day</label>
                                <input
                                    type="number"
                                    min="5"
                                    max="500"
                                    x-model.number="studyDeckEditor.reviewsPerDay"
                                    @input="markStudyDeckDirty()"
                                    :disabled="!canEditStudyDeckDraft"
                                    class="w-full rounded-xl border border-zinc-200 bg-white px-2.5 py-1.5 text-xs text-zinc-900 focus:border-amber-500 focus:outline-none disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                                />
                            </div>
                        </div>

                        {{-- Target Sections --}}
                        <div x-show="(workspaceSections || []).length > 0">
                            <div class="mb-1 flex items-center justify-between">
                                <label class="text-[10px] font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400">Target Sections</label>
                                <span class="text-[10px] text-zinc-400 dark:text-zinc-500" x-text="(studyDeckEditor.sectionIds || []).length === 0 ? 'All workspace sections' : (studyDeckEditor.sectionIds.length + ' selected')"></span>
                            </div>
                            <div class="flex flex-wrap gap-1.5">
                                <template x-for="sec in (workspaceSections || [])" :key="sec.id">
                                    <button
                                        type="button"
                                        @click="toggleStudyDeckSection(sec.id)"
                                        :disabled="!canEditStudyDeckDraft"
                                        class="cursor-pointer rounded-full border px-2.5 py-0.5 text-[11px] font-medium transition disabled:cursor-not-allowed disabled:opacity-50"
                                        :class="(studyDeckEditor.sectionIds || []).includes(Number(sec.id))
                                            ? 'border-amber-500/50 bg-amber-500/12 text-amber-800 dark:border-amber-400/40 dark:bg-amber-400/15 dark:text-amber-200'
                                            : 'border-zinc-200 bg-white text-zinc-600 hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-400'"
                                        x-text="sec.name"
                                    ></button>
                                </template>
                            </div>
                        </div>
                    </div>

                    {{-- Add Card Quick Bar --}}
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <span class="text-[11px] font-semibold uppercase tracking-wider text-zinc-500 dark:text-zinc-400" x-text="'Flashcards (' + (studyDeckEditor.cards?.length || 0) + ')'"></span>
                        <div x-show="canEditStudyDeckDraft" class="flex flex-wrap items-center gap-1">
                            <button type="button" @click="addStudyDeckCard('basic')" class="cursor-pointer rounded-lg border border-zinc-200 bg-white px-2 py-1 text-[10px] font-medium text-zinc-700 transition hover:border-amber-500/50 hover:text-amber-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300">+ Basic</button>
                            <button type="button" @click="addStudyDeckCard('cloze')" class="cursor-pointer rounded-lg border border-zinc-200 bg-white px-2 py-1 text-[10px] font-medium text-zinc-700 transition hover:border-amber-500/50 hover:text-amber-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300">+ Cloze</button>
                            <button type="button" @click="addStudyDeckCard('multiple_choice')" class="cursor-pointer rounded-lg border border-zinc-200 bg-white px-2 py-1 text-[10px] font-medium text-zinc-700 transition hover:border-amber-500/50 hover:text-amber-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300">+ MCQ</button>
                            <button type="button" @click="addStudyDeckCard('true_false')" class="cursor-pointer rounded-lg border border-zinc-200 bg-white px-2 py-1 text-[10px] font-medium text-zinc-700 transition hover:border-amber-500/50 hover:text-amber-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300">+ T/F</button>
                            <button type="button" @click="addStudyDeckCard('identification')" class="cursor-pointer rounded-lg border border-zinc-200 bg-white px-2 py-1 text-[10px] font-medium text-zinc-700 transition hover:border-amber-500/50 hover:text-amber-700 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300">+ ID</button>
                        </div>
                    </div>

                    {{-- Cards Editor List --}}
                    <div class="space-y-3">
                        <template x-for="(card, cIdx) in (studyDeckEditor.cards || [])" :key="card._uid">
                            <div class="space-y-2.5 rounded-2xl border border-zinc-200/80 bg-white p-3.5 shadow-2xs dark:border-zinc-800 dark:bg-zinc-900/70" data-ai-study-deck-card-row>
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex items-center gap-2">
                                        <span class="flex h-5 min-w-5 items-center justify-center rounded-md bg-zinc-100 px-1.5 font-mono text-[10px] font-semibold text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300" x-text="'#' + (cIdx + 1)"></span>
                                        <select
                                            :value="card.type"
                                            @change="changeStudyDeckCardType(cIdx, $event.target.value)"
                                            :disabled="!canEditStudyDeckDraft"
                                            class="rounded-lg border border-zinc-200 bg-zinc-50 px-2 py-0.5 text-[11px] font-medium text-zinc-700 focus:border-amber-500 focus:outline-none disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-200"
                                        >
                                            <option value="basic">Basic</option>
                                            <option value="cloze">Cloze</option>
                                            <option value="multiple_choice">Multiple Choice</option>
                                            <option value="true_false">True / False</option>
                                            <option value="identification">Identification</option>
                                        </select>
                                        <span
                                            x-show="['multiple_choice', 'true_false', 'identification'].includes(card.type)"
                                            class="rounded-full bg-emerald-500/10 px-2 py-0.5 text-[10px] font-medium text-emerald-700 dark:text-emerald-300"
                                        >Practice</span>
                                    </div>

                                    <div x-show="canEditStudyDeckDraft" class="flex items-center gap-1">
                                        <button
                                            type="button"
                                            @click="moveStudyDeckCard(cIdx, -1)"
                                            :disabled="cIdx === 0"
                                            class="cursor-pointer rounded p-1 text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-700 disabled:opacity-30 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                                            title="Move up"
                                        >
                                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7" /></svg>
                                        </button>
                                        <button
                                            type="button"
                                            @click="moveStudyDeckCard(cIdx, 1)"
                                            :disabled="cIdx === studyDeckEditor.cards.length - 1"
                                            class="cursor-pointer rounded p-1 text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-700 disabled:opacity-30 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                                            title="Move down"
                                        >
                                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" /></svg>
                                        </button>
                                        <button
                                            type="button"
                                            @click="removeStudyDeckCard(cIdx)"
                                            :disabled="studyDeckEditor.cards.length <= 1"
                                            class="cursor-pointer rounded p-1 text-zinc-400 transition hover:bg-red-500/10 hover:text-red-600 disabled:opacity-30 dark:hover:text-red-400"
                                            title="Remove card"
                                        >
                                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" /></svg>
                                        </button>
                                    </div>
                                </div>

                                {{-- Front / Prompt --}}
                                <div>
                                    <label class="mb-1 block text-[10px] font-medium text-zinc-500 dark:text-zinc-400" x-text="card.type === 'cloze' ? 'Cloze Sentence (use @{{c1::answer}} or @{{answer}})' : 'Front / Prompt'"></label>
                                    <textarea
                                        rows="2"
                                        x-model="card.front"
                                        @input="markStudyDeckDirty()"
                                        :disabled="!canEditStudyDeckDraft"
                                        placeholder="Enter prompt..."
                                        class="w-full rounded-xl border border-zinc-200 bg-zinc-50/70 px-2.5 py-1.5 text-xs text-zinc-900 focus:border-amber-500 focus:bg-white focus:outline-none disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                                    ></textarea>
                                    <p
                                        x-show="card.type === 'cloze'"
                                        class="mt-1 rounded-lg bg-amber-500/8 px-2 py-1 text-[11px] text-amber-800 dark:text-amber-200"
                                        x-text="'Student sees: ' + maskStudyDeckCloze(card.front)"
                                    ></p>
                                </div>

                                {{-- Basic Back --}}
                                <template x-if="card.type === 'basic'">
                                    <div>
                                        <label class="mb-1 block text-[10px] font-medium text-zinc-500 dark:text-zinc-400">Back / Answer</label>
                                        <textarea
                                            rows="2"
                                            x-model="card.back"
                                            @input="markStudyDeckDirty()"
                                            :disabled="!canEditStudyDeckDraft"
                                            placeholder="Concise answer shown on flip..."
                                            class="w-full rounded-xl border border-zinc-200 bg-zinc-50/70 px-2.5 py-1.5 text-xs text-zinc-900 focus:border-amber-500 focus:bg-white focus:outline-none disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                                        ></textarea>
                                    </div>
                                </template>

                                {{-- Cloze Optional Extra Note --}}
                                <template x-if="card.type === 'cloze'">
                                    <div>
                                        <label class="mb-1 block text-[10px] font-medium text-zinc-500 dark:text-zinc-400">Extra Note on Back (optional)</label>
                                        <input
                                            type="text"
                                            x-model="card.back"
                                            @input="markStudyDeckDirty()"
                                            :disabled="!canEditStudyDeckDraft"
                                            placeholder="Optional context revealed below the completed sentence..."
                                            class="w-full rounded-xl border border-zinc-200 bg-zinc-50/70 px-2.5 py-1.5 text-xs text-zinc-900 focus:border-amber-500 focus:bg-white focus:outline-none disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                                        />
                                    </div>
                                </template>

                                {{-- Multiple Choice Options --}}
                                <template x-if="card.type === 'multiple_choice'">
                                    <div class="space-y-1.5">
                                        <div class="flex items-center justify-between">
                                            <label class="text-[10px] font-medium text-zinc-500 dark:text-zinc-400">Choices (click letter to mark correct)</label>
                                            <button
                                                x-show="canEditStudyDeckDraft && (card.options || []).length < 6"
                                                type="button"
                                                @click="addStudyDeckOption(cIdx)"
                                                class="cursor-pointer text-[10px] font-semibold text-amber-600 hover:underline dark:text-amber-400"
                                            >+ Add choice</button>
                                        </div>
                                        <template x-for="(opt, oIdx) in (card.options || [])" :key="oIdx">
                                            <div class="flex items-center gap-1.5">
                                                <button
                                                    type="button"
                                                    @click="setStudyDeckCorrectOption(cIdx, oIdx)"
                                                    :disabled="!canEditStudyDeckDraft"
                                                    class="flex h-6 w-6 shrink-0 cursor-pointer items-center justify-center rounded-lg border font-mono text-[11px] font-bold transition disabled:cursor-not-allowed"
                                                    :class="opt.is_correct
                                                        ? 'border-emerald-500 bg-emerald-500 text-white'
                                                        : 'border-zinc-300 bg-white text-zinc-500 hover:border-zinc-400 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-400'"
                                                    x-text="String.fromCharCode(65 + oIdx)"
                                                ></button>
                                                <input
                                                    type="text"
                                                    x-model="opt.text"
                                                    @input="markStudyDeckDirty()"
                                                    :disabled="!canEditStudyDeckDraft"
                                                    placeholder="Choice text..."
                                                    class="min-w-0 flex-1 rounded-lg border border-zinc-200 bg-zinc-50/70 px-2.5 py-1 text-xs text-zinc-900 focus:border-amber-500 focus:bg-white focus:outline-none disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-100"
                                                />
                                                <button
                                                    x-show="canEditStudyDeckDraft && (card.options || []).length > 2"
                                                    type="button"
                                                    @click="removeStudyDeckOption(cIdx, oIdx)"
                                                    class="cursor-pointer rounded p-1 text-zinc-400 hover:text-red-500"
                                                    title="Remove choice"
                                                >
                                                    <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                                                </button>
                                            </div>
                                        </template>
                                    </div>
                                </template>

                                {{-- True / False Selector --}}
                                <template x-if="card.type === 'true_false'">
                                    <div>
                                        <label class="mb-1 block text-[10px] font-medium text-zinc-500 dark:text-zinc-400">Correct Answer</label>
                                        <div class="inline-flex rounded-xl border border-zinc-200 bg-zinc-50 p-0.5 dark:border-zinc-700 dark:bg-zinc-950">
                                            <button
                                                type="button"
                                                @click="setStudyDeckTrueFalse(cIdx, true)"
                                                :disabled="!canEditStudyDeckDraft"
                                                class="cursor-pointer rounded-lg px-3 py-1 text-xs font-semibold transition"
                                                :class="card.answer_text !== 'False'
                                                    ? 'bg-emerald-500 text-white shadow-2xs'
                                                    : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400'"
                                            >True</button>
                                            <button
                                                type="button"
                                                @click="setStudyDeckTrueFalse(cIdx, false)"
                                                :disabled="!canEditStudyDeckDraft"
                                                class="cursor-pointer rounded-lg px-3 py-1 text-xs font-semibold transition"
                                                :class="card.answer_text === 'False'
                                                    ? 'bg-emerald-500 text-white shadow-2xs'
                                                    : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400'"
                                            >False</button>
                                        </div>
                                    </div>
                                </template>

                                {{-- Identification Answer --}}
                                <template x-if="card.type === 'identification'">
                                    <div>
                                        <label class="mb-1 block text-[10px] font-medium text-zinc-500 dark:text-zinc-400">Accepted Answer(s) — separate synonyms with |</label>
                                        <input
                                            type="text"
                                            x-model="card.answer_text"
                                            @input="card.back = (card.answer_text || '').split('|')[0].trim(); markStudyDeckDirty()"
                                            :disabled="!canEditStudyDeckDraft"
                                            placeholder="e.g. Hypertext Transfer Protocol|HTTP"
                                            class="w-full rounded-xl border border-zinc-200 bg-zinc-50/70 px-2.5 py-1.5 text-xs font-medium text-emerald-700 focus:border-amber-500 focus:bg-white focus:outline-none disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-950 dark:text-emerald-300"
                                        />
                                    </div>
                                </template>

                                {{-- Explanation --}}
                                <div>
                                    <label class="mb-1 block text-[10px] font-medium text-zinc-500 dark:text-zinc-400">Explanation (optional)</label>
                                    <input
                                        type="text"
                                        x-model="card.explanation"
                                        @input="markStudyDeckDirty()"
                                        :disabled="!canEditStudyDeckDraft"
                                        placeholder="Short explanation shown after flip..."
                                        class="w-full rounded-xl border border-zinc-200 bg-zinc-50/70 px-2.5 py-1.5 text-xs text-zinc-700 focus:border-amber-500 focus:bg-white focus:outline-none disabled:opacity-60 dark:border-zinc-700 dark:bg-zinc-950 dark:text-zinc-300"
                                    />
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

                {{-- TAB 2: INTERACTIVE STUDENT FLASHCARD VIEW --}}
                <div x-show="studyDeckPreviewTab === 'student'" class="space-y-4">
                    <div class="rounded-2xl border border-zinc-200/80 bg-zinc-50/80 p-3.5 dark:border-zinc-800 dark:bg-zinc-900/60">
                        <div class="flex items-center justify-between gap-2">
                            <div class="min-w-0">
                                <p class="truncate text-sm font-semibold text-zinc-900 dark:text-zinc-100" x-text="studyDeckEditor.title || 'Untitled Study Deck'"></p>
                                <p class="text-[11px] text-zinc-500 dark:text-zinc-400" x-text="(studyDeckEditor.subject || 'General') + ' · ' + (studyDeckEditor.cards?.length || 0) + ' review cards · ' + computedStudyDeckPracticeCount() + ' practice cards'"></p>
                            </div>
                            <span class="shrink-0 rounded-full bg-zinc-200/80 px-2 py-0.5 font-mono text-[10px] font-semibold text-zinc-700 dark:bg-zinc-800 dark:text-zinc-300" x-text="(studyDeckPreviewIndex + 1) + ' / ' + Math.max(1, studyDeckEditor.cards?.length || 0)"></span>
                        </div>
                    </div>

                    <template x-if="activePreviewStudyCard">
                        <div class="space-y-3">
                            {{-- Interactive Flip Card --}}
                            <div
                                data-ai-study-deck-flip-card
                                @click="studyDeckPreviewFlipped = !studyDeckPreviewFlipped"
                                class="cursor-pointer rounded-2xl border border-zinc-200/90 bg-white p-5 shadow-sm transition hover:border-amber-500/45 dark:border-zinc-800 dark:bg-zinc-900/90"
                            >
                                <div class="mb-3 flex items-center justify-between gap-2">
                                    <span class="rounded-full bg-amber-500/12 px-2.5 py-0.5 text-[10px] font-semibold uppercase tracking-wider text-amber-700 dark:text-amber-300" x-text="activePreviewStudyCard.type.replace('_', ' ')"></span>
                                    <span class="text-[10px] font-medium text-zinc-400 dark:text-zinc-500" x-text="studyDeckPreviewFlipped ? 'Answer Revealed' : 'Front · Click to flip'"></span>
                                </div>

                                {{-- Prompt (Front) --}}
                                <div class="space-y-3">
                                    <p class="text-sm font-medium leading-relaxed text-zinc-900 whitespace-pre-line dark:text-zinc-100" x-text="studyDeckPreviewCardPrompt(activePreviewStudyCard)"></p>

                                    {{-- Un-keyed MCQ options shown before flip --}}
                                    <template x-if="!studyDeckPreviewFlipped && activePreviewStudyCard.type === 'multiple_choice' && (activePreviewStudyCard.options || []).length > 0">
                                        <div class="space-y-1.5 pt-1">
                                            <template x-for="(opt, oIdx) in activePreviewStudyCard.options" :key="oIdx">
                                                <div class="flex items-center gap-2 rounded-xl border border-zinc-200/80 bg-zinc-50/80 px-3 py-2 text-xs text-zinc-700 dark:border-zinc-800 dark:bg-zinc-950/70 dark:text-zinc-300">
                                                    <span class="font-mono text-[11px] font-semibold text-zinc-400" x-text="String.fromCharCode(65 + oIdx)"></span>
                                                    <span x-text="opt.text"></span>
                                                </div>
                                            </template>
                                        </div>
                                    </template>
                                </div>

                                {{-- Revealed Answer (Back) --}}
                                <div x-show="studyDeckPreviewFlipped" x-cloak class="mt-4 space-y-2.5 border-t border-zinc-200/80 pt-4 dark:border-zinc-800">
                                    <div class="rounded-xl border border-emerald-500/25 bg-emerald-500/8 p-3">
                                        <p class="text-[10px] font-semibold uppercase tracking-wider text-emerald-700 dark:text-emerald-300">Answer</p>
                                        <p class="mt-1 text-sm font-semibold leading-relaxed text-emerald-900 whitespace-pre-line dark:text-emerald-100" x-text="studyDeckPreviewCardAnswer(activePreviewStudyCard)"></p>
                                    </div>

                                    <div x-show="activePreviewStudyCard.explanation" class="rounded-xl bg-zinc-100/80 p-3 text-xs leading-relaxed text-zinc-600 dark:bg-zinc-950/80 dark:text-zinc-300">
                                        <span class="font-semibold text-zinc-800 dark:text-zinc-200">Why: </span>
                                        <span x-text="activePreviewStudyCard.explanation"></span>
                                    </div>

                                    {{-- Sample SM-2+ Rating Preview Bar --}}
                                    <div class="grid grid-cols-4 gap-1.5 pt-1 text-center text-[10px] font-semibold">
                                        <span class="rounded-lg border border-red-500/25 bg-red-500/8 py-1.5 text-red-700 dark:text-red-300">Again</span>
                                        <span class="rounded-lg border border-amber-500/25 bg-amber-500/8 py-1.5 text-amber-700 dark:text-amber-300">Hard</span>
                                        <span class="rounded-lg border border-emerald-500/25 bg-emerald-500/8 py-1.5 text-emerald-700 dark:text-emerald-300">Good</span>
                                        <span class="rounded-lg border border-sky-500/25 bg-sky-500/8 py-1.5 text-sky-700 dark:text-sky-300">Easy</span>
                                    </div>
                                </div>

                                <div class="mt-4 flex justify-center">
                                    <span class="inline-flex items-center gap-1 rounded-full bg-zinc-100 px-3 py-1 text-[11px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300" x-text="studyDeckPreviewFlipped ? 'Click card to flip back' : 'Click card to reveal answer'"></span>
                                </div>
                            </div>

                            {{-- Card Navigation Controls --}}
                            <div class="flex items-center justify-between gap-2">
                                <button
                                    type="button"
                                    @click="stepStudyDeckPreview(-1)"
                                    :disabled="studyDeckPreviewIndex <= 0"
                                    class="cursor-pointer rounded-xl border border-zinc-200 bg-white px-3 py-1.5 text-xs font-medium text-zinc-700 transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                                >
                                    ← Previous
                                </button>
                                <div class="flex flex-wrap justify-center gap-1">
                                    <template x-for="(c, idx) in (studyDeckEditor.cards || [])" :key="c._uid">
                                        <button
                                            type="button"
                                            @click="studyDeckPreviewIndex = idx; studyDeckPreviewFlipped = false"
                                            class="h-6 min-w-6 cursor-pointer rounded-md px-1.5 font-mono text-[10px] font-semibold transition"
                                            :class="idx === studyDeckPreviewIndex
                                                ? 'bg-zinc-900 text-white dark:bg-amber-500 dark:text-amber-950'
                                                : 'bg-zinc-100 text-zinc-600 hover:bg-zinc-200 dark:bg-zinc-800 dark:text-zinc-400'"
                                            x-text="idx + 1"
                                        ></button>
                                    </template>
                                </div>
                                <button
                                    type="button"
                                    @click="stepStudyDeckPreview(1)"
                                    :disabled="studyDeckPreviewIndex >= (studyDeckEditor.cards?.length || 1) - 1"
                                    class="cursor-pointer rounded-xl border border-zinc-200 bg-white px-3 py-1.5 text-xs font-medium text-zinc-700 transition hover:bg-zinc-50 disabled:cursor-not-allowed disabled:opacity-40 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                                >
                                    Next →
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>

            {{-- Sticky Canvas Footer --}}
            <div class="shrink-0 space-y-2 border-t border-zinc-200/80 bg-[#fafafa]/95 px-4 py-3 dark:border-zinc-800/80 dark:bg-zinc-950/90">
                <div x-show="studyDeckSaveError" x-cloak class="rounded-lg border border-red-500/30 bg-red-500/10 px-2.5 py-1.5 text-[11px] font-medium text-red-700 dark:text-red-300" x-text="studyDeckSaveError"></div>
                <div x-show="studyDeckSaveMessage" x-cloak class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-2.5 py-1.5 text-[11px] font-medium text-emerald-700 dark:text-emerald-300" x-text="studyDeckSaveMessage"></div>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-1.5">
                        <template x-if="studyDeckDraftDirty && canEditStudyDeckDraft">
                            <button
                                type="button"
                                @click="resetStudyDeckEditor()"
                                :disabled="studyDeckSaving"
                                class="cursor-pointer rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-xs font-medium text-zinc-600 transition hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300"
                            >
                                Reset
                            </button>
                        </template>
                        <template x-if="studyDeckDraftDirty && canEditStudyDeckDraft">
                            <button
                                type="button"
                                @click="saveStudyDeckDraft()"
                                :disabled="studyDeckSaving"
                                data-ai-study-deck-save
                                class="cursor-pointer rounded-lg border border-amber-500/40 bg-amber-500/12 px-3 py-1.5 text-xs font-semibold text-amber-800 transition hover:bg-amber-500/20 disabled:opacity-50 dark:text-amber-200"
                            >
                                <span x-text="studyDeckSaving ? 'Saving...' : (activeStudyDeckAction?.status === 'executed' ? 'Save Changes to Deck' : 'Save Draft')"></span>
                            </button>
                        </template>
                    </div>

                    <div class="flex items-center gap-2">
                        <div x-show="activeStudyDeckAction?.status === 'pending'" class="flex items-center gap-2">
                            <button
                                type="button"
                                @click="rejectAction(activeStudyDeckAction)"
                                :disabled="Boolean(activeStudyDeckAction?._loading || actionLoading[activeStudyDeckAction?.id] || isStreaming || studyDeckSaving)"
                                class="cursor-pointer rounded-lg border border-zinc-200 bg-white px-3 py-1.5 text-xs font-medium text-zinc-700 transition hover:bg-zinc-100 disabled:opacity-50 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-300"
                            >
                                Reject
                            </button>
                            <button
                                type="button"
                                @click="approveStudyDeckFromPreview()"
                                :disabled="Boolean(activeStudyDeckAction?._loading || actionLoading[activeStudyDeckAction?.id] || isStreaming || studyDeckSaving)"
                                data-ai-study-deck-approve
                                class="inline-flex cursor-pointer items-center gap-1.5 rounded-lg bg-zinc-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-zinc-800 disabled:opacity-50 dark:bg-amber-500 dark:text-amber-950 dark:hover:bg-amber-400"
                            >
                                <span x-text="Boolean(activeStudyDeckAction?._loading || actionLoading[activeStudyDeckAction?.id] || studyDeckSaving) ? 'Executing...' : 'Approve & Execute'"></span>
                            </button>
                        </div>

                        <a
                            x-show="activeStudyDeckAction?.status === 'executed' && studyDeckEditor?.editorUrl"
                            :href="studyDeckEditor?.editorUrl || '/admin/study-decks'"
                            target="_top"
                            data-ai-study-deck-open-editor
                            class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-500"
                        >
                            <span>Open in Study Decks →</span>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </template>
</aside>
