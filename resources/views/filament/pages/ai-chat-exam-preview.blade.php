{{-- Right-Sidebar Interactive Exam Draft & Student Preview Canvas ----------- --}}
<aside
    data-ai-exam-preview
    @if ($embedded ?? false) data-embedded @endif
    x-show="examPreviewOpen && examEditor"
    x-cloak
    x-transition:enter="transition ease-out duration-200"
    x-transition:enter-start="translate-x-6 opacity-0"
    x-transition:enter-end="translate-x-0 opacity-100"
    x-transition:leave="transition ease-in duration-150"
    x-transition:leave-start="translate-x-0 opacity-100"
    x-transition:leave-end="translate-x-6 opacity-0"
    class="echo-exam-preview-pane {{ ($embedded ?? false) ? 'echo-exam-preview-pane--embed' : '' }} flex shrink-0 flex-col border-s border-zinc-200/80 bg-white dark:border-zinc-800/80 dark:bg-[#111113]"
    role="region"
    aria-label="Exam Draft Preview"
>
    <template x-if="examEditor">
        <div class="flex min-h-0 flex-1 flex-col">
            {{-- Canvas Header --}}
    <div class="flex shrink-0 items-center justify-between gap-2 border-b border-zinc-200/80 bg-[#fafafa]/90 px-4 py-2.5 backdrop-blur-sm dark:border-zinc-800/80 dark:bg-zinc-950/85">
        <div class="flex min-w-0 items-center gap-2">
            @if ($embedded ?? false)
                <button
                    type="button"
                    @click="closeExamPreview()"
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
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
            </div>

            <div class="min-w-0">
                <div class="flex items-center gap-1.5">
                    <span class="truncate text-xs font-semibold text-zinc-900 dark:text-zinc-100">Exam Preview</span>
                    <span
                        x-show="(examEditor?.revision || 1) > 1"
                        class="rounded-full bg-zinc-200/80 px-1.5 py-px font-mono text-[10px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300"
                        x-text="'v' + (examEditor?.revision || 1)"
                    ></span>
                    <span
                        x-show="examDraftDirty"
                        class="inline-flex items-center gap-1 rounded-full bg-amber-500/12 px-1.5 py-px text-[10px] font-medium text-amber-700 dark:text-amber-300"
                    >
                        <span class="h-1.5 w-1.5 rounded-full bg-amber-500"></span>
                        <span>Unsaved</span>
                    </span>
                </div>
                <p class="truncate text-[10px] text-zinc-500 dark:text-zinc-400" x-text="(examEditor?.questions?.length || 0) + ' items · ' + computedExamTotalPoints() + ' pts · ' + (examEditor?.durationMinutes || 60) + ' min'"></p>
            </div>
        </div>

        <div class="flex shrink-0 items-center gap-1.5">
            {{-- Answer Key / Student View Switcher --}}
            <div class="inline-flex rounded-xl bg-zinc-200/70 p-0.5 text-[11px] dark:bg-zinc-800/90" role="tablist" aria-label="Exam preview mode">
                <button
                    type="button"
                    role="tab"
                    :aria-selected="examPreviewTab === 'key'"
                    @click="examPreviewTab = 'key'"
                    class="cursor-pointer rounded-lg px-2.5 py-1 font-medium transition"
                    :class="examPreviewTab === 'key'
                        ? 'bg-white text-zinc-900 shadow-2xs dark:bg-zinc-900 dark:text-zinc-100'
                        : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200'"
                >
                    Answer Key
                </button>
                <button
                    type="button"
                    role="tab"
                    :aria-selected="examPreviewTab === 'student'"
                    @click="examPreviewTab = 'student'"
                    class="cursor-pointer rounded-lg px-2.5 py-1 font-medium transition"
                    :class="examPreviewTab === 'student'
                        ? 'bg-white text-zinc-900 shadow-2xs dark:bg-zinc-900 dark:text-zinc-100'
                        : 'text-zinc-500 hover:text-zinc-800 dark:text-zinc-400 dark:hover:text-zinc-200'"
                >
                    Student View
                </button>
            </div>

            @if (! ($embedded ?? false))
                <button
                    type="button"
                    @click="closeExamPreview()"
                    class="cursor-pointer rounded-lg p-1.5 text-zinc-400 transition hover:bg-zinc-200/60 hover:text-zinc-700 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                    title="Close exam preview"
                    aria-label="Close exam preview"
                >
                    <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                    </svg>
                </button>
            @endif
        </div>
    </div>

    {{-- Scrollable Exam Canvas Body --}}
    <div class="flex-1 overflow-y-auto px-4 py-4 sm:px-5">
        {{-- TAB 1: ANSWER KEY & INLINE EDITOR ---------------------------------- --}}
        <div x-show="examPreviewTab === 'key'" class="space-y-4">
            {{-- Metadata Card --}}
            <div class="space-y-3 rounded-2xl border border-zinc-200/85 bg-[#fafafa]/80 p-3.5 dark:border-zinc-800 dark:bg-zinc-900/65">
                <div class="flex items-center justify-between gap-2">
                    <span class="rounded-full bg-zinc-200/70 px-2 py-0.5 text-[10px] font-medium text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300" x-text="examEditor.sectionLabel || 'All sections'"></span>
                    <span
                        class="rounded-full px-2 py-0.5 text-[10px] font-medium"
                        :class="{
                            'bg-amber-500/12 text-amber-700 dark:text-amber-300': activeExamAction?.status === 'pending',
                            'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300': activeExamAction?.status === 'executed',
                            'bg-red-500/12 text-red-700 dark:text-red-300': activeExamAction?.status === 'rejected',
                            'bg-zinc-200/80 text-zinc-600 dark:bg-zinc-800 dark:text-zinc-400': !['pending', 'executed', 'rejected'].includes(activeExamAction?.status || ''),
                        }"
                        x-text="activeExamAction?.status === 'pending' ? 'Draft · Editable' : (activeExamAction?.status === 'executed' ? ((examEditor.examStatus === 'published' ? 'Published' : (examEditor.examStatus === 'closed' ? 'Closed' : 'Saved Draft')) + (canEditExamDraft ? ' · Editable' : '')) : (activeExamAction?.status || 'Draft'))"
                    ></span>
                </div>

                <div>
                    <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Exam Title</label>
                    <input
                        type="text"
                        x-model="examEditor.title"
                        @input="markExamDirty()"
                        :readonly="!canEditExamDraft"
                        class="w-full rounded-xl border border-zinc-200/80 bg-white px-3 py-1.5 text-sm font-semibold text-zinc-900 focus:border-amber-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-100"
                    />
                </div>

                {{-- Section & Term --}}
                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Section</label>
                        <select
                            :value="examEditor.sectionId !== null && examEditor.sectionId !== undefined ? String(examEditor.sectionId) : ''"
                            @change="updateExamSection($event.target.value)"
                            :disabled="!canEditExamDraft"
                            class="w-full rounded-xl border border-zinc-200/80 bg-white px-2.5 py-1.5 text-xs text-zinc-800 focus:border-amber-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-200"
                        >
                            <option value="">All sections</option>
                            <template x-for="sec in (workspaceSections || [])" :key="sec.id">
                                <option :value="String(sec.id)" x-text="sec.name"></option>
                            </template>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Term / Period</label>
                        <input
                            type="text"
                            list="echo-exam-terms"
                            x-model="examEditor.term"
                            @input="markExamDirty()"
                            :readonly="!canEditExamDraft"
                            class="w-full rounded-xl border border-zinc-200/80 bg-white px-2.5 py-1.5 text-xs text-zinc-800 focus:border-amber-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-200"
                        />
                        <datalist id="echo-exam-terms">
                            <option value="Prelim"></option>
                            <option value="Midterm"></option>
                            <option value="Semi-Final"></option>
                            <option value="Final"></option>
                            <option value="First Semester - 1st Quarter"></option>
                            <option value="First Semester - 2nd Quarter"></option>
                            <option value="Second Semester - 1st Quarter"></option>
                            <option value="Second Semester - 2nd Quarter"></option>
                        </datalist>
                    </div>
                </div>

                {{-- Starts At & Ends At --}}
                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-2">
                    <div>
                        <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Starts At</label>
                        <input
                            type="datetime-local"
                            x-model="examEditor.examDateInput"
                            @input="markExamDirty()"
                            :readonly="!canEditExamDraft"
                            class="w-full rounded-xl border border-zinc-200/80 bg-white px-2 py-1.5 text-[11px] text-zinc-800 focus:border-amber-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-200"
                        />
                    </div>

                    <div>
                        <div class="mb-1 flex items-center justify-between gap-2">
                            <label class="block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Ends At</label>
                            <button
                                x-show="canEditExamDraft && examEditor.endsAtInput"
                                type="button"
                                @click="examEditor.endsAtInput = ''; markExamDirty();"
                                class="cursor-pointer text-[10px] font-medium text-amber-600 hover:underline dark:text-amber-400"
                            >
                                Clear
                            </button>
                        </div>
                        <input
                            type="datetime-local"
                            name="ends_at"
                            x-model="examEditor.endsAtInput"
                            @input="markExamDirty()"
                            :readonly="!canEditExamDraft"
                            class="w-full rounded-xl border border-zinc-200/80 bg-white px-2 py-1.5 text-[11px] text-zinc-800 focus:border-amber-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-200"
                        />
                        <p x-show="!examEditor.endsAtInput" class="mt-1 text-[10px] text-zinc-400 dark:text-zinc-500">Open until manually closed</p>
                    </div>
                </div>

                {{-- Duration, Status & Grading Sheet Component --}}
                <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                    <div>
                        <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Duration (min)</label>
                        <input
                            type="number"
                            min="5"
                            max="600"
                            x-model.number="examEditor.durationMinutes"
                            @input="markExamDirty()"
                            :readonly="!canEditExamDraft"
                            class="w-full rounded-xl border border-zinc-200/80 bg-white px-2.5 py-1.5 text-xs text-zinc-800 focus:border-amber-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-200"
                        />
                    </div>

                    <div>
                        <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Status</label>
                        <select
                            x-model="examEditor.examStatus"
                            @change="markExamDirty()"
                            :disabled="!canEditExamDraft"
                            class="w-full rounded-xl border border-zinc-200/80 bg-white px-2.5 py-1.5 text-xs text-zinc-800 focus:border-amber-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-200"
                        >
                            <option value="draft">Draft</option>
                            <option value="published">Published</option>
                            <option value="closed">Closed</option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Grading Sheet</label>
                        <select
                            x-model="examEditor.gradingComponent"
                            @change="markExamDirty()"
                            :disabled="!canEditExamDraft"
                            class="w-full rounded-xl border border-zinc-200/80 bg-white px-2 py-1.5 text-[11px] text-zinc-800 focus:border-amber-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-200"
                        >
                            <option value="">Auto-detect</option>
                            <option value="written_work">Written Work / Class Standing</option>
                            <option value="performance_task">Performance Task</option>
                            <option value="quarterly_assessment">Major Exam / QA</option>
                            <option value="exclude">Exclude from Sheet</option>
                        </select>
                    </div>
                </div>

                <div>
                    <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Description / Directions</label>
                    <textarea
                        rows="2"
                        x-model="examEditor.description"
                        @input="markExamDirty()"
                        :readonly="!canEditExamDraft"
                        placeholder="Optional exam description or general directions..."
                        class="w-full resize-none rounded-xl border border-zinc-200/80 bg-white px-3 py-1.5 text-xs leading-relaxed text-zinc-700 placeholder:text-zinc-400 focus:border-amber-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-950 dark:text-zinc-300 dark:placeholder:text-zinc-500"
                    ></textarea>
                </div>

                {{-- Collapsible More Exam Settings (XP, Sets, URL, Blocked Students) --}}
                <div class="border-t border-zinc-200/80 pt-2.5 dark:border-zinc-800">
                    <button
                        type="button"
                        @click="advancedExamSettingsOpen = !advancedExamSettingsOpen"
                        class="flex w-full cursor-pointer items-center justify-between gap-2 rounded-lg px-1 py-1 text-left text-[11px] font-medium text-zinc-600 transition hover:text-zinc-900 dark:text-zinc-300 dark:hover:text-white"
                        :aria-expanded="advancedExamSettingsOpen"
                    >
                        <span class="flex items-center gap-1.5">
                            <svg class="h-3.5 w-3.5 text-zinc-400 transition-transform" :class="advancedExamSettingsOpen ? 'rotate-90' : ''" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7" />
                            </svg>
                            <span>More Exam Settings</span>
                        </span>
                        <span class="rounded-full bg-zinc-200/70 px-2 py-0.5 text-[10px] text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400" x-text="examSettingsSummary()"></span>
                    </button>

                    <div x-show="advancedExamSettingsOpen" x-cloak class="mt-2.5 space-y-3 rounded-xl border border-zinc-200/80 bg-white/80 p-3 dark:border-zinc-800 dark:bg-zinc-950/60">
                        {{-- Sets & Reference URL --}}
                        <div class="grid grid-cols-1 gap-2.5 sm:grid-cols-3">
                            <div>
                                <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Number of Sets</label>
                                <input
                                    type="number"
                                    min="1"
                                    max="26"
                                    x-model.number="examEditor.setsCount"
                                    @input="markExamDirty()"
                                    :readonly="!canEditExamDraft"
                                    class="w-full rounded-lg border border-zinc-200/80 bg-white px-2.5 py-1 text-xs text-zinc-800 focus:border-amber-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200"
                                />
                            </div>
                            <div class="sm:col-span-2">
                                <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Set A Title</label>
                                <input
                                    type="text"
                                    x-model="examEditor.setTitle"
                                    @input="markExamDirty()"
                                    :readonly="!canEditExamDraft"
                                    placeholder="Set A (automatic when blank)"
                                    class="w-full rounded-lg border border-zinc-200/80 bg-white px-2.5 py-1 text-xs text-zinc-800 placeholder:text-zinc-400 focus:border-amber-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200"
                                />
                            </div>
                        </div>

                        <div>
                            <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">External Resource URL</label>
                            <input
                                type="url"
                                x-model="examEditor.url"
                                @input="markExamDirty()"
                                :readonly="!canEditExamDraft"
                                placeholder="https://... (optional)"
                                class="w-full rounded-lg border border-zinc-200/80 bg-white px-2.5 py-1 text-xs text-zinc-800 placeholder:text-zinc-400 focus:border-amber-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200"
                            />
                        </div>

                        {{-- XP Rewards --}}
                        <div class="space-y-2 border-t border-zinc-200/70 pt-2.5 dark:border-zinc-800">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label class="flex cursor-pointer items-center gap-2 text-xs font-medium text-zinc-700 dark:text-zinc-300">
                                    <input
                                        type="checkbox"
                                        x-model="examEditor.xpRewardsEnabled"
                                        @change="markExamDirty()"
                                        :disabled="!canEditExamDraft"
                                        class="rounded border-zinc-300 text-amber-500 focus:ring-amber-500/50"
                                    />
                                    <span>Enable XP rewards</span>
                                </label>
                                <label x-show="examEditor.xpRewardsEnabled" class="flex cursor-pointer items-center gap-1.5 text-[11px] text-zinc-600 dark:text-zinc-400">
                                    <input
                                        type="checkbox"
                                        x-model="examEditor.accuracyXpEnabled"
                                        @change="markExamDirty()"
                                        :disabled="!canEditExamDraft"
                                        class="rounded border-zinc-300 text-amber-500 focus:ring-amber-500/50"
                                    />
                                    <span>Accuracy XP</span>
                                </label>
                            </div>

                            <div x-show="examEditor.xpRewardsEnabled" class="grid grid-cols-2 gap-2.5">
                                <div>
                                    <label class="mb-1 block text-[10px] text-zinc-400 dark:text-zinc-500">Completion XP</label>
                                    <input
                                        type="number"
                                        min="0"
                                        max="100"
                                        x-model.number="examEditor.completionXp"
                                        @input="markExamDirty()"
                                        :readonly="!canEditExamDraft"
                                        class="w-full rounded-lg border border-zinc-200/80 bg-white px-2.5 py-1 text-xs text-zinc-800 focus:border-amber-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200"
                                    />
                                </div>
                                <div>
                                    <label class="mb-1 block text-[10px] text-zinc-400 dark:text-zinc-500">On-Time XP</label>
                                    <input
                                        type="number"
                                        min="0"
                                        max="100"
                                        x-model.number="examEditor.onTimeXp"
                                        @input="markExamDirty()"
                                        :readonly="!canEditExamDraft"
                                        class="w-full rounded-lg border border-zinc-200/80 bg-white px-2.5 py-1 text-xs text-zinc-800 focus:border-amber-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200"
                                    />
                                </div>
                            </div>
                        </div>

                        {{-- Blocked Students --}}
                        <div class="space-y-2 border-t border-zinc-200/70 pt-2.5 dark:border-zinc-800">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">
                                    Blocked Students (<span x-text="(examEditor.blockedUserIds || []).length"></span>)
                                </span>
                                <button
                                    x-show="canEditExamDraft && (examEditor.blockedUserIds || []).length > 0"
                                    type="button"
                                    @click="examEditor.blockedUserIds = []; examEditor.blockedCount = 0; markExamDirty();"
                                    class="cursor-pointer text-[10px] font-medium text-amber-600 hover:underline dark:text-amber-400"
                                >
                                    Clear blocks
                                </button>
                            </div>
                            <input
                                type="text"
                                x-model="blockedStudentSearch"
                                placeholder="Search student name to block..."
                                class="w-full rounded-lg border border-zinc-200/80 bg-white px-2.5 py-1 text-xs text-zinc-800 placeholder:text-zinc-400 focus:border-amber-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-900 dark:text-zinc-200"
                            />
                            <div class="max-h-28 space-y-1 overflow-y-auto pe-1">
                                <template x-if="filteredBlockedStudentOptions().length === 0">
                                    <p class="py-1 text-[11px] text-zinc-400 dark:text-zinc-500">No matching students in this section/workspace.</p>
                                </template>
                                <template x-for="stu in filteredBlockedStudentOptions()" :key="stu.id">
                                    <label class="flex cursor-pointer items-center gap-2 rounded-md px-1.5 py-0.5 text-xs text-zinc-700 hover:bg-zinc-100/70 dark:text-zinc-300 dark:hover:bg-zinc-800/60">
                                        <input
                                            type="checkbox"
                                            :checked="(examEditor.blockedUserIds || []).includes(stu.id)"
                                            @change="toggleBlockedStudent(stu.id)"
                                            :disabled="!canEditExamDraft"
                                            class="rounded border-zinc-300 text-amber-500 focus:ring-amber-500/50"
                                        />
                                        <span class="truncate" x-text="stu.name"></span>
                                    </label>
                                </template>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Questions Header --}}
            <div class="flex items-center justify-between pt-1">
                <p class="text-[11px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">
                    Questions (<span x-text="examEditor.questions.length"></span>)
                </p>
                <p class="text-xs font-medium text-zinc-600 dark:text-zinc-300">
                    Total: <span class="font-semibold text-zinc-900 dark:text-zinc-100" x-text="computedExamTotalPoints() + ' pts'"></span>
                </p>
            </div>

            <div
                x-show="activeExamAction?.status === 'executed' && examEditor?.hasSubmissions"
                class="rounded-xl border border-amber-500/30 bg-amber-500/10 px-3 py-2 text-[11px] text-amber-800 dark:border-amber-400/25 dark:bg-amber-400/10 dark:text-amber-200"
            >
                Questions are locked because students already have submissions. Status, schedule, grading sheet, and exam settings remain editable.
            </div>

            {{-- Empty State --}}
            <div
                x-show="(examEditor.questions || []).length === 0"
                class="rounded-2xl border border-dashed border-zinc-300/80 bg-zinc-50/60 p-5 text-center dark:border-zinc-800 dark:bg-zinc-900/40"
            >
                <p class="text-xs font-medium text-zinc-700 dark:text-zinc-300">No questions attached yet</p>
                <p class="mt-1 text-[11px] text-zinc-500 dark:text-zinc-400">Ask Echo in chat to generate items or add questions directly below.</p>
            </div>

            {{-- Questions List --}}
            <div class="space-y-3">
                <template x-for="(q, qIdx) in (examEditor.questions || [])" :key="q._uid || qIdx">
                    <div class="rounded-2xl border border-zinc-200/85 bg-white p-3.5 shadow-2xs dark:border-zinc-800/90 dark:bg-zinc-900/75">
                        {{-- Item Toolbar --}}
                        <div class="mb-2.5 flex flex-wrap items-center justify-between gap-2">
                            <div class="flex items-center gap-2">
                                <span class="inline-flex h-5 min-w-5 items-center justify-center rounded-full bg-zinc-900 px-1.5 font-mono text-[10px] font-semibold text-white dark:bg-zinc-100 dark:text-zinc-900" x-text="'Q' + (qIdx + 1)"></span>

                                <select
                                    :value="q.type"
                                    @change="changeExamQuestionType(qIdx, $event.target.value)"
                                    :disabled="!canEditExamQuestions"
                                    class="rounded-lg border border-zinc-200/80 bg-zinc-50 px-2 py-1 text-[11px] font-medium text-zinc-700 focus:border-amber-500/60 focus:outline-none dark:border-zinc-700 dark:bg-zinc-800 dark:text-zinc-200"
                                >
                                    <option value="multiple_choice">Multiple Choice</option>
                                    <option value="true_false">True / False</option>
                                    <option value="identification">Identification</option>
                                    <option value="enumeration">Enumeration</option>
                                    <option value="matching">Matching Type</option>
                                    <option value="fill_in_blanks">Fill in the Blanks</option>
                                    <option value="sequencing">Sequencing</option>
                                    <option value="essay">Essay</option>
                                </select>
                            </div>

                            <div class="flex items-center gap-1.5">
                                <label class="flex items-center gap-1 rounded-lg bg-zinc-100/90 px-2 py-0.5 text-[11px] text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                                    <input
                                        x-show="!['enumeration', 'matching', 'fill_in_blanks', 'sequencing'].includes(q.type)"
                                        type="number"
                                        min="1"
                                        max="100"
                                        x-model.number="q.points"
                                        @input="markExamDirty()"
                                        :readonly="!canEditExamQuestions"
                                        class="w-10 border-0 bg-transparent p-0 text-right font-mono text-[11px] font-semibold text-zinc-900 focus:ring-0 focus:outline-none dark:text-zinc-100"
                                    />
                                    <span
                                        x-show="['enumeration', 'matching', 'fill_in_blanks', 'sequencing'].includes(q.type)"
                                        class="font-mono text-[11px] font-semibold text-zinc-900 dark:text-zinc-100"
                                        x-text="questionPoints(q)"
                                    ></span>
                                    <span>pts</span>
                                </label>

                                <div x-show="canEditExamQuestions" class="flex items-center gap-0.5">
                                    <button
                                        type="button"
                                        @click="moveExamQuestion(qIdx, -1)"
                                        :disabled="qIdx === 0"
                                        class="cursor-pointer rounded-md p-1 text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-700 disabled:cursor-not-allowed disabled:opacity-30 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                                        title="Move up" aria-label="Move question up"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M5 15l7-7 7 7" />
                                        </svg>
                                    </button>
                                    <button
                                        type="button"
                                        @click="moveExamQuestion(qIdx, 1)"
                                        :disabled="qIdx === (examEditor.questions.length - 1)"
                                        class="cursor-pointer rounded-md p-1 text-zinc-400 transition hover:bg-zinc-100 hover:text-zinc-700 disabled:cursor-not-allowed disabled:opacity-30 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                                        title="Move down" aria-label="Move question down"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                                        </svg>
                                    </button>
                                    <button
                                        type="button"
                                        @click="removeExamQuestion(qIdx)"
                                        class="cursor-pointer rounded-md p-1 text-zinc-400 transition hover:bg-red-500/10 hover:text-red-600 dark:hover:text-red-400"
                                        title="Remove question" aria-label="Remove question"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                        </svg>
                                    </button>
                                </div>
                            </div>
                        </div>

                        {{-- Question Stem --}}
                        <textarea
                            rows="2"
                            x-model="q.text"
                            @input="markExamDirty()"
                            :readonly="!canEditExamQuestions"
                            placeholder="Enter question text..."
                            class="w-full resize-none rounded-xl border border-zinc-200/80 bg-[#fafafa] px-3 py-2 text-xs leading-relaxed text-zinc-900 placeholder:text-zinc-400 focus:border-amber-500/60 focus:bg-white focus:outline-none dark:border-zinc-800 dark:bg-zinc-950/70 dark:text-zinc-100 dark:focus:bg-zinc-950"
                        ></textarea>

                        {{-- Type 1: Multiple Choice Choices --}}
                        <div x-show="q.type === 'multiple_choice'" class="mt-2.5 space-y-1.5">
                            <template x-for="(opt, oIdx) in (q.options || [])" :key="oIdx">
                                <div
                                    class="flex items-center gap-2 rounded-xl border px-2.5 py-1.5 transition"
                                    :class="opt.is_correct
                                        ? 'border-emerald-500/40 bg-emerald-500/8 dark:border-emerald-500/35 dark:bg-emerald-500/10'
                                        : 'border-zinc-200/75 bg-white dark:border-zinc-800 dark:bg-zinc-950/50'"
                                >
                                    <button
                                        type="button"
                                        @click="toggleCorrectOption(qIdx, oIdx)"
                                        :disabled="!canEditExamQuestions"
                                        class="flex h-5 w-5 shrink-0 cursor-pointer items-center justify-center rounded-full text-[10px] font-semibold transition disabled:cursor-default"
                                        :class="opt.is_correct
                                            ? 'bg-emerald-500 text-white'
                                            : 'bg-zinc-200/80 text-zinc-600 hover:bg-emerald-500/20 hover:text-emerald-700 dark:bg-zinc-800 dark:text-zinc-300'"
                                        :title="opt.is_correct ? 'Correct answer' : 'Mark as correct answer'"
                                        x-text="String.fromCharCode(65 + oIdx)"
                                    ></button>

                                    <input
                                        type="text"
                                        x-model="opt.text"
                                        @input="markExamDirty()"
                                        :readonly="!canEditExamQuestions"
                                        class="min-w-0 flex-1 border-0 bg-transparent p-0 text-xs text-zinc-800 focus:ring-0 focus:outline-none dark:text-zinc-200"
                                    />

                                    <span x-show="opt.is_correct" class="shrink-0 text-[10px] font-semibold text-emerald-700 dark:text-emerald-300">Key</span>

                                    <button
                                        x-show="canEditExamQuestions && (q.options || []).length > 2"
                                        type="button"
                                        @click="removeQuestionOption(qIdx, oIdx)"
                                        class="cursor-pointer rounded p-0.5 text-zinc-400 transition hover:text-red-500"
                                        title="Remove choice" aria-label="Remove choice"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                            <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                                        </svg>
                                    </button>
                                </div>
                            </template>

                            <button
                                x-show="canEditExamQuestions && (q.options || []).length < 8"
                                type="button"
                                @click="addQuestionOption(qIdx)"
                                class="inline-flex cursor-pointer items-center gap-1 rounded-lg px-2 py-1 text-[11px] font-medium text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-800 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                            >
                                <span>+ Add choice</span>
                            </button>
                        </div>

                        {{-- Type 2: True / False --}}
                        <div x-show="q.type === 'true_false'" class="mt-2.5 grid grid-cols-2 gap-2">
                            <template x-for="(opt, oIdx) in (q.options || [])" :key="oIdx">
                                <button
                                    type="button"
                                    @click="setTrueFalseAnswer(qIdx, oIdx)"
                                    :disabled="!canEditExamQuestions"
                                    class="flex cursor-pointer items-center justify-between rounded-xl border px-3 py-2 text-xs font-medium transition disabled:cursor-default"
                                    :class="opt.is_correct
                                        ? 'border-emerald-500/45 bg-emerald-500/10 text-emerald-800 dark:border-emerald-500/40 dark:bg-emerald-500/15 dark:text-emerald-200'
                                        : 'border-zinc-200/80 bg-[#fafafa] text-zinc-600 hover:border-zinc-300 dark:border-zinc-800 dark:bg-zinc-950/60 dark:text-zinc-400'"
                                >
                                    <span x-text="opt.text"></span>
                                    <span x-show="opt.is_correct" class="text-[10px] font-semibold uppercase">Key</span>
                                </button>
                            </template>
                        </div>

                        {{-- Type 3: Identification --}}
                        <div x-show="q.type === 'identification'" class="mt-2.5 space-y-2">
                            <div>
                                <label class="mb-1 block text-[10px] font-medium uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Accepted Answer Key</label>
                                <input
                                    type="text"
                                    x-model="q.correct_answer"
                                    @input="markExamDirty()"
                                    :readonly="!canEditExamQuestions"
                                    placeholder="Exact expected answer..."
                                    class="w-full rounded-xl border border-emerald-500/35 bg-emerald-500/6 px-3 py-1.5 text-xs font-medium text-emerald-900 placeholder:text-emerald-700/50 focus:border-emerald-500 focus:outline-none dark:border-emerald-500/30 dark:bg-emerald-500/10 dark:text-emerald-200"
                                />
                            </div>
                            <div x-show="(q.accepted_answers || []).length > 0 || canEditExamQuestions" class="space-y-1.5">
                                <div class="flex items-center justify-between">
                                    <span class="text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Other Accepted Answers</span>
                                    <button
                                        x-show="canEditExamQuestions"
                                        type="button"
                                        @click="addAcceptedAnswer(qIdx)"
                                        class="cursor-pointer text-[10px] font-medium text-emerald-700 hover:underline dark:text-emerald-400"
                                    >+ Add alternative</button>
                                </div>
                                <template x-for="(alt, aIdx) in (q.accepted_answers || [])" :key="aIdx">
                                    <div class="flex items-center gap-1.5">
                                        <input
                                            type="text"
                                            x-model="alt.answer"
                                            @input="markExamDirty()"
                                            :readonly="!canEditExamQuestions"
                                            placeholder="Alternative accepted spelling or term..."
                                            class="min-w-0 flex-1 rounded-xl border border-zinc-200/80 bg-[#fafafa] px-2.5 py-1 text-xs text-zinc-800 focus:border-emerald-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-950/60 dark:text-zinc-200"
                                        />
                                        <button
                                            x-show="canEditExamQuestions"
                                            type="button"
                                            @click="removeAcceptedAnswer(qIdx, aIdx)"
                                            class="cursor-pointer rounded p-1 text-zinc-400 transition hover:text-red-500"
                                            title="Remove accepted answer"
                                        >
                                            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                                        </button>
                                    </div>
                                </template>
                            </div>
                        </div>

                        {{-- Type 4: Enumeration --}}
                        <div x-show="q.type === 'enumeration'" class="mt-2.5 space-y-1.5">
                            <div class="flex items-center justify-between">
                                <span class="text-[10px] font-medium uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Expected Enumeration Answers (Any Order)</span>
                            </div>
                            <template x-for="(item, eIdx) in (q.enumeration_items || [])" :key="eIdx">
                                <div class="flex items-center gap-1.5 rounded-xl border border-emerald-500/25 bg-emerald-500/5 px-2.5 py-1.5 dark:border-emerald-500/25 dark:bg-emerald-500/8">
                                    <span class="w-4 shrink-0 font-mono text-[10px] text-zinc-400" x-text="(eIdx + 1) + '.'"></span>
                                    <input
                                        type="text"
                                        x-model="item.answer"
                                        @input="markExamDirty()"
                                        :readonly="!canEditExamQuestions"
                                        placeholder="Expected item..."
                                        class="min-w-0 flex-1 border-0 bg-transparent p-0 text-xs font-medium text-emerald-950 focus:ring-0 focus:outline-none dark:text-emerald-200"
                                    />
                                    <label class="flex items-center gap-0.5 rounded-md bg-white/80 px-1.5 py-0.5 text-[10px] text-zinc-600 dark:bg-zinc-900 dark:text-zinc-300">
                                        <input
                                            type="number"
                                            min="1"
                                            max="100"
                                            x-model.number="item.points"
                                            @input="markExamDirty()"
                                            :readonly="!canEditExamQuestions"
                                            class="w-7 border-0 bg-transparent p-0 text-right font-mono text-[10px] font-semibold focus:ring-0 focus:outline-none"
                                        />
                                        <span>pt</span>
                                    </label>
                                    <button
                                        x-show="canEditExamQuestions && (q.enumeration_items || []).length > 1"
                                        type="button"
                                        @click="removeEnumerationItem(qIdx, eIdx)"
                                        class="cursor-pointer rounded p-0.5 text-zinc-400 transition hover:text-red-500"
                                        title="Remove item"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                                    </button>
                                </div>
                            </template>
                            <button
                                x-show="canEditExamQuestions && (q.enumeration_items || []).length < 30"
                                type="button"
                                @click="addEnumerationItem(qIdx)"
                                class="inline-flex cursor-pointer items-center gap-1 rounded-lg px-2 py-1 text-[11px] font-medium text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-800 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                            >
                                <span>+ Add expected answer</span>
                            </button>
                            <label class="flex items-center gap-2 pt-1 text-[11px] text-zinc-500 dark:text-zinc-400">
                                <span>Answers required from student</span>
                                <input
                                    type="number"
                                    min="1"
                                    :max="(q.enumeration_items || []).length"
                                    x-model.number="q.answer_count"
                                    @input="markExamDirty()"
                                    :readonly="!canEditExamQuestions"
                                    placeholder="All"
                                    class="w-14 rounded-lg border border-zinc-200/80 bg-[#fafafa] px-2 py-0.5 text-right font-mono text-[11px] text-zinc-800 focus:border-emerald-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-950/60 dark:text-zinc-200"
                                />
                            </label>
                            <p class="text-[10px] text-zinc-400 dark:text-zinc-500">Leave blank to require every answer above; a lower number lets any of them fill the required slots.</p>
                        </div>

                        {{-- Type 5: Fill in the Blanks --}}
                        <div x-show="q.type === 'fill_in_blanks'" class="mt-2.5 space-y-1.5">
                            <span class="block text-[10px] font-medium uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Blanks (In Order)</span>
                            <p class="text-[10px] text-zinc-400 dark:text-zinc-500">Mark each blank in the question text with [blank] or ___.</p>
                            <template x-for="(blank, bIdx) in (q.blanks || [])" :key="bIdx">
                                <div class="flex items-center gap-1.5 rounded-xl border border-emerald-500/25 bg-emerald-500/5 px-2.5 py-1.5 dark:border-emerald-500/25 dark:bg-emerald-500/8">
                                    <span class="w-4 shrink-0 font-mono text-[10px] text-zinc-400" x-text="(bIdx + 1) + '.'"></span>
                                    <input
                                        type="text"
                                        x-model="blank.answer"
                                        @input="markExamDirty()"
                                        :readonly="!canEditExamQuestions"
                                        placeholder="Correct word or phrase..."
                                        class="min-w-0 flex-1 border-0 bg-transparent p-0 text-xs font-medium text-emerald-950 focus:ring-0 focus:outline-none dark:text-emerald-200"
                                    />
                                    <label class="flex items-center gap-0.5 rounded-md bg-white/80 px-1.5 py-0.5 text-[10px] text-zinc-600 dark:bg-zinc-900 dark:text-zinc-300">
                                        <input type="number" min="1" max="100" x-model.number="blank.points" @input="markExamDirty()" :readonly="!canEditExamQuestions" class="w-7 border-0 bg-transparent p-0 text-right font-mono text-[10px] font-semibold focus:ring-0 focus:outline-none" />
                                        <span>pt</span>
                                    </label>
                                    <button x-show="canEditExamQuestions && (q.blanks || []).length > 1" type="button" @click="removeExamBlank(qIdx, bIdx)" class="cursor-pointer rounded p-0.5 text-zinc-400 transition hover:text-red-500" title="Remove blank">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                                    </button>
                                </div>
                            </template>
                            <button x-show="canEditExamQuestions && (q.blanks || []).length < 30" type="button" @click="addExamBlank(qIdx)" class="inline-flex cursor-pointer items-center gap-1 rounded-lg px-2 py-1 text-[11px] font-medium text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-800 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-200">
                                <span>+ Add blank</span>
                            </button>
                        </div>

                        {{-- Type 6: Sequencing --}}
                        <div x-show="q.type === 'sequencing'" class="mt-2.5 space-y-1.5">
                            <span class="block text-[10px] font-medium uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Steps In The Correct Order</span>
                            <p class="text-[10px] text-zinc-400 dark:text-zinc-500">Students see these shuffled and must restore the order.</p>
                            <template x-for="(step, sIdx) in (q.sequence_items || [])" :key="sIdx">
                                <div class="flex items-center gap-1.5 rounded-xl border border-emerald-500/25 bg-emerald-500/5 px-2.5 py-1.5 dark:border-emerald-500/25 dark:bg-emerald-500/8">
                                    <span class="w-4 shrink-0 font-mono text-[10px] text-zinc-400" x-text="(sIdx + 1) + '.'"></span>
                                    <input
                                        type="text"
                                        x-model="step.text"
                                        @input="markExamDirty()"
                                        :readonly="!canEditExamQuestions"
                                        placeholder="Step text..."
                                        class="min-w-0 flex-1 border-0 bg-transparent p-0 text-xs font-medium text-emerald-950 focus:ring-0 focus:outline-none dark:text-emerald-200"
                                    />
                                    <label class="flex items-center gap-0.5 rounded-md bg-white/80 px-1.5 py-0.5 text-[10px] text-zinc-600 dark:bg-zinc-900 dark:text-zinc-300">
                                        <input type="number" min="1" max="100" x-model.number="step.points" @input="markExamDirty()" :readonly="!canEditExamQuestions" class="w-7 border-0 bg-transparent p-0 text-right font-mono text-[10px] font-semibold focus:ring-0 focus:outline-none" />
                                        <span>pt</span>
                                    </label>
                                    <button x-show="canEditExamQuestions && (q.sequence_items || []).length > 2" type="button" @click="removeExamStep(qIdx, sIdx)" class="cursor-pointer rounded p-0.5 text-zinc-400 transition hover:text-red-500" title="Remove step">
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                                    </button>
                                </div>
                            </template>
                            <button x-show="canEditExamQuestions && (q.sequence_items || []).length < 30" type="button" @click="addExamStep(qIdx)" class="inline-flex cursor-pointer items-center gap-1 rounded-lg px-2 py-1 text-[11px] font-medium text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-800 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-200">
                                <span>+ Add step</span>
                            </button>
                        </div>

                        {{-- Type 7: Matching Type --}}
                        <div x-show="q.type === 'matching'" class="mt-2.5 space-y-1.5">
                            <span class="block text-[10px] font-medium uppercase tracking-wider text-emerald-700 dark:text-emerald-400">Matching Pairs (Prompt → Correct Match)</span>
                            <template x-for="(pair, mIdx) in (q.matching_items || [])" :key="mIdx">
                                <div class="flex flex-wrap items-center gap-1.5 rounded-xl border border-zinc-200/80 bg-[#fafafa] p-2 dark:border-zinc-800 dark:bg-zinc-950/60">
                                    <input
                                        type="text"
                                        x-model="pair.prompt"
                                        @input="markExamDirty()"
                                        :readonly="!canEditExamQuestions"
                                        placeholder="Left item..."
                                        class="min-w-0 flex-1 rounded-lg border border-zinc-200/80 bg-white px-2 py-1 text-xs text-zinc-800 focus:border-amber-500/60 focus:outline-none dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-200"
                                    />
                                    <span class="text-[11px] text-zinc-400">→</span>
                                    <input
                                        type="text"
                                        x-model="pair.answer"
                                        @input="markExamDirty()"
                                        :readonly="!canEditExamQuestions"
                                        placeholder="Correct match..."
                                        class="min-w-0 flex-1 rounded-lg border border-emerald-500/35 bg-emerald-500/8 px-2 py-1 text-xs font-medium text-emerald-900 focus:border-emerald-500 focus:outline-none dark:border-emerald-500/30 dark:bg-emerald-500/12 dark:text-emerald-200"
                                    />
                                    <label class="flex items-center gap-0.5 rounded-md bg-zinc-200/60 px-1.5 py-0.5 text-[10px] text-zinc-600 dark:bg-zinc-800 dark:text-zinc-300">
                                        <input
                                            type="number"
                                            min="1"
                                            max="100"
                                            x-model.number="pair.points"
                                            @input="markExamDirty()"
                                            :readonly="!canEditExamQuestions"
                                            class="w-7 border-0 bg-transparent p-0 text-right font-mono text-[10px] font-semibold focus:ring-0 focus:outline-none"
                                        />
                                        <span>pt</span>
                                    </label>
                                    <button
                                        x-show="canEditExamQuestions && (q.matching_items || []).length > 1"
                                        type="button"
                                        @click="removeMatchingPair(qIdx, mIdx)"
                                        class="cursor-pointer rounded p-0.5 text-zinc-400 transition hover:text-red-500"
                                        title="Remove matching pair"
                                    >
                                        <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" /></svg>
                                    </button>
                                </div>
                            </template>
                            <button
                                x-show="canEditExamQuestions && (q.matching_items || []).length < 30"
                                type="button"
                                @click="addMatchingPair(qIdx)"
                                class="inline-flex cursor-pointer items-center gap-1 rounded-lg px-2 py-1 text-[11px] font-medium text-zinc-500 transition hover:bg-zinc-100 hover:text-zinc-800 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                            >
                                <span>+ Add matching pair</span>
                            </button>
                        </div>

                        {{-- Type 6: Essay --}}
                        <div x-show="q.type === 'essay'" class="mt-2.5 space-y-2">
                            <div class="flex items-center justify-between gap-2">
                                <span class="text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Essay Grading</span>
                                <div class="inline-flex rounded-lg bg-zinc-100 p-0.5 text-[11px] dark:bg-zinc-800">
                                    <button
                                        type="button"
                                        @click="if (canEditExamQuestions) { q.grading_method = 'ai'; markExamDirty(); }"
                                        class="cursor-pointer rounded-md px-2 py-0.5 font-medium transition"
                                        :class="(q.grading_method || 'ai') === 'ai' ? 'bg-white text-zinc-900 shadow-2xs dark:bg-zinc-900 dark:text-zinc-100' : 'text-zinc-500 dark:text-zinc-400'"
                                    >
                                        AI Assisted
                                    </button>
                                    <button
                                        type="button"
                                        @click="if (canEditExamQuestions) { q.grading_method = 'manual'; markExamDirty(); }"
                                        class="cursor-pointer rounded-md px-2 py-0.5 font-medium transition"
                                        :class="q.grading_method === 'manual' ? 'bg-white text-zinc-900 shadow-2xs dark:bg-zinc-900 dark:text-zinc-100' : 'text-zinc-500 dark:text-zinc-400'"
                                    >
                                        Manual
                                    </button>
                                </div>
                            </div>
                            <input
                                type="text"
                                x-model="q.correct_answer"
                                @input="markExamDirty()"
                                :readonly="!canEditExamQuestions"
                                placeholder="Optional grading rubric / key concepts..."
                                class="w-full rounded-xl border border-zinc-200/80 bg-[#fafafa] px-3 py-1.5 text-xs text-zinc-700 placeholder:text-zinc-400 focus:border-amber-500/60 focus:outline-none dark:border-zinc-800 dark:bg-zinc-950/60 dark:text-zinc-300"
                            />
                        </div>
                    </div>
                </template>
            </div>

            {{-- Quick Add Question Bar --}}
            <div x-show="canEditExamQuestions" class="rounded-2xl border border-dashed border-zinc-200/90 bg-zinc-50/70 p-3 dark:border-zinc-800 dark:bg-zinc-900/40">
                <p class="mb-2 text-[10px] font-medium uppercase tracking-wider text-zinc-400 dark:text-zinc-500">Add question item</p>
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" @click="addExamQuestion('multiple_choice')" class="cursor-pointer rounded-full border border-zinc-200/90 bg-white px-2.5 py-1 text-[11px] font-medium text-zinc-700 transition hover:border-amber-500/50 hover:text-zinc-950 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:text-white">+ Multiple Choice</button>
                    <button type="button" @click="addExamQuestion('true_false')" class="cursor-pointer rounded-full border border-zinc-200/90 bg-white px-2.5 py-1 text-[11px] font-medium text-zinc-700 transition hover:border-amber-500/50 hover:text-zinc-950 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:text-white">+ True / False</button>
                    <button type="button" @click="addExamQuestion('identification')" class="cursor-pointer rounded-full border border-zinc-200/90 bg-white px-2.5 py-1 text-[11px] font-medium text-zinc-700 transition hover:border-amber-500/50 hover:text-zinc-950 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:text-white">+ Identification</button>
                    <button type="button" @click="addExamQuestion('enumeration')" class="cursor-pointer rounded-full border border-zinc-200/90 bg-white px-2.5 py-1 text-[11px] font-medium text-zinc-700 transition hover:border-amber-500/50 hover:text-zinc-950 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:text-white">+ Enumeration</button>
                    <button type="button" @click="addExamQuestion('matching')" class="cursor-pointer rounded-full border border-zinc-200/90 bg-white px-2.5 py-1 text-[11px] font-medium text-zinc-700 transition hover:border-amber-500/50 hover:text-zinc-950 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:text-white">+ Matching</button>
                    <button type="button" @click="addExamQuestion('fill_in_blanks')" class="cursor-pointer rounded-full border border-zinc-200/90 bg-white px-2.5 py-1 text-[11px] font-medium text-zinc-700 transition hover:border-amber-500/50 hover:text-zinc-950 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:text-white">+ Fill in the Blanks</button>
                    <button type="button" @click="addExamQuestion('sequencing')" class="cursor-pointer rounded-full border border-zinc-200/90 bg-white px-2.5 py-1 text-[11px] font-medium text-zinc-700 transition hover:border-amber-500/50 hover:text-zinc-950 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:text-white">+ Sequencing</button>
                    <button type="button" @click="addExamQuestion('essay')" class="cursor-pointer rounded-full border border-zinc-200/90 bg-white px-2.5 py-1 text-[11px] font-medium text-zinc-700 transition hover:border-amber-500/50 hover:text-zinc-950 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:text-white">+ Essay</button>
                </div>
            </div>
        </div>

        {{-- TAB 2: STUDENT VIEW (READ-ONLY PAPER PREVIEW, KEYS HIDDEN) ----------- --}}
        <div x-show="examPreviewTab === 'student'" class="space-y-5" data-ai-exam-student-view>
            <div class="rounded-2xl border border-zinc-200/90 bg-[#fafafa] p-4 dark:border-zinc-800 dark:bg-zinc-900/70">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <span class="rounded-full bg-amber-500/12 px-2 py-0.5 text-[10px] font-semibold uppercase tracking-wide text-amber-700 dark:text-amber-300" x-text="examEditor.term || 'Exam'"></span>
                    <span class="text-[11px] font-medium text-zinc-500 dark:text-zinc-400" x-text="(examEditor.durationMinutes || 60) + ' minutes · ' + computedExamTotalPoints() + ' pts'"></span>
                </div>
                <h2 class="mt-2 text-base font-semibold tracking-tight text-zinc-900 dark:text-zinc-100" x-text="examEditor.title || 'Untitled Exam'"></h2>
                <p class="mt-1 text-xs text-zinc-500 dark:text-zinc-400" x-text="examEditor.sectionLabel || 'All sections'"></p>
                <div class="mt-2 flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-zinc-500 dark:text-zinc-400">
                    <span>Starts: <strong class="font-medium text-zinc-700 dark:text-zinc-300" x-text="formatPreviewDateTime(examEditor.examDateInput) || examEditor.examDateFormatted || 'Tomorrow 9:00 AM'"></strong></span>
                    <span>Ends: <strong class="font-medium text-zinc-700 dark:text-zinc-300" x-text="examEditor.endsAtInput ? formatPreviewDateTime(examEditor.endsAtInput) : 'Open until manually closed'"></strong></span>
                </div>
                <p x-show="examEditor.description" class="mt-2.5 text-xs leading-relaxed text-zinc-600 dark:text-zinc-300" x-text="examEditor.description"></p>
            </div>

            <div x-show="computedStudentParts().length === 0" class="rounded-2xl border border-dashed border-zinc-200 p-6 text-center text-xs text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
                No questions in this draft yet.
            </div>

            <template x-for="part in computedStudentParts()" :key="part.type + part.partNumber">
                <section class="space-y-3">
                    <div class="border-b border-zinc-200/80 pb-1.5 dark:border-zinc-800">
                        <h3 class="text-xs font-semibold uppercase tracking-wider text-zinc-800 dark:text-zinc-200" x-text="part.title"></h3>
                        <p class="mt-0.5 text-[11px] text-zinc-500 dark:text-zinc-400" x-text="part.instructions + ' (' + part.totalPoints + ' pts)'"></p>
                    </div>

                    <div class="space-y-3">
                        <template x-for="(item, iIdx) in part.questions" :key="iIdx">
                            <div class="rounded-2xl border border-zinc-200/80 bg-white p-3.5 dark:border-zinc-800 dark:bg-zinc-900/60">
                                <div class="flex items-start justify-between gap-2">
                                    <p class="text-xs leading-relaxed font-medium text-zinc-900 dark:text-zinc-100">
                                        <span class="me-1 font-mono text-zinc-400" x-text="item.number + '.'"></span>
                                        <span x-text="item.text"></span>
                                    </p>
                                    <span class="shrink-0 rounded-full bg-zinc-100 px-2 py-0.5 font-mono text-[10px] text-zinc-500 dark:bg-zinc-800 dark:text-zinc-400" x-text="item.points + ' pt' + (item.points === 1 ? '' : 's')"></span>
                                </div>

                                <div x-show="item.type === 'multiple_choice' || item.type === 'true_false'" class="mt-2.5 space-y-1.5">
                                    <template x-for="(opt, oIdx) in (item.options || [])" :key="oIdx">
                                        <div class="flex items-center gap-2.5 rounded-xl border border-zinc-200/80 bg-[#fafafa]/70 px-3 py-2 text-xs text-zinc-700 dark:border-zinc-800 dark:bg-zinc-950/50 dark:text-zinc-300">
                                            <span class="h-3.5 w-3.5 shrink-0 rounded-full border border-zinc-300 dark:border-zinc-600"></span>
                                            <span class="font-mono text-[11px] text-zinc-400" x-show="item.type === 'multiple_choice'" x-text="String.fromCharCode(65 + oIdx) + '.'"></span>
                                            <span x-text="opt.text"></span>
                                        </div>
                                    </template>
                                </div>

                                <div x-show="item.type === 'identification'" class="mt-2.5">
                                    <div class="rounded-xl border border-dashed border-zinc-300 bg-[#fafafa]/60 px-3 py-2 text-[11px] text-zinc-400 dark:border-zinc-700 dark:bg-zinc-950/50">
                                        Student enters short answer here...
                                    </div>
                                </div>

                                <div x-show="item.type === 'enumeration'" class="mt-2.5 space-y-1.5">
                                    <template x-for="(eItem, eIdx) in (item.enumeration_items || []).slice(0, item.answer_count || (item.enumeration_items || []).length)" :key="eIdx">
                                        <div class="flex items-center gap-2 rounded-xl border border-dashed border-zinc-300 bg-[#fafafa]/60 px-3 py-1.5 text-[11px] text-zinc-400 dark:border-zinc-700 dark:bg-zinc-950/50">
                                            <span class="font-mono text-zinc-400" x-text="(eIdx + 1) + '.'"></span>
                                            <span>Student lists answer...</span>
                                        </div>
                                    </template>
                                </div>

                                <div x-show="item.type === 'fill_in_blanks'" class="mt-2.5 space-y-1.5">
                                    <template x-for="(blank, bIdx) in (item.blanks || [])" :key="bIdx">
                                        <div class="flex items-center gap-2 rounded-xl border border-dashed border-zinc-300 bg-[#fafafa]/60 px-3 py-1.5 text-[11px] text-zinc-400 dark:border-zinc-700 dark:bg-zinc-950/50">
                                            <span class="font-mono text-zinc-400" x-text="'Blank ' + (bIdx + 1) + ':'"></span>
                                            <span>Student types the missing word...</span>
                                        </div>
                                    </template>
                                </div>

                                <div x-show="item.type === 'sequencing'" class="mt-2.5 space-y-1.5">
                                    <template x-for="(step, sIdx) in (item.sequence_items || [])" :key="sIdx">
                                        <div class="flex items-center gap-2 rounded-xl border border-zinc-200/80 bg-[#fafafa]/70 px-3 py-1.5 text-xs text-zinc-700 dark:border-zinc-800 dark:bg-zinc-950/50 dark:text-zinc-300">
                                            <span class="font-mono text-[10px] text-zinc-400" x-text="(sIdx + 1) + '.'"></span>
                                            <span class="min-w-0 flex-1 truncate" x-text="step.text"></span>
                                            <span class="font-mono text-[10px] text-zinc-400">drag to reorder</span>
                                        </div>
                                    </template>
                                </div>

                                <div x-show="item.type === 'matching'" class="mt-2.5 space-y-2">
                                    <div class="space-y-1.5">
                                        <template x-for="(mPair, mIdx) in (item.matching_items || [])" :key="mIdx">
                                            <div class="flex items-center justify-between gap-2 rounded-xl border border-zinc-200/80 bg-[#fafafa]/70 px-3 py-1.5 text-xs text-zinc-700 dark:border-zinc-800 dark:bg-zinc-950/50 dark:text-zinc-300">
                                                <span x-text="(mIdx + 1) + '. ' + mPair.prompt"></span>
                                                <span class="rounded-md border border-dashed border-zinc-300 px-2 py-0.5 text-[10px] text-zinc-400 dark:border-zinc-700">Select match...</span>
                                            </div>
                                        </template>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-1.5 text-[10px] text-zinc-500 dark:text-zinc-400">
                                        <span class="font-semibold uppercase tracking-wider">Choices:</span>
                                        <template x-for="(choiceLabel, cIdx) in pairAnswersForStudent(item)" :key="cIdx">
                                            <span class="rounded-full bg-zinc-100 px-2 py-0.5 dark:bg-zinc-800" x-text="choiceLabel"></span>
                                        </template>
                                    </div>
                                </div>

                                <div x-show="item.type === 'essay'" class="mt-2.5">
                                    <div class="h-16 rounded-xl border border-dashed border-zinc-300 bg-[#fafafa]/60 px-3 py-2 text-[11px] text-zinc-400 dark:border-zinc-700 dark:bg-zinc-950/50">
                                        Student writes essay response here...
                                    </div>
                                </div>
                            </div>
                        </template>
                    </div>
                </section>
            </template>
        </div>
    </div>

    {{-- Sticky Canvas Footer ----------------------------------------------- --}}
    <div class="shrink-0 space-y-2.5 border-t border-zinc-200/80 bg-[#fafafa]/95 px-4 py-3 dark:border-zinc-800/80 dark:bg-zinc-950/90">
        {{-- Save Inline Changes Row --}}
        <div x-show="examSaveError || examSaveMessage || (canEditExamDraft && examDraftDirty)" class="flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="min-w-0 flex-1">
                <p x-show="examSaveError" class="text-[11px] font-medium text-red-600 dark:text-red-400" x-text="examSaveError"></p>
                <p x-show="!examSaveError && examSaveMessage" class="text-[11px] font-medium text-emerald-600 dark:text-emerald-400" x-text="examSaveMessage"></p>
                <p x-show="!examSaveError && !examSaveMessage && examDraftDirty" class="text-[11px] text-amber-700 dark:text-amber-300">Unsaved inline edits</p>
            </div>
            <div x-show="canEditExamDraft && examDraftDirty" class="flex items-center gap-1.5">
                <button
                    type="button"
                    @click="resetExamEditor()"
                    :disabled="examSaving"
                    class="cursor-pointer rounded-lg px-2.5 py-1 text-[11px] font-medium text-zinc-500 transition hover:bg-zinc-200/60 hover:text-zinc-800 dark:text-zinc-400 dark:hover:bg-zinc-800 dark:hover:text-zinc-200"
                >
                    Discard
                </button>
                <button
                    type="button"
                    @click="saveExamDraft()"
                    :disabled="examSaving"
                    class="cursor-pointer rounded-lg bg-amber-500/15 px-2.5 py-1 text-[11px] font-semibold text-amber-800 transition hover:bg-amber-500/25 disabled:opacity-50 dark:bg-amber-400/15 dark:text-amber-200"
                    x-text="examSaving ? 'Saving...' : (activeExamAction?.status === 'executed' ? 'Save Exam Changes' : 'Save Draft Changes')"
                ></button>
            </div>
        </div>

        {{-- Approval / Post-Approval Row --}}
        <div x-show="activeExamAction?.status === 'pending'" class="flex items-center justify-between gap-2">
            <span class="text-[11px] text-zinc-500 dark:text-zinc-400" x-text="expiresInLabel(activeExamAction) || 'Approval window expired'"></span>
            <div class="flex items-center gap-2">
                <button
                    type="button"
                    @click="rejectAction(activeExamAction)"
                    :disabled="activeExamAction?._loading || actionLoading[activeExamAction?.id] || isStreaming || examSaving"
                    class="cursor-pointer rounded-xl border border-zinc-200 bg-white px-3 py-1.5 text-xs font-medium text-zinc-700 transition hover:bg-zinc-100 disabled:opacity-50 dark:border-zinc-700 dark:bg-zinc-900 dark:text-zinc-300 dark:hover:bg-zinc-800"
                >
                    Reject
                </button>
                <button
                    type="button"
                    @click="approveExamFromPreview()"
                    :disabled="activeExamAction?._loading || actionLoading[activeExamAction?.id] || isStreaming || examSaving"
                    class="cursor-pointer rounded-xl bg-zinc-900 px-3.5 py-1.5 text-xs font-semibold text-white transition hover:bg-zinc-800 disabled:opacity-50 dark:bg-amber-500 dark:text-amber-950 dark:hover:bg-amber-400"
                    x-text="examSaving ? (activeExamAction?.actionType === 'update_exam' ? 'Saving & Updating...' : 'Saving & Creating...') : ((activeExamAction?._loading || actionLoading[activeExamAction?.id]) ? (activeExamAction?.actionType === 'update_exam' ? 'Updating Exam...' : 'Creating Exam...') : (examDraftDirty ? (activeExamAction?.actionType === 'update_exam' ? 'Save & Update Exam' : 'Save & Create Draft Exam') : (activeExamAction?.actionType === 'update_exam' ? 'Approve & Update Exam' : 'Approve & Create Draft Exam')))"
                ></button>
            </div>
        </div>

        <div x-show="activeExamAction?.status === 'executed'" class="flex items-center justify-between gap-2">
            <span
                class="text-xs font-medium text-emerald-700 dark:text-emerald-300"
                x-text="examEditor?.examStatus === 'published' ? 'Published exam in workspace' : (examEditor?.examStatus === 'closed' ? 'Closed exam in workspace' : 'Draft exam saved to workspace')"
            ></span>
            <a
                :href="activeExamAction?.examDraft?.editorUrl || '/admin/exams'"
                target="_top"
                class="inline-flex items-center gap-1.5 rounded-xl bg-emerald-600 px-3 py-1.5 text-xs font-semibold text-white transition hover:bg-emerald-500"
            >
                <span>Open in Exam Editor</span>
                <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3" />
                </svg>
            </a>
        </div>
    </div>
        </div>
    </template>
</aside>
