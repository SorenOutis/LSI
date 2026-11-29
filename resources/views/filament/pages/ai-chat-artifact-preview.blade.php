{{-- Right-Sidebar Interactive Artifact & Draft Preview Canvas (Announcements, Assignments, Reports & Docs) --}}
<aside
    data-ai-artifact-preview
    @if ($embedded ?? false) data-embedded @endif
    x-show="artifactPreviewOpen && artifactEditor"
    x-cloak
    x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="translate-x-6 opacity-0"
    x-transition:enter-end="translate-x-0 opacity-100"
    x-transition:leave="transition ease-in duration-150"
    x-transition:leave-start="translate-x-0 opacity-100"
    x-transition:leave-end="translate-x-6 opacity-0"
    class="echo-exam-preview-pane {{ ($embedded ?? false) ? 'echo-exam-preview-pane--embed' : '' }} flex shrink-0 flex-col border-s border-zinc-200/80 bg-white dark:border-zinc-800/80 dark:bg-[#111113]"
    role="region"
    aria-label="Artifact Draft Preview"
>
    <template x-if="artifactEditor">
        <div class="flex min-h-0 flex-1 flex-col">
            {{-- Header --}}
            <div class="flex shrink-0 items-center justify-between gap-2 border-b border-zinc-200/80 bg-[#fafafa]/90 px-4 py-2.5 backdrop-blur-sm dark:border-zinc-800/80 dark:bg-zinc-950/85">
                <div class="flex min-w-0 items-center gap-2">
                    @if ($embedded ?? false)
                        <button
                            type="button"
                            @click="closeArtifactPreview()"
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
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m0 12.75h7.5m-7.5 3H12M10.5 2.25H5.625c-.621 0-1.125.504-1.125 1.125v17.25c0 .621.504 1.125 1.125 1.125h12.75c.621 0 1.125-.504 1.125-1.125V11.25a9 9 0 00-9-9z" />
                        </svg>
                    </div>

                    <div class="min-w-0">
                        <div class="flex items-center gap-1.5">
                            <span class="truncate text-xs font-semibold text-zinc-900 dark:text-zinc-100" x-text="artifactEditor.kind === 'announcement' ? 'Announcement Draft' : (artifactEditor.kind === 'assignment' ? 'Assignment Draft' : (artifactEditor.kind === 'report' ? 'Report Export' : 'Artifact Canvas'))"></span>
                            <span
                                x-show="(artifactEditor.revision || 1) > 1"
                                class="rounded-full bg-zinc-200/80 px-1.5 py-px font-mono text-[10px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                                x-text="'v' + (artifactEditor.revision || 1)"
                            ></span>
                            <span
                                x-show="artifactDirty"
                                class="inline-flex items-center gap-1 rounded-full bg-amber-500/12 px-1.5 py-px text-[10px] font-medium text-amber-700 dark:text-amber-300"
                            >
                                <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                                <span>Unsaved</span>
                            </span>
                        </div>
                        <p class="truncate text-[10px] text-zinc-500 dark:text-zinc-400" x-text="artifactEditor.title || 'Draft'"></p>
                    </div>
                </div>

                <div class="flex shrink-0 items-center gap-1.5">
                    <div class="inline-flex rounded-xl bg-zinc-200/70 p-0.5 text-[11px] dark:bg-zinc-800/90" role="tablist">
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="artifactPreviewTab === 'edit'"
                            @click="artifactPreviewTab = 'edit'"
                            class="cursor-pointer rounded-lg px-2.5 py-1 font-medium transition"
                            :class="artifactPreviewTab === 'edit' ? 'bg-white text-zinc-900 shadow-2xs dark:bg-zinc-900 dark:text-zinc-100' : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200'"
                        >
                            <span x-text="artifactEditor.kind === 'announcement' || artifactEditor.kind === 'assignment' ? 'Edit' : 'Preview'"></span>
                        </button>
                        <button
                            type="button"
                            role="tab"
                            :aria-selected="artifactPreviewTab === 'preview'"
                            @click="artifactPreviewTab = 'preview'"
                            class="cursor-pointer rounded-lg px-2.5 py-1 font-medium transition"
                            :class="artifactPreviewTab === 'preview' ? 'bg-white text-zinc-900 shadow-2xs dark:bg-zinc-900 dark:text-zinc-100' : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200'"
                        >
                            <span x-text="artifactEditor.kind === 'announcement' ? 'Student Card' : (artifactEditor.kind === 'assignment' ? 'Student View' : 'Raw / Edit')"></span>
                        </button>
                    </div>

                    @if (! ($embedded ?? false))
                        <button
                            type="button"
                            @click="closeArtifactPreview()"
                            class="cursor-pointer rounded-lg p-1.5 text-zinc-400 transition hover:bg-zinc-200/60 hover:text-zinc-700 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                            title="Close artifact preview" aria-label="Close artifact preview"
                        >
                            <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                            </svg>
                        </button>
                    @endif
                </div>
            </div>

            {{-- Body --}}
            <div class="flex-1 space-y-4 overflow-y-auto px-4 py-4 sm:px-5">
                {{-- Announcement Editor / Student Card --}}
                <template x-if="artifactEditor.kind === 'announcement'">
                    <div class="space-y-4">
                        <div x-show="artifactPreviewTab === 'edit'" class="space-y-3 rounded-2xl border border-zinc-200/85 bg-[#fafafa]/80 p-3.5 dark:border-zinc-800 dark:bg-zinc-900/65">
                            <div>
                                <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Title</label>
                                <input
                                    type="text"
                                    x-model="artifactEditor.title"
                                    @input="artifactDirty = true; artifactSaveError = null"
                                    class="w-full rounded-xl border border-zinc-200 bg-white px-3 py-2 text-xs font-semibold text-zinc-900 focus:border-amber-500 focus:outline-none dark:border-zinc-700/80 dark:bg-zinc-950 dark:text-zinc-100"
                                />
                            </div>
                            <div>
                                <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Message Body</label>
                                <textarea
                                    rows="7"
                                    x-model="artifactEditor.description"
                                    @input="artifactDirty = true; artifactSaveError = null"
                                    class="w-full resize-y rounded-xl border border-zinc-200 bg-white px-3 py-2 text-xs leading-relaxed text-zinc-800 focus:border-amber-500 focus:outline-none dark:border-zinc-700/80 dark:bg-zinc-950 dark:text-zinc-200"
                                ></textarea>
                            </div>
                            <div>
                                <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Optional Link</label>
                                <input
                                    type="url"
                                    x-model="artifactEditor.link"
                                    @input="artifactDirty = true; artifactSaveError = null"
                                    placeholder="https://..."
                                    class="w-full rounded-xl border border-zinc-200 bg-white px-3 py-2 text-xs text-zinc-800 focus:border-amber-500 focus:outline-none dark:border-zinc-700/80 dark:bg-zinc-950 dark:text-zinc-200"
                                />
                            </div>
                        </div>

                        <div x-show="artifactPreviewTab === 'preview'" class="rounded-2xl border border-amber-500/25 bg-gradient-to-br from-amber-50/70 to-white p-4 shadow-xs dark:border-amber-400/20 dark:from-amber-950/20 dark:to-zinc-900">
                            <div class="flex items-center gap-2 text-[11px] font-semibold uppercase tracking-wider text-amber-600 dark:text-amber-400">
                                <span>Announcement</span>
                                <span>·</span>
                                <span x-text="activeArtifactAction?.status === 'executed' ? 'Published' : 'Draft Preview'"></span>
                            </div>
                            <h3 class="mt-1.5 text-base font-bold text-zinc-950 dark:text-white" x-text="artifactEditor.title"></h3>
                            <div class="echo-markdown mt-2 text-xs leading-relaxed text-zinc-700 dark:text-zinc-300" x-html="formatMarkdown(artifactEditor.description || '')"></div>
                            <template x-if="artifactEditor.link">
                                <a :href="artifactEditor.link" target="_blank" rel="noopener noreferrer" class="mt-3 inline-flex items-center gap-1 text-xs font-semibold text-amber-600 underline underline-offset-2 dark:text-amber-400" x-text="artifactEditor.link"></a>
                            </template>
                        </div>
                    </div>
                </template>

                {{-- Assignment Editor / Student View --}}
                <template x-if="artifactEditor.kind === 'assignment'">
                    <div class="space-y-4">
                        <div x-show="artifactPreviewTab === 'edit'" class="space-y-3 rounded-2xl border border-zinc-200/85 bg-[#fafafa]/80 p-3.5 dark:border-zinc-800 dark:bg-zinc-900/65">
                            <div>
                                <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Assignment Title</label>
                                <input
                                    type="text"
                                    x-model="artifactEditor.title"
                                    @input="artifactDirty = true; artifactSaveError = null"
                                    class="w-full rounded-xl border border-zinc-200 bg-white px-3 py-2 text-xs font-semibold text-zinc-900 focus:border-amber-500 focus:outline-none dark:border-zinc-700/80 dark:bg-zinc-950 dark:text-zinc-100"
                                />
                            </div>
                            <div class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Max Score</label>
                                    <input
                                        type="number"
                                        min="1"
                                        max="1000"
                                        x-model.number="artifactEditor.maxScore"
                                        @input="artifactDirty = true; artifactSaveError = null"
                                        class="w-full rounded-xl border border-zinc-200 bg-white px-3 py-2 text-xs text-zinc-900 focus:border-amber-500 focus:outline-none dark:border-zinc-700/80 dark:bg-zinc-950 dark:text-zinc-100"
                                    />
                                </div>
                                <div>
                                    <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Due Date</label>
                                    <input
                                        type="datetime-local"
                                        x-model="artifactEditor.dueDateInput"
                                        @input="artifactDirty = true; artifactSaveError = null"
                                        class="w-full rounded-xl border border-zinc-200 bg-white px-2.5 py-2 text-xs text-zinc-900 focus:border-amber-500 focus:outline-none dark:border-zinc-700/80 dark:bg-zinc-950 dark:text-zinc-100"
                                    />
                                </div>
                            </div>
                            <div>
                                <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Instructions</label>
                                <textarea
                                    rows="7"
                                    x-model="artifactEditor.description"
                                    @input="artifactDirty = true; artifactSaveError = null"
                                    class="w-full resize-y rounded-xl border border-zinc-200 bg-white px-3 py-2 text-xs leading-relaxed text-zinc-800 focus:border-amber-500 focus:outline-none dark:border-zinc-700/80 dark:bg-zinc-950 dark:text-zinc-200"
                                ></textarea>
                            </div>
                        </div>

                        <div x-show="artifactPreviewTab === 'preview'" class="rounded-2xl border border-zinc-200/90 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                            <div class="flex items-center justify-between text-[11px] text-zinc-500 dark:text-zinc-400">
                                <span>Assignment Preview</span>
                                <span class="font-mono font-semibold" x-text="(artifactEditor.maxScore || 100) + ' pts'"></span>
                            </div>
                            <h3 class="mt-1.5 text-base font-bold text-zinc-950 dark:text-white" x-text="artifactEditor.title"></h3>
                            <div class="echo-markdown mt-2 text-xs leading-relaxed text-zinc-700 dark:text-zinc-300" x-html="formatMarkdown(artifactEditor.description || 'No instructions provided.')"></div>
                        </div>
                    </div>
                </template>

                {{-- Report Export or Generated Markdown/CSV Artifact --}}
                <template x-if="artifactEditor.kind === 'report' || artifactEditor.kind === 'document' || artifactEditor.kind === 'table' || artifactEditor.kind === 'csv'">
                    <div class="space-y-3">
                        <div x-show="artifactPreviewTab === 'edit'" class="rounded-2xl border border-zinc-200/85 bg-[#fafafa]/80 p-4 dark:border-zinc-800 dark:bg-zinc-900/65">
                            <template x-if="artifactEditor.kind === 'report'">
                                <div class="space-y-3">
                                    <p class="text-xs leading-relaxed text-zinc-700 dark:text-zinc-300" x-text="artifactEditor.summary"></p>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <template x-if="artifactEditor.downloadUrl">
                                            <a
                                                :href="artifactEditor.downloadUrl"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="inline-flex items-center gap-1.5 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-700"
                                            >
                                                <span x-text="artifactEditor.formatLabel || 'Download report'"></span>
                                            </a>
                                        </template>
                                        <template x-if="artifactEditor.sourceUrl">
                                            <a
                                                :href="artifactEditor.sourceUrl"
                                                target="_blank"
                                                rel="noopener noreferrer"
                                                class="inline-flex items-center gap-1.5 rounded-lg border border-zinc-300 px-3 py-1.5 text-xs font-semibold text-zinc-700 transition hover:border-emerald-500 hover:text-emerald-700 dark:border-zinc-700 dark:text-zinc-300 dark:hover:border-emerald-500 dark:hover:text-emerald-300"
                                            >
                                                <span x-text="artifactEditor.sourceLabel || 'Also download the editable file'"></span>
                                            </a>
                                        </template>
                                    </div>
                                </div>
                            </template>
                            <template x-if="artifactEditor.kind !== 'report'">
                                <div class="echo-markdown text-[13.5px] leading-relaxed text-zinc-800 dark:text-zinc-200" x-html="formatMarkdown(artifactEditor.kind === 'csv' ? ('```csv\n' + (artifactEditor.content || '') + '\n```') : (artifactEditor.content || ''))"></div>
                            </template>
                        </div>

                        <div x-show="artifactPreviewTab === 'preview'">
                            <textarea
                                rows="16"
                                x-model="artifactEditor.content"
                                class="w-full resize-y rounded-2xl border border-zinc-200 bg-zinc-50 p-3 font-mono text-xs leading-relaxed text-zinc-800 focus:border-amber-500 focus:outline-none dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-200"
                            ></textarea>
                        </div>
                    </div>
                </template>

                <div x-show="artifactSaveError" x-cloak class="rounded-xl border border-red-500/30 bg-red-500/10 px-3 py-2 text-xs text-red-700 dark:text-red-300" x-text="artifactSaveError"></div>
            </div>

            {{-- Footer --}}
            <div class="flex shrink-0 flex-wrap items-center justify-between gap-2 border-t border-zinc-200/80 bg-[#fafafa]/90 px-4 py-3 dark:border-zinc-800/80 dark:bg-zinc-950/90">
                <div class="flex items-center gap-2 text-[11px] text-zinc-500 dark:text-zinc-400">
                    <span x-show="artifactSaveMessage" class="font-medium text-emerald-600 dark:text-emerald-400" x-text="artifactSaveMessage"></span>
                    <button
                        type="button"
                        @click="copyText(artifactCopyContent())"
                        class="cursor-pointer rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-[11px] font-medium text-zinc-700 transition hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700"
                    >
                        Copy clean text
                    </button>
                    <button
                        x-show="artifactEditor.kind === 'document' || artifactEditor.kind === 'table' || artifactEditor.kind === 'csv'"
                        type="button"
                        @click="downloadCurrentArtifact()"
                        class="cursor-pointer rounded-lg border border-zinc-200 bg-white px-2.5 py-1.5 text-[11px] font-medium text-zinc-700 transition hover:bg-zinc-100 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200 dark:hover:bg-zinc-700"
                    >
                        <span x-text="'Download .' + (artifactEditor.extension || 'md')"></span>
                    </button>
                </div>

                <div class="flex items-center gap-2">
                    <button
                        x-show="canEditArtifactDraft && (artifactEditor.kind === 'announcement' || artifactEditor.kind === 'assignment')"
                        type="button"
                        @click="saveArtifactDraft()"
                        :disabled="artifactSaving || !artifactDirty"
                        class="cursor-pointer rounded-lg border border-zinc-300 bg-white px-3 py-1.5 text-xs font-medium text-zinc-800 transition hover:bg-zinc-100 disabled:cursor-not-allowed disabled:opacity-45 dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-100 dark:hover:bg-zinc-700"
                    >
                        <span x-text="artifactSaving ? 'Saving...' : 'Save Draft'"></span>
                    </button>

                    <button
                        x-show="activeArtifactAction && activeArtifactAction.status === 'pending'"
                        type="button"
                        @click="approveArtifactFromPreview()"
                        :disabled="activeArtifactAction?._loading || artifactSaving"
                        class="cursor-pointer rounded-lg bg-zinc-900 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-zinc-800 disabled:opacity-45 dark:bg-amber-500 dark:text-amber-950 dark:hover:bg-amber-400"
                    >
                        Approve &amp; Execute
                    </button>

                    <a
                        x-show="artifactEditor.editorUrl && activeArtifactAction?.status === 'executed'"
                        :href="artifactEditor.editorUrl"
                        target="_top"
                        class="inline-flex items-center gap-1 rounded-lg bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-700"
                    >
                        <span>Open in Admin →</span>
                    </a>
                </div>
            </div>
        </div>
    </template>
</aside>
