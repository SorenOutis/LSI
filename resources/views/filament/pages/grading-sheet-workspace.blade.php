<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Collapsible Create / Upload Grading Sheet Drawer --}}
        @if ($showCreateForm)
            <div class="rounded-xl border border-amber-500/40 bg-white p-4 shadow-sm sm:p-5 dark:border-amber-500/30 dark:bg-gray-900">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h2 class="text-base font-semibold text-gray-950 dark:text-white">Create Grading Sheet from Excel</h2>
                        <p class="text-xs text-gray-500 dark:text-gray-400">
                            Choose the School Level, Section, and Term, then upload your Excel workbook. Multi-tab files (like Prelim / Midterm / Final) automatically organize all terms inside that section.
                        </p>
                    </div>
                    <x-filament::button size="sm" color="gray" wire:click="closeCreateForm">
                        Cancel
                    </x-filament::button>
                </div>

                @php
                    $uploadSectionOptions = ['' => 'Select section...'];
                    foreach ($this->uploadSections as $sec) {
                        $uploadSectionOptions[(string) $sec->id] = $sec->name;
                    }
                    $uploadShsTrackOptions = ['auto' => 'Auto-detect from Excel'] + $this->shsTrackOptions;
                @endphp

                <form wire:submit="analyzeUpload" class="mt-4 grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-6">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">School Level</label>
                        <x-grading-select
                            wire:key="upload-level-select-{{ $uploadSchoolLevel }}"
                            :options="['college' => 'College', 'senior_high' => 'Senior High School']"
                            :selected="$uploadSchoolLevel"
                            :min-width="200"
                            on-select="$wire.set('uploadSchoolLevel', value)"
                        />
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Section</label>
                        <x-grading-select
                            wire:key="upload-section-select-{{ $uploadSchoolLevel }}-{{ $uploadSectionId ?? 'none' }}"
                            :options="$uploadSectionOptions"
                            :selected="$uploadSectionId !== null ? (string) $uploadSectionId : ''"
                            placeholder="Select section..."
                            :searchable="true"
                            search-placeholder="Search section..."
                            :min-width="220"
                            on-select="$wire.set('uploadSectionId', value ? Number(value) : null)"
                        />
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Term / Period</label>
                        <x-grading-select
                            wire:key="upload-term-select-{{ $uploadSectionId ?? 'none' }}-{{ $uploadTerm }}"
                            :options="$this->uploadTermOptions"
                            :selected="$uploadTerm"
                            placeholder="Select term..."
                            :min-width="240"
                            on-select="$wire.set('uploadTerm', value)"
                        />
                    </div>

                    @if ($uploadSchoolLevel === 'senior_high')
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">SHS Track / Formula</label>
                            <x-grading-select
                                wire:key="upload-shs-track-select-{{ $uploadShsTrack }}"
                                :options="$uploadShsTrackOptions"
                                :selected="$uploadShsTrack"
                                :min-width="280"
                                on-select="$wire.set('uploadShsTrack', value)"
                            />
                        </div>
                    @endif

                    <div class="{{ $uploadSchoolLevel === 'senior_high' ? '' : 'lg:col-span-2' }}">
                        <label class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Excel File (.xlsx / .xls / .csv)</label>
                        <input type="file" wire:model="uploadFile" accept=".xlsx,.xls,.csv" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-white/15 dark:bg-gray-800 dark:text-white" />
                        @error('uploadFile') <p class="mt-1 text-xs text-danger-600">{{ $message }}</p> @enderror
                    </div>

                    <div class="flex items-end">
                        <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="analyzeUpload,uploadFile" class="w-full">
                            <span wire:loading.remove wire:target="analyzeUpload">Analyze &amp; Create Draft</span>
                            <span wire:loading wire:target="analyzeUpload">Analyzing formulas...</span>
                        </x-filament::button>
                    </div>
                </form>

                {{-- Staged AI Loading Banner --}}
                <div wire:loading.flex wire:target="analyzeUpload" class="mt-4 items-center gap-3 rounded-lg border border-amber-500/30 bg-amber-500/10 px-4 py-3 text-xs text-amber-800 dark:text-amber-300">
                    <x-filament::loading-indicator class="h-4 w-4 shrink-0" />
                    <div>
                        <p class="font-semibold">Analyzing grading sheet...</p>
                        <p class="opacity-85">Reading Excel sheets &amp; raw formulas → Translating weights &amp; Performance Task categories with AI → Matching students to section roster...</p>
                    </div>
                </div>
            </div>
        @endif

        {{-- VIEW 1: Grading Sheets Hub (Filament-style Section Table + Mobile Cards) --}}
        @if (! $activeSheetId && ! $viewingFfg && ! $viewingShsFinal)
            @php
                $filterSectionOptions = ['' => 'All Sections'];
                foreach ($this->filterSections as $sec) {
                    $filterSectionOptions[(string) $sec->id] = $sec->name;
                }
            @endphp
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
                {{-- Table Header Toolbar --}}
                <div class="flex flex-col gap-3 border-b border-gray-200 px-4 py-3.5 sm:flex-row sm:items-center sm:justify-between sm:px-5 dark:border-white/10">
                    <div class="flex items-center gap-2 max-sm:w-full">
                        <x-grading-select
                            wire:key="hub-filter-level-{{ $filterSchoolLevel }}"
                            class="min-w-0 max-sm:flex-1 sm:w-36"
                            :options="['all' => 'All Levels', 'college' => 'College', 'senior_high' => 'Senior High']"
                            :selected="$filterSchoolLevel"
                            button-class="!py-1.5"
                            :min-width="160"
                            on-select="$wire.set('filterSchoolLevel', value)"
                        />
                        <x-grading-select
                            wire:key="hub-filter-section-{{ $filterSchoolLevel }}-{{ $filterSectionId ?? 'all' }}"
                            class="min-w-0 max-sm:flex-1 sm:w-44"
                            :options="$filterSectionOptions"
                            :selected="$filterSectionId !== null ? (string) $filterSectionId : ''"
                            placeholder="All Sections"
                            :searchable="true"
                            search-placeholder="Search section..."
                            button-class="!py-1.5"
                            :min-width="200"
                            on-select="$wire.set('filterSectionId', value ? Number(value) : null)"
                        />
                    </div>

                    <div class="flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-1.5 max-sm:w-full sm:w-64 dark:border-white/15 dark:bg-white/5">
                        <x-filament::icon icon="heroicon-m-magnifying-glass" class="h-4 w-4 shrink-0 text-gray-400" />
                        <input
                            type="search"
                            wire:model.live.debounce.300ms="search"
                            placeholder="Search section or file..."
                            style="background-color: transparent;"
                            class="w-full border-0 !bg-transparent p-0 text-xs text-gray-900 placeholder:text-gray-400 focus:outline-none focus:ring-0 dark:text-white dark:placeholder:text-gray-500"
                        />
                    </div>
                </div>

                @if (empty($this->sectionGroups))
                    <div class="flex flex-col items-center justify-center px-6 py-12 text-center">
                        <p class="text-sm font-semibold text-gray-900 dark:text-white">No grading sheets found</p>
                        <p class="mt-1 max-w-md text-xs text-gray-500 dark:text-gray-400">
                            Click <strong>Create Grading Sheet</strong> to upload an Excel workbook (.xlsx, .xls, .csv). All terms for that section will be organized in one row.
                        </p>
                    </div>
                @else
                    {{-- Mobile List View (Zero Horizontal Scroll) --}}
                    <div class="divide-y divide-gray-200 md:hidden dark:divide-white/10">
                        @foreach ($this->sectionGroups as $group)
                            <div class="space-y-3 p-4">
                                <div class="flex items-start justify-between gap-2">
                                    <div class="min-w-0 space-y-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <button
                                                type="button"
                                                wire:click="openSheet({{ $group['latest_sheet_id'] }})"
                                                class="inline-flex items-center rounded-md border border-amber-500/40 bg-amber-500/10 px-2.5 py-0.5 text-xs font-semibold text-amber-700 dark:text-amber-300"
                                            >
                                                {{ $group['section_name'] }}
                                            </button>
                                            <span class="inline-flex items-center rounded-md border border-gray-200 bg-gray-100 px-2 py-0.5 text-[11px] font-medium text-gray-700 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                                                {{ $group['school_level'] === 'senior_high' ? 'Senior High' : 'College' }}
                                            </span>
                                        </div>
                                        @if ($group['latest_source_filename'] !== '')
                                            <p class="flex items-center gap-1 truncate text-[11px] text-gray-500 dark:text-gray-400">
                                                <x-filament::icon icon="heroicon-o-document-text" class="h-3.5 w-3.5 shrink-0 text-emerald-500" />
                                                <span class="truncate">{{ $group['latest_source_filename'] }}</span>
                                            </p>
                                        @endif
                                    </div>

                                    <span class="shrink-0 rounded-md border border-gray-200 bg-gray-100 px-2 py-0.5 text-[11px] font-medium tabular-nums text-gray-700 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                                        {{ $group['matched_rows'] }} / {{ $group['total_rows'] }} students
                                    </span>
                                </div>

                                <div class="flex flex-wrap items-center gap-1.5">
                                    @foreach ($group['terms'] as $termItem)
                                        @if ($termItem['sheet_id'])
                                            <button
                                                type="button"
                                                wire:click="openSheet({{ $termItem['sheet_id'] }})"
                                                class="inline-flex items-center gap-1.5 rounded-md border px-2.5 py-1 text-xs font-medium transition {{ $termItem['status'] === 'published' ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'border-amber-500/40 bg-amber-500/10 text-amber-700 dark:text-amber-300' }}"
                                            >
                                                <span>{{ $termItem['short_label'] }}</span>
                                                <span class="text-[10px] opacity-80">{{ $termItem['status'] === 'published' ? '●' : '○' }}</span>
                                            </button>
                                        @else
                                            <button
                                                type="button"
                                                wire:click="openSectionTerm({{ $group['section_id'] }}, '{{ addslashes($termItem['key']) }}')"
                                                class="inline-flex items-center rounded-md border border-dashed border-gray-300 px-2.5 py-1 text-xs font-medium text-gray-500 dark:border-white/15 dark:text-gray-400"
                                            >
                                                + {{ $termItem['short_label'] }}
                                            </button>
                                        @endif
                                    @endforeach
                                    @if ($group['school_level'] === 'college')
                                        <button
                                            type="button"
                                            wire:click="openFfg({{ $group['section_id'] }})"
                                            class="inline-flex items-center gap-1 rounded-md border border-indigo-500/40 bg-indigo-500/10 px-2.5 py-1 text-xs font-semibold text-indigo-700 dark:text-indigo-300"
                                        >
                                            <span>FFG</span>
                                        </button>
                                    @else
                                        <button
                                            type="button"
                                            wire:click="openShsFinal({{ $group['section_id'] }})"
                                            class="inline-flex items-center gap-1 rounded-md border border-indigo-500/40 bg-indigo-500/10 px-2.5 py-1 text-xs font-semibold text-indigo-700 dark:text-indigo-300"
                                        >
                                            <span>Final Semestral</span>
                                        </button>
                                    @endif
                                </div>

                                <div class="flex items-center justify-between pt-1 text-xs">
                                    <span class="text-[11px] text-gray-500 dark:text-gray-400">{{ $group['updated_at']?->diffForHumans() ?? '—' }}</span>
                                    <div class="flex items-center gap-4">
                                        <button type="button" wire:click="openSheet({{ $group['latest_sheet_id'] }})" class="inline-flex items-center gap-1 font-semibold text-amber-600 dark:text-amber-400">
                                            <x-filament::icon icon="heroicon-m-pencil-square" class="h-4 w-4" />
                                            <span>Edit</span>
                                        </button>
                                        <button type="button" wire:click="exportSheetById({{ $group['latest_sheet_id'] }})" class="inline-flex items-center gap-1 font-semibold text-gray-600 dark:text-gray-300">
                                            <x-filament::icon icon="heroicon-m-arrow-down-tray" class="h-4 w-4" />
                                            <span>Export</span>
                                        </button>
                                        <button type="button" wire:click="deleteSectionSheets({{ $group['section_id'] }})" wire:confirm="Delete all grading sheets for {{ $group['section_name'] }}?" class="inline-flex items-center gap-1 font-semibold text-red-600 dark:text-red-400">
                                            <x-filament::icon icon="heroicon-m-trash" class="h-4 w-4" />
                                            <span>Delete</span>
                                        </button>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>

                    {{-- Desktop Filament-style Table --}}
                    <div class="overflow-x-auto max-md:hidden">
                        <table class="min-w-full divide-y divide-gray-200 text-sm dark:divide-white/10">
                            <thead class="bg-gray-50 dark:bg-white/5">
                                <tr>
                                    <th class="whitespace-nowrap px-4 py-3 text-left text-xs font-semibold text-gray-700 dark:text-gray-200">Section</th>
                                    <th class="whitespace-nowrap px-3 py-3 text-left text-xs font-semibold text-gray-700 dark:text-gray-200">Level</th>
                                    <th class="whitespace-nowrap px-3 py-3 text-left text-xs font-semibold text-gray-700 dark:text-gray-200">Terms / Period</th>
                                    <th class="whitespace-nowrap px-3 py-3 text-left text-xs font-semibold text-gray-700 dark:text-gray-200">Source File</th>
                                    <th class="whitespace-nowrap px-3 py-3 text-center text-xs font-semibold text-gray-700 dark:text-gray-200">Students</th>
                                    <th class="whitespace-nowrap px-3 py-3 text-left text-xs font-semibold text-gray-700 dark:text-gray-200">Updated</th>
                                    <th class="whitespace-nowrap px-4 py-3 text-right text-xs font-semibold text-gray-700 dark:text-gray-200"></th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                @foreach ($this->sectionGroups as $group)
                                    <tr class="transition hover:bg-gray-50 dark:hover:bg-white/5">
                                        <td class="whitespace-nowrap px-4 py-3.5">
                                            <button
                                                type="button"
                                                wire:click="openSheet({{ $group['latest_sheet_id'] }})"
                                                class="inline-flex items-center rounded-md border border-amber-500/40 bg-amber-500/10 px-2.5 py-0.5 text-xs font-semibold text-amber-700 hover:bg-amber-500/20 dark:text-amber-300"
                                            >
                                                {{ $group['section_name'] }}
                                            </button>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3.5">
                                            <span class="inline-flex items-center rounded-md border border-gray-200 bg-gray-100 px-2 py-0.5 text-xs font-medium text-gray-700 dark:border-white/10 dark:bg-white/5 dark:text-gray-300">
                                                {{ $group['school_level'] === 'senior_high' ? 'Senior High' : 'College' }}
                                            </span>
                                        </td>
                                        <td class="px-4 py-3.5">
                                            <div class="flex flex-wrap items-center gap-1.5">
                                                @foreach ($group['terms'] as $termItem)
                                                    @if ($termItem['sheet_id'])
                                                        <button
                                                            type="button"
                                                            wire:click="openSheet({{ $termItem['sheet_id'] }})"
                                                            class="inline-flex items-center gap-1.5 rounded-md border px-2 py-0.5 text-xs font-medium transition {{ $termItem['status'] === 'published' ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-700 hover:bg-emerald-500/20 dark:text-emerald-300' : 'border-amber-500/40 bg-amber-500/10 text-amber-700 hover:bg-amber-500/20 dark:text-amber-300' }}"
                                                            title="{{ $termItem['matched_count'] }} matched · {{ $termItem['column_count'] }} activities"
                                                        >
                                                            <span>{{ $termItem['short_label'] }}</span>
                                                            <span class="text-[10px] opacity-80">
                                                                {{ $termItem['status'] === 'published' ? '●' : '○' }}
                                                            </span>
                                                        </button>
                                                    @else
                                                        <button
                                                            type="button"
                                                            wire:click="openSectionTerm({{ $group['section_id'] }}, '{{ addslashes($termItem['key']) }}')"
                                                            class="inline-flex items-center rounded-md border border-dashed border-gray-300 px-2 py-0.5 text-xs font-medium text-gray-500 transition hover:border-amber-500 hover:text-amber-600 dark:border-white/15 dark:text-gray-400 dark:hover:border-amber-500/60 dark:hover:text-amber-300"
                                                            title="Create {{ $termItem['label'] }} draft for {{ $group['section_name'] }}"
                                                        >
                                                            + {{ $termItem['short_label'] }}
                                                        </button>
                                                    @endif
                                                @endforeach
                                                @if ($group['school_level'] === 'college')
                                                    <button
                                                        type="button"
                                                        wire:click="openFfg({{ $group['section_id'] }})"
                                                        class="inline-flex items-center gap-1 rounded-md border border-indigo-500/40 bg-indigo-500/10 px-2 py-0.5 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-500/20 dark:text-indigo-300"
                                                        title="View live Final Final Grade (30% Prelim + 30% Midterm + 40% TFG)"
                                                    >
                                                        <span>FFG</span>
                                                    </button>
                                                @else
                                                    <button
                                                        type="button"
                                                        wire:click="openShsFinal({{ $group['section_id'] }})"
                                                        class="inline-flex items-center gap-1 rounded-md border border-indigo-500/40 bg-indigo-500/10 px-2 py-0.5 text-xs font-semibold text-indigo-700 transition hover:bg-indigo-500/20 dark:text-indigo-300"
                                                        title="View live SHS Final Semestral Grade (ROUND(AVERAGE(Q1, Q2), 0))"
                                                    >
                                                        <span>Final Semestral</span>
                                                    </button>
                                                @endif
                                            </div>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3.5 text-xs text-gray-600 dark:text-gray-300">
                                            @if ($group['latest_source_filename'] !== '')
                                                <span class="inline-flex max-w-[200px] items-center gap-1.5 truncate" title="{{ $group['latest_source_filename'] }}">
                                                    <x-filament::icon icon="heroicon-o-document-text" class="h-3.5 w-3.5 shrink-0 text-emerald-500" />
                                                    <span class="truncate">{{ $group['latest_source_filename'] }}</span>
                                                </span>
                                            @else
                                                <span class="text-gray-400">—</span>
                                            @endif
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3.5 text-center">
                                            <span class="inline-flex items-center rounded-md border border-gray-200 bg-gray-100 px-2 py-0.5 text-xs font-medium tabular-nums text-gray-700 dark:border-white/10 dark:bg-white/5 dark:text-gray-300" title="Matched / Total rows">
                                                {{ $group['matched_rows'] }} / {{ $group['total_rows'] }}
                                            </span>
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3.5 text-xs text-gray-500 dark:text-gray-400">
                                            {{ $group['updated_at']?->diffForHumans() ?? '—' }}
                                        </td>
                                        <td class="whitespace-nowrap px-4 py-3.5 text-right">
                                            <div class="inline-flex items-center justify-end gap-3">
                                                <button
                                                    type="button"
                                                    wire:click="openSheet({{ $group['latest_sheet_id'] }})"
                                                    class="inline-flex items-center gap-1 text-xs font-semibold text-amber-600 hover:underline dark:text-amber-400"
                                                    title="View & edit grading sheets for {{ $group['section_name'] }}"
                                                >
                                                    <x-filament::icon icon="heroicon-m-pencil-square" class="h-4 w-4" />
                                                    <span>Edit</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    wire:click="exportSheetById({{ $group['latest_sheet_id'] }})"
                                                    class="inline-flex items-center gap-1 text-xs font-semibold text-gray-600 hover:text-gray-900 hover:underline dark:text-gray-300 dark:hover:text-white"
                                                    title="Export latest sheet as Excel (.xlsx)"
                                                >
                                                    <x-filament::icon icon="heroicon-m-arrow-down-tray" class="h-4 w-4" />
                                                    <span>Export</span>
                                                </button>
                                                <button
                                                    type="button"
                                                    wire:click="deleteSectionSheets({{ $group['section_id'] }})"
                                                    wire:confirm="Delete all grading sheets for {{ $group['section_name'] }}?"
                                                    class="inline-flex items-center gap-1 text-xs font-semibold text-red-600 hover:underline dark:text-red-400"
                                                    title="Delete all grading sheets for {{ $group['section_name'] }}"
                                                >
                                                    <x-filament::icon icon="heroicon-m-trash" class="h-4 w-4" />
                                                    <span>Delete</span>
                                                </button>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        @endif

        {{-- VIEW 2: Inside a Section (Term Tabs + Interactive Editor / Live FFG or SHS Semestral Report) --}}
        @if ($activeSheetId || $viewingFfg || $viewingShsFinal)
            <div class="space-y-5 rounded-xl border border-gray-200 bg-white p-4 shadow-sm sm:p-5 dark:border-white/10 dark:bg-gray-900">
                {{-- Section Breadcrumb & Term Tabs --}}
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 pb-4 dark:border-white/10">
                    <div class="flex flex-wrap items-center gap-3">
                        <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-left" wire:click="closeSection">
                            All Grading Sheets
                        </x-filament::button>
                        <div class="flex items-center gap-2">
                            <div
                                x-data="{ open: false, q: '' }"
                                x-on:keydown.escape.window="open = false"
                                class="relative"
                            >
                                <button
                                    type="button"
                                    x-on:click="open = ! open; if (open) { q = ''; $nextTick(() => $refs.secSearch?.focus()); }"
                                    class="inline-flex items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-semibold text-gray-900 shadow-sm transition hover:border-amber-500/60 dark:border-white/15 dark:bg-gray-800 dark:text-white dark:hover:border-amber-500/60"
                                    title="Assign this grading sheet to a section"
                                    aria-haspopup="listbox"
                                    :aria-expanded="open"
                                >
                                    <span>{{ $activeSectionName ?: 'Select Section' }}</span>
                                    <x-filament::icon icon="heroicon-m-chevron-down" class="h-4 w-4 text-gray-400 transition" ::class="open ? 'rotate-180' : ''" />
                                </button>

                                <div
                                    x-show="open"
                                    x-cloak
                                    x-on:click.outside="open = false"
                                    class="absolute left-0 z-40 mt-1.5 w-64 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-xl dark:border-white/10 dark:bg-gray-900"
                                >
                                    <div class="border-b border-gray-200 p-2 dark:border-white/10">
                                        <div class="flex items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-2.5 py-1.5 dark:border-white/10 dark:bg-white/5">
                                            <x-filament::icon icon="heroicon-m-magnifying-glass" class="h-3.5 w-3.5 shrink-0 text-gray-400" />
                                            <input
                                                x-ref="secSearch"
                                                type="search"
                                                x-model="q"
                                                placeholder="Search section..."
                                                style="background-color: transparent;"
                                                class="w-full border-0 !bg-transparent p-0 text-xs text-gray-900 placeholder:text-gray-400 focus:outline-none focus:ring-0 dark:text-white dark:placeholder:text-gray-500"
                                            />
                                        </div>
                                    </div>
                                    <div class="max-h-60 overflow-y-auto py-1">
                                        @foreach ($this->activeSectionOptions as $secOption)
                                            <button
                                                type="button"
                                                x-show="! q.trim() || {{ Illuminate\Support\Js::from(mb_strtolower($secOption->name)) }}.includes(q.trim().toLowerCase())"
                                                x-on:click="open = false; $wire.changeActiveSection({{ (int) $secOption->id }})"
                                                class="flex w-full items-center justify-between gap-2 px-3.5 py-2 text-left text-xs transition hover:bg-gray-100 dark:hover:bg-white/5 {{ (int) $activeSectionId === (int) $secOption->id ? 'bg-amber-500/10 font-semibold text-amber-700 dark:text-amber-300' : 'font-medium text-gray-700 dark:text-gray-200' }}"
                                            >
                                                <span class="truncate">{{ $secOption->name }}</span>
                                                @if ((int) $activeSectionId === (int) $secOption->id)
                                                    <x-filament::icon icon="heroicon-m-check" class="h-4 w-4 shrink-0 text-amber-500" />
                                                @endif
                                            </button>
                                        @endforeach
                                    </div>
                                </div>
                            </div>
                            <span class="rounded bg-gray-100 px-2 py-0.5 text-[11px] font-medium text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                {{ $activeSchoolLevel === 'senior_high' ? 'Senior High' : 'College' }}
                            </span>
                        </div>
                    </div>

                    {{-- Term Tabs inside this Section --}}
                    @if (! empty($this->activeSectionTerms))
                        <div class="flex flex-wrap items-center gap-1.5">
                            @foreach ($this->activeSectionTerms as $tab)
                                @if ($tab['sheet_id'])
                                    <button
                                        wire:key="term-tab-{{ $activeSectionId }}-{{ $tab['key'] }}-{{ $tab['is_active'] ? 'on' : 'off' }}"
                                        type="button"
                                        wire:click="openSheet({{ $tab['sheet_id'] }})"
                                        class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition {{ $tab['is_active'] ? 'border-amber-500 bg-amber-500/15 text-amber-800 dark:text-amber-300' : 'border-gray-200 bg-gray-50 text-gray-700 hover:border-gray-300 dark:border-white/10 dark:bg-white/5 dark:text-gray-300 dark:hover:border-white/20' }}"
                                    >
                                        <span>{{ $tab['short_label'] }}</span>
                                        <span class="rounded-full px-1.5 py-0 text-[10px] uppercase {{ $tab['status'] === 'published' ? 'bg-emerald-500/20 text-emerald-700 dark:text-emerald-300' : 'bg-amber-500/20 text-amber-700 dark:text-amber-300' }}">
                                            {{ $tab['status'] === 'published' ? 'Published' : 'Draft' }}
                                        </span>
                                    </button>
                                @else
                                    <button
                                        type="button"
                                        wire:click="switchOrCreateTerm('{{ addslashes($tab['key']) }}')"
                                        wire:loading.attr="disabled"
                                        class="inline-flex items-center gap-1 rounded-lg border border-dashed border-gray-300 px-3 py-1.5 text-xs font-medium text-gray-500 transition hover:border-amber-500 hover:text-amber-600 dark:border-white/15 dark:text-gray-400 dark:hover:border-amber-500/60 dark:hover:text-amber-300"
                                    >
                                        <span>+ {{ $tab['short_label'] }}</span>
                                    </button>
                                @endif
                            @endforeach
                            @if ($activeSchoolLevel === 'college')
                                <button
                                    wire:key="term-tab-{{ $activeSectionId }}-FFG-{{ $viewingFfg ? 'on' : 'off' }}"
                                    type="button"
                                    wire:click="openFfg"
                                    class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition {{ $viewingFfg ? 'border-indigo-500 bg-indigo-500/15 text-indigo-800 dark:text-indigo-300' : 'border-indigo-500/30 bg-indigo-500/5 text-indigo-700 hover:border-indigo-500/60 dark:text-indigo-300' }}"
                                    title="Final Grade Report: 30% Prelim + 30% Midterm + 40% TFG"
                                >
                                    <span>FFG</span>
                                    <span class="rounded-full bg-indigo-500/20 px-1.5 py-0 text-[10px] uppercase text-indigo-700 dark:text-indigo-300">
                                        Final Report
                                    </span>
                                </button>
                            @elseif ($activeSchoolLevel === 'senior_high')
                                <button
                                    wire:key="term-tab-{{ $activeSectionId }}-SHS-FINAL-{{ $viewingShsFinal ? 'on' : 'off' }}"
                                    type="button"
                                    wire:click="openShsFinal"
                                    class="inline-flex items-center gap-1.5 rounded-lg border px-3 py-1.5 text-xs font-semibold transition {{ $viewingShsFinal ? 'border-indigo-500 bg-indigo-500/15 text-indigo-800 dark:text-indigo-300' : 'border-indigo-500/30 bg-indigo-500/5 text-indigo-700 hover:border-indigo-500/60 dark:text-indigo-300' }}"
                                    title="SHS Final Semestral Grade: ROUND(AVERAGE(Q1, Q2), 0)"
                                >
                                    <span>Final Semestral</span>
                                    <span class="rounded-full bg-indigo-500/20 px-1.5 py-0 text-[10px] uppercase text-indigo-700 dark:text-indigo-300">
                                        Report
                                    </span>
                                </button>
                            @endif
                        </div>
                    @endif
                </div>

                @if ($viewingFfg)
                    @php
                        $ffgRows = $this->ffgRows;
                        $ffgSummary = $this->ffgSummary;
                    @endphp
                    <div class="space-y-4">
                        <div class="flex flex-col gap-3 border-b border-gray-200 pb-4 lg:flex-row lg:items-center lg:justify-between dark:border-white/10">
                            <div class="space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-base font-bold text-gray-900 dark:text-white">Final Grade Report (FFG)</h3>
                                    <span class="rounded-full bg-indigo-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-indigo-700 dark:text-indigo-300">
                                        30% Prelim + 30% Midterm + 40% TFG
                                    </span>
                                    <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-[11px] font-medium text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                        Rounded Whole Number • Outstanding ≥ 85 • Passing ≥ 75
                                    </span>
                                </div>
                                <p class="text-xs text-gray-500 dark:text-gray-400">
                                    Live computation across Prelim, Midterm, and Final (TFG) grading sheets (attendance columns excluded).
                                </p>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <x-filament::button
                                    size="sm"
                                    color="gray"
                                    icon="heroicon-m-pencil-square"
                                    wire:click="toggleFfgSignatoriesForm"
                                >
                                    Signatories
                                </x-filament::button>
                                <x-filament::button
                                    size="sm"
                                    color="gray"
                                    icon="heroicon-m-arrow-down-tray"
                                    wire:click="exportFfgSheet"
                                    wire:loading.attr="disabled"
                                    wire:target="exportFfgSheet"
                                >
                                    Export FFG (.xlsx)
                                </x-filament::button>
                                <x-filament::button
                                    size="sm"
                                    color="success"
                                    icon="heroicon-m-check-circle"
                                    wire:click="publishFfgGrades"
                                    wire:loading.attr="disabled"
                                    wire:target="publishFfgGrades"
                                >
                                    Publish &amp; Sync FFG to Grades
                                </x-filament::button>
                            </div>
                        </div>

                        @if ($showFfgSignatoriesForm)
                            <div class="rounded-xl border border-gray-200 bg-gray-50 p-4 dark:border-white/10 dark:bg-white/5">
                                <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
                                    <div>
                                        <h4 class="text-xs font-bold text-gray-900 dark:text-white">Configure FFG Report Signatories &amp; Certification</h4>
                                        <p class="text-[11px] text-gray-500 dark:text-gray-400">
                                            {{ $ffgHasSectionSignatoryOverride ? 'Using section-specific overrides for this class.' : 'Using workspace defaults (or save overrides for this section only).' }}
                                        </p>
                                    </div>
                                    <button
                                        type="button"
                                        wire:click="toggleFfgSignatoriesForm"
                                        class="text-xs font-medium text-gray-500 hover:text-gray-800 dark:text-gray-400 dark:hover:text-gray-200"
                                    >
                                        Close
                                    </button>
                                </div>

                                <div class="grid grid-cols-1 gap-3 md:grid-cols-3">
                                    <div class="space-y-2 rounded-lg border border-gray-200 bg-white p-3 dark:border-white/10 dark:bg-gray-900">
                                        <div class="text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Prepared by</div>
                                        <div>
                                            <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-300">Name</label>
                                            <input type="text" wire:model="ffgPreparedByName" placeholder="e.g. Ortiz P. Bugtong Jr" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-white/15 dark:bg-gray-950 dark:text-white" />
                                        </div>
                                        <div>
                                            <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-300">Role / Title</label>
                                            <input type="text" wire:model="ffgPreparedByTitle" placeholder="Instructor" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-white/15 dark:bg-gray-950 dark:text-white" />
                                        </div>
                                    </div>

                                    <div class="space-y-2 rounded-lg border border-gray-200 bg-white p-3 dark:border-white/10 dark:bg-gray-900">
                                        <div class="text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Noted by</div>
                                        <div>
                                            <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-300">Name</label>
                                            <input type="text" wire:model="ffgNotedByName" placeholder="e.g. Narvey A. Sarol" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-white/15 dark:bg-gray-950 dark:text-white" />
                                        </div>
                                        <div>
                                            <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-300">Role / Title</label>
                                            <input type="text" wire:model="ffgNotedByTitle" placeholder="VP for Academic Affairs" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-white/15 dark:bg-gray-950 dark:text-white" />
                                        </div>
                                    </div>

                                    <div class="space-y-2 rounded-lg border border-gray-200 bg-white p-3 dark:border-white/10 dark:bg-gray-900">
                                        <div class="text-[11px] font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Submitted to</div>
                                        <div>
                                            <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-300">Name</label>
                                            <input type="text" wire:model="ffgSubmittedToName" placeholder="e.g. Jocelyn M. Pilacan" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-white/15 dark:bg-gray-950 dark:text-white" />
                                        </div>
                                        <div>
                                            <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-300">Role / Title</label>
                                            <input type="text" wire:model="ffgSubmittedToTitle" placeholder="School Registrar" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-white/15 dark:bg-gray-950 dark:text-white" />
                                        </div>
                                    </div>
                                </div>

                                <div class="mt-3">
                                    <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-300">Certification Statement</label>
                                    <textarea rows="2" wire:model="ffgCertificationText" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs text-gray-900 dark:border-white/15 dark:bg-gray-950 dark:text-white"></textarea>
                                </div>

                                <div class="mt-3 flex flex-wrap items-center justify-end gap-2">
                                    <x-filament::button size="xs" color="gray" wire:click="saveFfgSignatories(false)">
                                        Save for This Section
                                    </x-filament::button>
                                    <x-filament::button size="xs" color="primary" wire:click="saveFfgSignatories(true)">
                                        Save as Workspace Default
                                    </x-filament::button>
                                </div>
                            </div>
                        @endif

                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="rounded-lg border border-gray-200 bg-gray-50 px-3 py-1.5 font-medium text-gray-700 dark:border-white/10 dark:bg-white/5 dark:text-gray-200">
                                Enrolled: <strong class="tabular-nums">{{ $ffgSummary['total'] }}</strong>
                            </span>
                            <span class="rounded-lg border border-indigo-500/30 bg-indigo-500/10 px-3 py-1.5 font-medium text-indigo-700 dark:text-indigo-300">
                                Outstanding: <strong class="tabular-nums">{{ $ffgSummary['outstanding'] }}</strong>
                            </span>
                            <span class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-1.5 font-medium text-emerald-700 dark:text-emerald-300">
                                Passed: <strong class="tabular-nums">{{ $ffgSummary['passed'] }}</strong>
                            </span>
                            <span class="rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-1.5 font-medium text-red-700 dark:text-red-300">
                                Failed: <strong class="tabular-nums">{{ $ffgSummary['failed'] }}</strong>
                            </span>
                            <span class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-1.5 font-medium text-amber-700 dark:text-amber-300">
                                DROPPED: <strong class="tabular-nums">{{ $ffgSummary['dropped'] }}</strong>
                            </span>
                            <span class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-1.5 font-medium text-amber-700 dark:text-amber-300">
                                INC: <strong class="tabular-nums">{{ $ffgSummary['inc'] }}</strong>
                            </span>
                            <span class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-1.5 font-medium text-amber-700 dark:text-amber-300">
                                NFE: <strong class="tabular-nums">{{ $ffgSummary['nfe'] }}</strong>
                            </span>
                            <span class="rounded-lg border border-gray-300 bg-gray-100 px-3 py-1.5 font-medium text-gray-600 dark:border-white/15 dark:bg-white/5 dark:text-gray-300">
                                Incomplete: <strong class="tabular-nums">{{ $ffgSummary['incomplete'] }}</strong>
                            </span>
                        </div>

                        @if (empty($ffgRows))
                            <div class="rounded-xl border border-dashed border-gray-300 px-6 py-10 text-center text-xs text-gray-500 dark:border-white/15 dark:text-gray-400">
                                No College grading sheets or grades recorded yet for <strong>{{ $activeSectionName }}</strong>. Upload or fill Prelim, Midterm, and Final first.
                            </div>
                        @else
                            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-white/10">
                                <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-white/10">
                                    <thead class="bg-gray-100 dark:bg-white/5">
                                        <tr>
                                            <th class="px-3 py-2.5 text-left font-semibold text-gray-700 dark:text-gray-200">#</th>
                                            <th class="px-3 py-2.5 text-left font-semibold text-gray-700 dark:text-gray-200">Student</th>
                                            <th class="px-3 py-2.5 text-left font-semibold text-gray-700 dark:text-gray-200">Matched Account</th>
                                            <th class="px-3 py-2.5 text-center font-semibold text-gray-700 dark:text-gray-200">Prelim (30%)</th>
                                            <th class="px-3 py-2.5 text-center font-semibold text-gray-700 dark:text-gray-200">Midterm (30%)</th>
                                            <th class="px-3 py-2.5 text-center font-semibold text-gray-700 dark:text-gray-200">TFG / Final (40%)</th>
                                            <th class="px-3 py-2.5 text-center font-semibold text-indigo-700 dark:text-indigo-300">FFG</th>
                                            <th class="px-3 py-2.5 text-center font-semibold text-gray-700 dark:text-gray-200">Remarks</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                        @foreach ($ffgRows as $idx => $fRow)
                                            <tr class="hover:bg-gray-50 dark:hover:bg-white/5">
                                                <td class="px-3 py-2.5 text-gray-500 tabular-nums">{{ $idx + 1 }}</td>
                                                <td class="px-3 py-2.5 font-medium text-gray-900 dark:text-white">{{ $fRow['raw_name'] }}</td>
                                                <td class="px-3 py-2.5 text-gray-500 dark:text-gray-400">
                                                    @if ($fRow['user_id'])
                                                        <span class="text-emerald-700 dark:text-emerald-300">{{ $fRow['matched_label'] }}</span>
                                                    @else
                                                        <span class="text-amber-600 dark:text-amber-400">{{ $fRow['matched_label'] }}</span>
                                                    @endif
                                                </td>
                                                <td class="px-3 py-2.5 text-center tabular-nums">{{ $fRow['prelim'] !== null ? number_format((float) $fRow['prelim'], 2) : '—' }}</td>
                                                <td class="px-3 py-2.5 text-center tabular-nums">{{ $fRow['midterm'] !== null ? number_format((float) $fRow['midterm'], 2) : '—' }}</td>
                                                <td class="px-3 py-2.5 text-center tabular-nums">{{ $fRow['final'] !== null ? number_format((float) $fRow['final'], 2) : '—' }}</td>
                                                <td class="px-3 py-2.5 text-center font-bold tabular-nums text-gray-900 dark:text-white">
                                                    @if ($fRow['ffg'] !== null)
                                                        <span class="text-sm">{{ $fRow['ffg'] }}</span>
                                                        @if ($fRow['raw_ffg'] !== null)
                                                            <div class="text-[10px] font-normal text-gray-400">raw {{ number_format((float) $fRow['raw_ffg'], 2) }}</div>
                                                        @endif
                                                    @else
                                                        <span class="text-gray-400">—</span>
                                                    @endif
                                                </td>
                                                <td class="px-3 py-2.5 text-center">
                                                    <div class="inline-flex items-center gap-1.5">
                                                        @if ($fRow['remarks'] === 'OUTSTANDING')
                                                            <span class="inline-flex rounded-full bg-indigo-500/15 px-2.5 py-0.5 text-[11px] font-bold text-indigo-700 dark:text-indigo-300">OUTSTANDING</span>
                                                        @elseif ($fRow['remarks'] === 'PASSED')
                                                            <span class="inline-flex rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700 dark:text-emerald-300">PASSED</span>
                                                        @elseif ($fRow['remarks'] === 'FAILED')
                                                            <span class="inline-flex rounded-full bg-red-500/15 px-2.5 py-0.5 text-[11px] font-bold text-red-700 dark:text-red-300">FAILED</span>
                                                        @elseif (in_array($fRow['remarks'], ['DROPPED', 'INC', 'NFE'], true))
                                                            <span class="inline-flex rounded-full bg-amber-500/15 px-2.5 py-0.5 text-[11px] font-bold text-amber-700 dark:text-amber-300">{{ $fRow['remarks'] }}</span>
                                                        @else
                                                            <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-0.5 text-[11px] font-medium text-gray-500 dark:bg-white/10 dark:text-gray-400">Incomplete</span>
                                                        @endif
                                                        <select
                                                            aria-label="Override remark for {{ $fRow['raw_name'] }}"
                                                            wire:change="setFfgRemarkOverride('{{ $fRow['entry_key'] }}', $event.target.value)"
                                                            class="rounded-md border border-gray-200 bg-white px-1.5 py-0.5 text-[10px] text-gray-600 dark:border-white/15 dark:bg-gray-900 dark:text-gray-300"
                                                        >
                                                            <option value="" @selected(empty($fRow['remark_override']))>Auto</option>
                                                            <option value="DROPPED" @selected(($fRow['remark_override'] ?? '') === 'DROPPED')>DROPPED</option>
                                                            <option value="INC" @selected(($fRow['remark_override'] ?? '') === 'INC')>INC</option>
                                                            <option value="NFE" @selected(($fRow['remark_override'] ?? '') === 'NFE')>NFE</option>
                                                        </select>
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            {{-- Official FFG Summary, Certification & Signatories Footer --}}
                            <div class="rounded-xl border border-gray-200 bg-gray-50/70 p-4 text-xs dark:border-white/10 dark:bg-white/5">
                                <div class="space-y-1 font-semibold text-gray-800 dark:text-gray-200">
                                    <p class="italic underline">Total no. of Students enrolled: <span class="tabular-nums not-italic">{{ $ffgSummary['total'] }}</span></p>
                                    <p>Total no. of Students with Outstanding Remarks : <span class="tabular-nums">{{ $ffgSummary['outstanding'] }}</span></p>
                                    <p>Total no. of Students with Passed Remarks: <span class="tabular-nums">{{ $ffgSummary['passed'] }}</span></p>
                                    <p>Total No. of Students Failed : <span class="tabular-nums">{{ $ffgSummary['failed'] }}</span></p>
                                    <p>Total no. of Students DROPPED : <span class="tabular-nums">{{ $ffgSummary['dropped'] }}</span></p>
                                    <p>Total no. of Students INC : <span class="tabular-nums">{{ $ffgSummary['inc'] }}</span></p>
                                    <p>Total no. of Students NFE : <span class="tabular-nums">{{ $ffgSummary['nfe'] }}</span></p>
                                </div>

                                <p class="mx-auto mt-4 max-w-2xl border-t border-gray-200 pt-3 text-center italic text-gray-600 dark:border-white/10 dark:text-gray-300">
                                    {{ $ffgCertificationText }}
                                </p>

                                <div class="mt-6 grid grid-cols-1 gap-6 sm:grid-cols-3">
                                    <div>
                                        <p class="text-[11px] text-gray-500 dark:text-gray-400">Prepared by:</p>
                                        <p class="mt-4 font-bold text-gray-900 dark:text-white">{{ $ffgPreparedByName !== '' ? $ffgPreparedByName : '—' }}</p>
                                        <p class="text-[11px] text-gray-600 dark:text-gray-300">{{ $ffgPreparedByTitle }}</p>
                                    </div>
                                    <div>
                                        <p class="text-[11px] text-gray-500 dark:text-gray-400">Noted by:</p>
                                        <p class="mt-4 font-bold text-gray-900 dark:text-white">{{ $ffgNotedByName !== '' ? $ffgNotedByName : '—' }}</p>
                                        <p class="text-[11px] text-gray-600 dark:text-gray-300">{{ $ffgNotedByTitle }}</p>
                                    </div>
                                    <div>
                                        <p class="text-[11px] text-gray-500 dark:text-gray-400">Submitted to:</p>
                                        <p class="mt-4 font-bold text-gray-900 dark:text-white">{{ $ffgSubmittedToName !== '' ? $ffgSubmittedToName : '—' }}</p>
                                        <p class="text-[11px] text-gray-600 dark:text-gray-300">{{ $ffgSubmittedToTitle }}</p>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                @elseif ($viewingShsFinal)
                    @php
                        $shsFinalRows = $this->shsFinalRows;
                        $shsFinalSummary = $this->shsFinalSummary;
                    @endphp
                    <div class="space-y-4">
                        <div class="flex flex-col gap-3 border-b border-gray-200 pb-4 lg:flex-row lg:items-center lg:justify-between dark:border-white/10">
                            <div class="space-y-2">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-base font-bold text-gray-900 dark:text-white">Final Semestral Grade (SHS)</h3>
                                    <span class="rounded-full bg-indigo-500/15 px-2.5 py-0.5 text-[11px] font-semibold text-indigo-700 dark:text-indigo-300">
                                        ROUND(AVERAGE({{ $shsFinalSummary['q1_label'] }}, {{ $shsFinalSummary['q2_label'] }}), 0)
                                    </span>
                                    <span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-[11px] font-medium text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                        Passing ≥ 75
                                    </span>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2">
                                <x-filament::button
                                    size="sm"
                                    color="gray"
                                    icon="heroicon-m-arrow-down-tray"
                                    wire:click="exportShsFinalSheet"
                                    wire:loading.attr="disabled"
                                    wire:target="exportShsFinalSheet"
                                >
                                    Export Final Semestral (.xlsx)
                                </x-filament::button>
                                <x-filament::button
                                    size="sm"
                                    color="success"
                                    icon="heroicon-m-check-circle"
                                    wire:click="publishShsFinalGrades"
                                    wire:loading.attr="disabled"
                                    wire:target="publishShsFinalGrades"
                                >
                                    Publish &amp; Sync Semestral Grades
                                </x-filament::button>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center gap-2 text-xs">
                            <span class="rounded-lg border border-gray-200 bg-gray-50 px-3 py-1.5 font-medium text-gray-700 dark:border-white/10 dark:bg-white/5 dark:text-gray-200">
                                Total Students: <strong class="tabular-nums">{{ $shsFinalSummary['total'] }}</strong>
                            </span>
                            <span class="rounded-lg border border-emerald-500/30 bg-emerald-500/10 px-3 py-1.5 font-medium text-emerald-700 dark:text-emerald-300">
                                Passed: <strong class="tabular-nums">{{ $shsFinalSummary['passed'] }}</strong>
                            </span>
                            <span class="rounded-lg border border-red-500/30 bg-red-500/10 px-3 py-1.5 font-medium text-red-700 dark:text-red-300">
                                Failed: <strong class="tabular-nums">{{ $shsFinalSummary['failed'] }}</strong>
                            </span>
                            <span class="rounded-lg border border-amber-500/30 bg-amber-500/10 px-3 py-1.5 font-medium text-amber-700 dark:text-amber-300">
                                Incomplete: <strong class="tabular-nums">{{ $shsFinalSummary['incomplete'] }}</strong>
                            </span>
                        </div>

                        @if (empty($shsFinalRows))
                            <div class="rounded-xl border border-dashed border-gray-300 px-6 py-10 text-center text-xs text-gray-500 dark:border-white/15 dark:text-gray-400">
                                No quarter grading sheets or grades recorded yet for <strong>{{ $activeSectionName }}</strong> ({{ $shsFinalSummary['semester_label'] }}).
                            </div>
                        @else
                            <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-white/10">
                                <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-white/10">
                                    <thead class="bg-gray-100 dark:bg-white/5">
                                        <tr>
                                            <th class="px-3 py-2.5 text-left font-semibold text-gray-700 dark:text-gray-200">#</th>
                                            <th class="px-3 py-2.5 text-left font-semibold text-gray-700 dark:text-gray-200">Student</th>
                                            <th class="px-3 py-2.5 text-left font-semibold text-gray-700 dark:text-gray-200">Matched Account</th>
                                            <th class="px-3 py-2.5 text-center font-semibold text-gray-700 dark:text-gray-200">{{ $shsFinalSummary['q1_label'] }}</th>
                                            <th class="px-3 py-2.5 text-center font-semibold text-gray-700 dark:text-gray-200">{{ $shsFinalSummary['q2_label'] }}</th>
                                            <th class="px-3 py-2.5 text-center font-semibold text-indigo-700 dark:text-indigo-300">Final Semestral Grade</th>
                                            <th class="px-3 py-2.5 text-center font-semibold text-gray-700 dark:text-gray-200">Remarks</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                                        @foreach ($shsFinalRows as $idx => $sRow)
                                            <tr class="hover:bg-gray-50 dark:hover:bg-white/5">
                                                <td class="px-3 py-2.5 text-gray-500 tabular-nums">{{ $idx + 1 }}</td>
                                                <td class="px-3 py-2.5 font-medium text-gray-900 dark:text-white">{{ $sRow['raw_name'] }}</td>
                                                <td class="px-3 py-2.5 text-gray-500 dark:text-gray-400">
                                                    @if ($sRow['user_id'])
                                                        <span class="text-emerald-700 dark:text-emerald-300">{{ $sRow['matched_label'] }}</span>
                                                    @else
                                                        <span class="text-amber-600 dark:text-amber-400">{{ $sRow['matched_label'] }}</span>
                                                    @endif
                                                </td>
                                                <td class="px-3 py-2.5 text-center tabular-nums">{{ $sRow['q1'] !== null ? number_format((float) $sRow['q1'], 0) : '—' }}</td>
                                                <td class="px-3 py-2.5 text-center tabular-nums">{{ $sRow['q2'] !== null ? number_format((float) $sRow['q2'], 0) : '—' }}</td>
                                                <td class="px-3 py-2.5 text-center font-bold tabular-nums text-gray-900 dark:text-white">
                                                    @if ($sRow['final_grade'] !== null)
                                                        <span class="text-sm">{{ $sRow['final_grade'] }}</span>
                                                        @if ($sRow['raw_average'] !== null)
                                                            <div class="text-[10px] font-normal text-gray-400">avg {{ number_format((float) $sRow['raw_average'], 1) }}</div>
                                                        @endif
                                                    @else
                                                        <span class="text-gray-400">—</span>
                                                    @endif
                                                </td>
                                                <td class="px-3 py-2.5 text-center">
                                                    @if ($sRow['remarks'] === 'PASSED')
                                                        <span class="inline-flex rounded-full bg-emerald-500/15 px-2.5 py-0.5 text-[11px] font-bold text-emerald-700 dark:text-emerald-300">PASSED</span>
                                                    @elseif ($sRow['remarks'] === 'FAILED')
                                                        <span class="inline-flex rounded-full bg-red-500/15 px-2.5 py-0.5 text-[11px] font-bold text-red-700 dark:text-red-300">FAILED</span>
                                                    @else
                                                        <span class="inline-flex rounded-full bg-gray-100 px-2.5 py-0.5 text-[11px] font-medium text-gray-500 dark:bg-white/10 dark:text-gray-400">Incomplete</span>
                                                    @endif
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @endif
                    </div>
                @else

                {{-- Sheet Identity & Clean Action Toolbar --}}
                <div class="flex flex-col gap-3 border-b border-gray-200 pb-4 lg:flex-row lg:items-center lg:justify-between dark:border-white/10">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase {{ $activeStatus === 'published' ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-amber-500/15 text-amber-700 dark:text-amber-300' }}">
                            {{ $activeStatus === 'published' ? 'Published' : 'Draft' }}
                        </span>
                        <input
                            type="text"
                            wire:model="activeTitle"
                            class="w-full rounded-lg border border-gray-300 bg-transparent px-2.5 py-1 text-sm font-semibold focus:border-amber-500 focus:outline-none sm:w-56 dark:border-white/15 dark:text-white"
                        />
                        @if ($activeSourceFilename !== '')
                            <span
                                class="inline-flex items-center gap-1.5 rounded-lg border border-gray-200 bg-gray-100 px-2.5 py-1 text-xs font-medium text-gray-700 dark:border-white/10 dark:bg-white/5 dark:text-gray-300"
                                title="Uploaded Excel source file"
                            >
                                <x-filament::icon icon="heroicon-o-document-text" class="h-3.5 w-3.5 text-emerald-600 dark:text-emerald-400" />
                                <span class="max-w-[200px] truncate">{{ $activeSourceFilename }}</span>
                            </span>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2">
                        <x-filament::button
                            size="sm"
                            color="gray"
                            icon="heroicon-m-arrow-path"
                            wire:click="syncFromPlatform"
                            wire:loading.attr="disabled"
                            wire:target="syncFromPlatform"
                            title="Sync scores from Exams, Assignments & Performance Tasks"
                        >
                            Sync Scores
                        </x-filament::button>
                        <x-filament::button
                            size="sm"
                            color="gray"
                            icon="heroicon-m-arrow-down-tray"
                            wire:click="exportExcel"
                            wire:loading.attr="disabled"
                            wire:target="exportExcel"
                            title="Export this grading sheet as Excel (.xlsx)"
                        >
                            Export Excel
                        </x-filament::button>
                        <x-filament::button
                            size="sm"
                            color="gray"
                            icon="heroicon-m-bookmark"
                            wire:click="saveDraft"
                        >
                            Save Draft
                        </x-filament::button>
                        <x-filament::button
                            size="sm"
                            color="success"
                            icon="heroicon-m-check-circle"
                            wire:click="publishSheet"
                        >
                            {{ $activeStatus === 'published' ? 'Update Published' : 'Publish to Students' }}
                        </x-filament::button>

                        {{-- More Actions Overflow Menu --}}
                        <div x-data="{ open: false }" class="relative">
                            <x-filament::button
                                size="sm"
                                color="gray"
                                icon="heroicon-m-ellipsis-vertical"
                                x-on:click="open = ! open"
                                title="More sheet actions"
                            />
                            <div
                                x-show="open"
                                x-cloak
                                x-on:click.outside="open = false"
                                class="absolute right-0 z-30 mt-1.5 w-52 overflow-hidden rounded-xl border border-gray-200 bg-white py-1 shadow-lg dark:border-white/10 dark:bg-gray-900"
                            >
                                <button
                                    type="button"
                                    x-on:click="open = false"
                                    wire:click="openCreateForm({{ $activeSectionId }}, '{{ addslashes($activeTerm) }}')"
                                    class="flex w-full items-center gap-2 px-3.5 py-2 text-left text-xs font-medium text-gray-700 hover:bg-gray-100 dark:text-gray-200 dark:hover:bg-white/5"
                                >
                                    <x-filament::icon icon="heroicon-m-arrow-up-tray" class="h-4 w-4 text-gray-400" />
                                    <span>Upload Different Excel</span>
                                </button>
                                @if ($activeStatus === 'published')
                                    <button
                                        type="button"
                                        x-on:click="open = false"
                                        wire:click="unpublishSheet"
                                        class="flex w-full items-center gap-2 px-3.5 py-2 text-left text-xs font-medium text-amber-600 hover:bg-amber-500/10 dark:text-amber-400"
                                    >
                                        <x-filament::icon icon="heroicon-m-arrow-uturn-left" class="h-4 w-4" />
                                        <span>Revert to Draft</span>
                                    </button>
                                @endif
                                <div class="my-1 border-t border-gray-200 dark:border-white/10"></div>
                                <button
                                    type="button"
                                    x-on:click="open = false"
                                    wire:click="deleteSheet({{ $activeSheetId }})"
                                    wire:confirm="Delete this term's grading sheet?"
                                    class="flex w-full items-center gap-2 px-3.5 py-2 text-left text-xs font-medium text-red-600 hover:bg-red-500/10 dark:text-red-400"
                                >
                                    <x-filament::icon icon="heroicon-m-trash" class="h-4 w-4" />
                                    <span>Delete Term Sheet</span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>

                {{-- Publish Options + AI Formula Summary --}}
                <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    <div class="rounded-lg border border-gray-200 bg-gray-50 p-3.5 text-xs dark:border-white/10 dark:bg-white/5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <p class="font-semibold text-gray-900 dark:text-white">AI Formula Translation</p>
                            @if ($activeSchoolLevel === 'senior_high')
                                @php
                                    $editorShsTrackOptions = ['' => 'Custom Weights'] + $this->shsTrackOptions;
                                @endphp
                                <div class="flex w-full items-center gap-1.5 sm:w-auto">
                                    <span class="shrink-0 text-[11px] font-medium text-gray-500 dark:text-gray-400">SHS Track:</span>
                                    <x-grading-select
                                        wire:key="editor-shs-track-{{ $activeSheetId }}-{{ $activeShsTrack }}"
                                        class="min-w-0 flex-1 sm:w-72"
                                        :options="$editorShsTrackOptions"
                                        :selected="$activeShsTrack"
                                        button-class="!py-1"
                                        :min-width="280"
                                        on-select="if (value) { $wire.applyShsTrack(value); }"
                                    />
                                </div>
                            @endif
                        </div>
                        <p class="mt-1 text-gray-600 dark:text-gray-300">{{ $activeAiSummary }}</p>
                        @if (! empty($formulaSpec['components']))
                            <div class="mt-3 flex flex-wrap items-center gap-2">
                                @foreach ($formulaSpec['components'] as $cIdx => $comp)
                                    <label class="inline-flex items-center gap-1.5 rounded-md border border-gray-200 bg-white px-2 py-1 dark:border-white/10 dark:bg-gray-800">
                                        <span>{{ $comp['label'] }}</span>
                                        <input
                                            type="number"
                                            step="1"
                                            min="0"
                                            max="100"
                                            wire:model="formulaSpec.components.{{ $cIdx }}.weight_percent"
                                            wire:change="recalculate"
                                            class="w-14 rounded border border-gray-300 px-1.5 py-0.5 text-right text-xs dark:border-white/15 dark:bg-gray-900"
                                        />
                                        <span>%</span>
                                    </label>
                                @endforeach
                                <x-grading-select
                                    wire:key="editor-transmutation-{{ $activeSheetId }}-{{ $formulaSpec['transmutation'] ?? 'none' }}"
                                    class="w-full sm:w-56"
                                    :options="[
                                        'none' => 'Direct Weighted %',
                                        'deped_shs' => 'DepEd SHS Transmutation',
                                        'dccp_college' => 'DCCP College Equivalent (60/40)',
                                    ]"
                                    :selected="$formulaSpec['transmutation'] ?? 'none'"
                                    button-class="!py-1"
                                    :min-width="240"
                                    on-select="$wire.set('formulaSpec.transmutation', value).then(() => $wire.recalculate())"
                                />
                            </div>
                        @endif
                    </div>

                    <div class="rounded-lg border border-gray-200 bg-gray-50 p-3.5 text-xs dark:border-white/10 dark:bg-white/5 space-y-2">
                        <p class="font-semibold text-gray-900 dark:text-white">Publish Targets</p>
                        <label class="flex items-center gap-2">
                            <input type="checkbox" wire:model="publishSyncGrades" class="rounded" />
                            <span>Publish Final Grade to Student <strong>Grades</strong> (<code>/grades</code>)</span>
                        </label>
                        <label class="flex items-center gap-2">
                            <input type="checkbox" wire:model="publishSyncActivities" class="rounded" />
                            <span>Sync per-activity &amp; Performance Task scores to Student <strong>Activity Record</strong></span>
                        </label>
                        @if ($activeStatus === 'published')
                            <label class="flex items-center gap-2 text-amber-700 dark:text-amber-300">
                                <input type="checkbox" wire:model="unpublishRemoveSynced" class="rounded" />
                                <span>When reverting to Draft, also remove synced grades &amp; activity tasks</span>
                            </label>
                        @endif
                    </div>
                </div>

                @php
                    $weightGroupOptions = [];
                    if (! empty($formulaSpec['components'])) {
                        foreach ($formulaSpec['components'] as $comp) {
                            $weightGroupOptions[(string) $comp['key']] = "{$comp['label']} ({$comp['weight_percent']}%)";
                        }
                    } else {
                        $weightGroupOptions = [
                            'written_work' => 'Written Work / Activities',
                            'performance_task' => 'Performance Task',
                            'quarterly_assessment' => 'Exam / Quarterly Assessment',
                        ];
                    }
                @endphp

                {{-- Add Activity / Performance Task Column --}}
                <div class="flex flex-col gap-3 rounded-lg border border-dashed border-gray-300 p-3 sm:flex-row sm:flex-wrap lg:items-end dark:border-white/15">
                    <div class="w-full lg:min-w-[180px] lg:flex-1">
                        <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-400">New Activity / PT Title</label>
                        <input type="text" wire:model="newColTitle" placeholder="e.g. Performance Task 2" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-white/15 dark:bg-gray-800" />
                    </div>
                    <div class="w-full sm:w-44">
                        <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-400">Category</label>
                        <x-grading-select
                            wire:key="add-col-category-{{ $activeSheetId }}-{{ $newColTaskType }}"
                            class="w-full"
                            :options="[
                                'Written Work' => 'Written Work',
                                'Performance Task' => 'Performance Task',
                                'Quarterly Assessment' => 'Quarterly Assessment',
                                'Activity' => 'Activity',
                                'Laboratory' => 'Laboratory',
                                'Major Exam' => 'Major Exam',
                            ]"
                            :selected="$newColTaskType"
                            button-class="!py-1.5"
                            :min-width="200"
                            on-select="$wire.set('newColTaskType', value)"
                        />
                    </div>
                    <div class="w-full sm:w-56">
                        <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-400">Weight Group</label>
                        <x-grading-select
                            wire:key="add-col-weight-{{ $activeSheetId }}-{{ $newColWeightGroup }}"
                            class="w-full"
                            :options="$weightGroupOptions"
                            :selected="$newColWeightGroup"
                            button-class="!py-1.5"
                            :min-width="240"
                            on-select="$wire.set('newColWeightGroup', value)"
                        />
                    </div>
                    <div class="w-full sm:w-20">
                        <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-400">Max Points</label>
                        <input type="number" step="1" min="1" wire:model="newColMaxPoints" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-white/15 dark:bg-gray-800" />
                    </div>
                    <div class="flex w-full items-center gap-2 lg:w-auto">
                        <x-filament::button size="sm" color="gray" wire:click="addColumn" class="flex-1 justify-center whitespace-nowrap lg:flex-none">+ Add Column</x-filament::button>
                        <x-filament::button size="sm" color="gray" wire:click="addRow" class="flex-1 justify-center whitespace-nowrap lg:flex-none">+ Add Student Row</x-filament::button>
                    </div>
                </div>

                <p class="text-[11px] text-gray-500 sm:hidden dark:text-gray-400">
                    Swipe left/right on the table below to view and edit all activity &amp; exam scores →
                </p>

                {{-- Editable Spreadsheet Table --}}
                <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-white/10">
                    <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-white/10">
                        <thead class="bg-gray-50 dark:bg-white/5">
                            <tr>
                                <th class="px-3 py-2 text-left font-semibold">Student (Excel)</th>
                                <th class="px-3 py-2 text-left font-semibold">Matched Roster Student</th>
                                @foreach ($columns as $cIdx => $col)
                                    <th wire:key="sheet-col-{{ $activeSheetId }}-{{ $col['key'] }}-{{ $cIdx }}" class="px-2 py-2 text-center font-semibold">
                                        <div class="flex flex-col items-center gap-1">
                                            <div class="flex items-center gap-1">
                                                <input
                                                    wire:key="sheet-col-title-{{ $activeSheetId }}-{{ $col['key'] }}-{{ $cIdx }}"
                                                    type="text"
                                                    wire:model="columns.{{ $cIdx }}.title"
                                                    class="w-24 rounded border border-transparent bg-transparent px-1 py-0.5 text-center text-xs font-semibold hover:border-gray-300 focus:border-amber-500 focus:bg-white focus:outline-none dark:hover:border-white/20 dark:focus:bg-gray-800"
                                                    title="Edit activity title"
                                                />
                                                <button type="button" wire:click="deleteColumn({{ $cIdx }})" class="text-red-500 hover:text-red-700" title="Delete column">×</button>
                                            </div>
                                            <div class="inline-flex items-center gap-1 rounded bg-amber-500/10 px-1.5 py-0.5 text-[10px] font-normal text-amber-700 dark:text-amber-300">
                                                <span>{{ $col['task_type'] }} /</span>
                                                <input
                                                    wire:key="sheet-col-max-{{ $activeSheetId }}-{{ $col['key'] }}-{{ $cIdx }}"
                                                    type="number"
                                                    step="1"
                                                    min="1"
                                                    wire:model="columns.{{ $cIdx }}.max_points"
                                                    wire:change="recalculate"
                                                    class="w-12 rounded border border-amber-500/30 bg-white/80 px-1 py-0 text-center text-[10px] font-semibold text-amber-800 dark:bg-gray-900 dark:text-amber-200"
                                                    title="Edit max points (HPS)"
                                                />
                                            </div>
                                        </div>
                                    </th>
                                @endforeach
                                <th class="px-3 py-2 text-center font-semibold">Final Grade</th>
                                <th class="px-2 py-2 text-center font-semibold"></th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-gray-100 dark:divide-white/5">
                            @php
                                $rosterOptions = $this->activeRosterOptions;
                            @endphp
                            @foreach ($rows as $rIdx => $row)
                                @php
                                    $selectedUserId = ! empty($row['user_id']) ? (int) $row['user_id'] : null;
                                    $selectedUserLabel = ($selectedUserId && isset($rosterOptions[$selectedUserId]))
                                        ? $rosterOptions[$selectedUserId]
                                        : ($selectedUserId ? ($row['matched_name'] ?? "Student #{$selectedUserId}") : '-- Unmatched ('.($activeSectionName ?: 'section').') --');
                                @endphp
                                <tr wire:key="sheet-row-{{ $activeSheetId }}-{{ $row['row_id'] ?? 'row' }}-{{ $rIdx }}">
                                    <td class="px-3 py-2">
                                        <input wire:key="sheet-row-name-{{ $activeSheetId }}-{{ $row['row_id'] ?? 'row' }}-{{ $rIdx }}" type="text" wire:model="rows.{{ $rIdx }}.raw_name" class="w-32 rounded border border-gray-200 bg-transparent px-2 py-1 text-xs sm:w-40 dark:border-white/10" />
                                    </td>
                                    <td class="px-3 py-2">
                                        <div
                                            wire:key="sheet-row-roster-{{ $activeSheetId }}-{{ $row['row_id'] ?? 'row' }}-{{ $rIdx }}"
                                            x-data="{
                                                open: false,
                                                q: '',
                                                top: 0,
                                                left: 0,
                                                menuWidth: 288,
                                                toggle() {
                                                    if (this.open) {
                                                        this.open = false;
                                                        return;
                                                    }
                                                    const rect = this.$refs.trigger.getBoundingClientRect();
                                                    const width = Math.min(288, window.innerWidth - 16);
                                                    const spaceBelow = window.innerHeight - rect.bottom;
                                                    this.menuWidth = width;
                                                    this.left = Math.max(8, Math.min(rect.left, window.innerWidth - width - 8));
                                                    this.top = spaceBelow < 260 ? Math.max(8, rect.top - 252) : rect.bottom + 6;
                                                    this.q = '';
                                                    this.open = true;
                                                    this.$nextTick(() => this.$refs.studentSearch?.focus());
                                                },
                                            }"
                                            x-on:keydown.escape.window="open = false"
                                            x-on:scroll.window="open = false"
                                        >
                                            <button
                                                x-ref="trigger"
                                                type="button"
                                                x-on:click="toggle()"
                                                class="flex w-44 items-center justify-between gap-2 rounded-lg border px-2.5 py-1.5 text-left text-xs transition sm:w-56 {{ $selectedUserId ? 'border-emerald-500/40 bg-emerald-500/10 text-emerald-800 hover:border-emerald-500/70 dark:text-emerald-200' : 'border-amber-500/40 bg-amber-500/10 text-amber-800 hover:border-amber-500/70 dark:text-amber-200' }}"
                                                aria-haspopup="listbox"
                                                :aria-expanded="open"
                                            >
                                                <span class="truncate font-medium">
                                                    {{ empty($rosterOptions) && ! $selectedUserId ? '-- No students in '.($activeSectionName ?: 'section').' --' : $selectedUserLabel }}
                                                </span>
                                                <x-filament::icon icon="heroicon-m-chevron-down" class="h-3.5 w-3.5 shrink-0 opacity-70" />
                                            </button>

                                            <template x-teleport="body">
                                                <div
                                                    x-show="open"
                                                    x-cloak
                                                    x-on:click.outside="if (! $refs.trigger?.contains($event.target)) open = false"
                                                    :style="`position: fixed; top: ${top}px; left: ${left}px; width: ${menuWidth}px;`"
                                                    class="z-50 overflow-hidden rounded-xl border border-gray-200 bg-white shadow-2xl dark:border-white/10 dark:bg-gray-900"
                                                >
                                                    <div class="border-b border-gray-200 p-2 dark:border-white/10">
                                                        <div class="flex items-center gap-2 rounded-lg border border-gray-200 bg-gray-50 px-2.5 py-1.5 dark:border-white/10 dark:bg-white/5">
                                                            <x-filament::icon icon="heroicon-m-magnifying-glass" class="h-3.5 w-3.5 shrink-0 text-gray-400" />
                                                            <input
                                                                x-ref="studentSearch"
                                                                type="search"
                                                                x-model="q"
                                                                placeholder="Search student in {{ $activeSectionName }}..."
                                                                style="background-color: transparent;"
                                                                class="w-full border-0 !bg-transparent p-0 text-xs text-gray-900 placeholder:text-gray-400 focus:outline-none focus:ring-0 dark:text-white dark:placeholder:text-gray-500"
                                                            />
                                                        </div>
                                                    </div>

                                                    <div class="max-h-56 overflow-y-auto py-1">
                                                        <button
                                                            type="button"
                                                            x-on:click="open = false; $wire.set('rows.{{ $rIdx }}.user_id', null)"
                                                            class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-xs transition hover:bg-gray-100 dark:hover:bg-white/5 {{ ! $selectedUserId ? 'bg-amber-500/10 font-semibold text-amber-700 dark:text-amber-300' : 'text-gray-500 dark:text-gray-400' }}"
                                                        >
                                                            <span class="truncate">-- Unmatched ({{ $activeSectionName ?: 'section' }}) --</span>
                                                            @if (! $selectedUserId)
                                                                <x-filament::icon icon="heroicon-m-check" class="h-3.5 w-3.5 shrink-0 text-amber-500" />
                                                            @endif
                                                        </button>

                                                        @forelse ($rosterOptions as $uId => $uLabel)
                                                            @php
                                                                $parts = preg_match('/^(.*?)\s*\(([^)]+)\)$/', $uLabel, $m) ? [$m[1], $m[2]] : [$uLabel, null];
                                                            @endphp
                                                            <button
                                                                type="button"
                                                                x-show="! q.trim() || {{ Illuminate\Support\Js::from(mb_strtolower($uLabel)) }}.includes(q.trim().toLowerCase())"
                                                                x-on:click="open = false; $wire.set('rows.{{ $rIdx }}.user_id', {{ (int) $uId }})"
                                                                class="flex w-full items-center justify-between gap-2 px-3 py-2 text-left text-xs transition hover:bg-gray-100 dark:hover:bg-white/5 {{ $selectedUserId === (int) $uId ? 'bg-emerald-500/10 text-emerald-700 dark:text-emerald-300' : 'text-gray-800 dark:text-gray-200' }}"
                                                            >
                                                                <div class="min-w-0">
                                                                    <p class="truncate font-medium">{{ $parts[0] }}</p>
                                                                    @if ($parts[1])
                                                                        <p class="truncate text-[11px] text-gray-500 dark:text-gray-400">{{ $parts[1] }}</p>
                                                                    @endif
                                                                </div>
                                                                @if ($selectedUserId === (int) $uId)
                                                                    <x-filament::icon icon="heroicon-m-check" class="h-4 w-4 shrink-0 text-emerald-500" />
                                                                @endif
                                                            </button>
                                                        @empty
                                                            <p class="px-3 py-3 text-center text-xs text-gray-500 dark:text-gray-400">
                                                                No students enrolled in {{ $activeSectionName ?: 'this section' }} yet.
                                                            </p>
                                                        @endforelse
                                                    </div>
                                                </div>
                                            </template>
                                        </div>
                                    </td>
                                    @foreach ($columns as $col)
                                        <td wire:key="sheet-cell-{{ $activeSheetId }}-{{ $row['row_id'] ?? 'row' }}-{{ $rIdx }}-{{ $col['key'] }}" class="px-2 py-2 text-center">
                                            <input
                                                wire:key="sheet-score-{{ $activeSheetId }}-{{ $row['row_id'] ?? 'row' }}-{{ $rIdx }}-{{ $col['key'] }}"
                                                type="number"
                                                step="0.01"
                                                wire:model="rows.{{ $rIdx }}.scores.{{ $col['key'] }}"
                                                wire:change="recalculate"
                                                class="w-16 rounded border border-gray-200 bg-white px-1.5 py-1 text-center text-xs dark:border-white/10 dark:bg-gray-800"
                                            />
                                        </td>
                                    @endforeach
                                    <td class="px-3 py-2 text-center font-bold tabular-nums">
                                        <span>{{ $row['computed_grade'] ?? '—' }}</span>
                                        @if (! empty($row['delta_warning']))
                                            <div class="text-[10px] font-normal text-amber-600" title="Differs from Excel cached value">
                                                Excel: {{ $row['excel_cached_grade'] }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="px-2 py-2 text-center">
                                        <button type="button" wire:click="deleteRow({{ $rIdx }})" class="text-red-500 hover:underline">Del</button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
        @endif
    </div>
</x-filament-panels::page>
