<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Collapsible Create / Upload Grading Sheet Drawer --}}
        @if ($showCreateForm)
            <div class="rounded-xl border border-amber-500/40 bg-white p-5 shadow-sm dark:border-amber-500/30 dark:bg-gray-900">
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

                <form wire:submit="analyzeUpload" class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-6">
                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">School Level</label>
                        <select wire:model.live="uploadSchoolLevel" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-white/15 dark:bg-gray-800 dark:text-white">
                            <option value="college">College</option>
                            <option value="senior_high">Senior High School</option>
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Section</label>
                        <select wire:model.live="uploadSectionId" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-white/15 dark:bg-gray-800 dark:text-white">
                            <option value="">Select section...</option>
                            @foreach ($this->uploadSections as $section)
                                <option value="{{ $section->id }}">{{ $section->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">Term / Period</label>
                        <select wire:model="uploadTerm" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm dark:border-white/15 dark:bg-gray-800 dark:text-white">
                            @foreach ($this->uploadTermOptions as $key => $label)
                                <option value="{{ $key }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>

                    @if ($uploadSchoolLevel === 'senior_high')
                        <div>
                            <label class="mb-1 block text-xs font-medium text-gray-700 dark:text-gray-300">SHS Track / Formula</label>
                            <select wire:model="uploadShsTrack" class="w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-xs dark:border-white/15 dark:bg-gray-800 dark:text-white">
                                <option value="auto">Auto-detect from Excel</option>
                                @foreach ($this->shsTrackOptions as $trackKey => $trackLabel)
                                    <option value="{{ $trackKey }}">{{ $trackLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                    @endif

                    <div class="{{ $uploadSchoolLevel === 'senior_high' ? '' : 'md:col-span-2' }}">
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

        {{-- VIEW 1: Grading Sheets Hub (Filament-style Section Table) --}}
        @if (! $activeSheetId)
            <div class="overflow-hidden rounded-xl border border-gray-200 bg-white shadow-sm dark:border-white/10 dark:bg-gray-900">
                {{-- Table Header Toolbar --}}
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-5 py-4 dark:border-white/10">
                    <div class="flex flex-wrap items-center gap-2">
                        <x-filament::button icon="heroicon-o-plus" wire:click="openCreateForm">
                            Create Grading Sheet
                        </x-filament::button>
                        <select wire:model.live="filterSchoolLevel" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs dark:border-white/15 dark:bg-gray-800 dark:text-white">
                            <option value="all">All Levels</option>
                            <option value="college">College</option>
                            <option value="senior_high">Senior High</option>
                        </select>
                        <select wire:model.live="filterSectionId" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-xs dark:border-white/15 dark:bg-gray-800 dark:text-white">
                            <option value="">All Sections</option>
                            @foreach ($this->filterSections as $sec)
                                <option value="{{ $sec->id }}">{{ $sec->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="flex w-full items-center gap-2 rounded-lg border border-gray-300 bg-white px-3 py-1.5 sm:w-64 dark:border-white/15 dark:bg-gray-800">
                        <x-filament::icon icon="heroicon-m-magnifying-glass" class="h-4 w-4 shrink-0 text-gray-400" />
                        <input
                            type="search"
                            wire:model.live.debounce.300ms="search"
                            placeholder="Search section or file..."
                            class="w-full border-0 bg-transparent p-0 text-xs text-gray-900 placeholder:text-gray-400 focus:outline-none focus:ring-0 dark:text-white dark:placeholder:text-gray-500"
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
                    <div class="overflow-x-auto">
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

        {{-- VIEW 2: Inside a Section (Term Tabs + Interactive Editor) --}}
        @if ($activeSheetId)
            <div class="rounded-xl border border-gray-200 bg-white p-5 shadow-sm dark:border-white/10 dark:bg-gray-900 space-y-5">
                {{-- Section Breadcrumb & Term Tabs --}}
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 pb-4 dark:border-white/10">
                    <div class="flex flex-wrap items-center gap-3">
                        <x-filament::button size="sm" color="gray" icon="heroicon-o-arrow-left" wire:click="closeSection">
                            All Grading Sheets
                        </x-filament::button>
                        <div class="flex items-center gap-2">
                            <h2 class="text-base font-bold text-gray-950 dark:text-white">{{ $activeSectionName ?: $activeTitle }}</h2>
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
                        </div>
                    @endif
                </div>

                {{-- Sheet Identity & Clean Action Toolbar --}}
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 pb-4 dark:border-white/10">
                    <div class="flex flex-wrap items-center gap-2.5">
                        <span class="rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase {{ $activeStatus === 'published' ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-amber-500/15 text-amber-700 dark:text-amber-300' }}">
                            {{ $activeStatus === 'published' ? 'Published' : 'Draft' }}
                        </span>
                        <input
                            type="text"
                            wire:model="activeTitle"
                            class="rounded-lg border border-gray-300 bg-transparent px-2.5 py-1 text-sm font-semibold focus:border-amber-500 focus:outline-none dark:border-white/15 dark:text-white"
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
                                <div class="flex items-center gap-1.5">
                                    <span class="text-[11px] font-medium text-gray-500 dark:text-gray-400">SHS Track:</span>
                                    <select
                                        wire:change="applyShsTrack($event.target.value)"
                                        class="rounded-md border border-gray-300 bg-white px-2 py-1 text-xs font-medium dark:border-white/15 dark:bg-gray-800 dark:text-white"
                                        title="Switch official DepEd SHS Track formula"
                                    >
                                        <option value="" @selected($activeShsTrack === '')>Custom Weights</option>
                                        @foreach ($this->shsTrackOptions as $trackKey => $trackLabel)
                                            <option value="{{ $trackKey }}" @selected($activeShsTrack === $trackKey)>{{ $trackLabel }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                        </div>
                        <p class="mt-1 text-gray-600 dark:text-gray-300">{{ $activeAiSummary }}</p>
                        @if (! empty($formulaSpec['components']))
                            <div class="mt-3 flex flex-wrap gap-2">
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
                                <select wire:model="formulaSpec.transmutation" wire:change="recalculate" class="rounded-md border border-gray-300 bg-white px-2 py-1 text-xs dark:border-white/15 dark:bg-gray-800">
                                    <option value="none">Direct Weighted %</option>
                                    <option value="deped_shs">DepEd SHS Transmutation</option>
                                    <option value="dccp_college">DCCP College Equivalent (60/40)</option>
                                </select>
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

                {{-- Add Activity / Performance Task Column --}}
                <div class="flex flex-wrap items-end gap-2 rounded-lg border border-dashed border-gray-300 p-3 dark:border-white/15">
                    <div class="min-w-[160px] flex-1">
                        <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-400">New Activity / PT Title</label>
                        <input type="text" wire:model="newColTitle" placeholder="e.g. Performance Task 2" class="w-full rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-white/15 dark:bg-gray-800" />
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-400">Category</label>
                        <select wire:model="newColTaskType" class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-white/15 dark:bg-gray-800">
                            <option value="Written Work">Written Work</option>
                            <option value="Performance Task">Performance Task</option>
                            <option value="Quarterly Assessment">Quarterly Assessment</option>
                            <option value="Activity">Activity</option>
                            <option value="Laboratory">Laboratory</option>
                            <option value="Major Exam">Major Exam</option>
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-400">Weight Group</label>
                        <select wire:model="newColWeightGroup" class="rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-white/15 dark:bg-gray-800">
                            @forelse ($formulaSpec['components'] ?? [] as $comp)
                                <option value="{{ $comp['key'] }}">{{ $comp['label'] }} ({{ $comp['weight_percent'] }}%)</option>
                            @empty
                                <option value="written_work">Written Work / Activities</option>
                                <option value="performance_task">Performance Task</option>
                                <option value="quarterly_assessment">Exam / Quarterly Assessment</option>
                            @endforelse
                        </select>
                    </div>
                    <div>
                        <label class="mb-1 block text-[11px] font-medium text-gray-600 dark:text-gray-400">Max Points</label>
                        <input type="number" step="1" min="1" wire:model="newColMaxPoints" class="w-20 rounded-lg border border-gray-300 bg-white px-2.5 py-1.5 text-xs dark:border-white/15 dark:bg-gray-800" />
                    </div>
                    <x-filament::button size="sm" color="gray" wire:click="addColumn">+ Add Column</x-filament::button>
                    <x-filament::button size="sm" color="gray" wire:click="addRow">+ Add Student Row</x-filament::button>
                </div>

                {{-- Editable Spreadsheet Table --}}
                <div class="overflow-x-auto rounded-lg border border-gray-200 dark:border-white/10">
                    <table class="min-w-full divide-y divide-gray-200 text-xs dark:divide-white/10">
                        <thead class="bg-gray-50 dark:bg-white/5">
                            <tr>
                                <th class="px-3 py-2 text-left font-semibold">Student (Excel)</th>
                                <th class="px-3 py-2 text-left font-semibold">Matched Roster Student</th>
                                @foreach ($columns as $cIdx => $col)
                                    <th class="px-2 py-2 text-center font-semibold">
                                        <div class="flex flex-col items-center gap-1">
                                            <div class="flex items-center gap-1">
                                                <input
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
                            @foreach ($rows as $rIdx => $row)
                                <tr>
                                    <td class="px-3 py-2">
                                        <input type="text" wire:model="rows.{{ $rIdx }}.raw_name" class="w-40 rounded border border-gray-200 bg-transparent px-2 py-1 text-xs dark:border-white/10" />
                                    </td>
                                    <td class="px-3 py-2">
                                        <select wire:model="rows.{{ $rIdx }}.user_id" class="w-56 rounded border px-2 py-1 text-xs {{ ! empty($row['user_id']) ? 'border-emerald-500/40 bg-emerald-500/5' : 'border-amber-500/50 bg-amber-500/10' }} dark:bg-gray-800">
                                            <option value="">-- Unmatched (link student account) --</option>
                                            @if (! empty($this->activeRosterOptions['section']))
                                                <optgroup label="Enrolled in this Section">
                                                    @foreach ($this->activeRosterOptions['section'] as $uId => $uLabel)
                                                        <option value="{{ $uId }}">{{ $uLabel }}</option>
                                                    @endforeach
                                                </optgroup>
                                            @endif
                                            @if (! empty($this->activeRosterOptions['other']))
                                                <optgroup label="Other Student Accounts">
                                                    @foreach ($this->activeRosterOptions['other'] as $uId => $uLabel)
                                                        <option value="{{ $uId }}">{{ $uLabel }}</option>
                                                    @endforeach
                                                </optgroup>
                                            @endif
                                        </select>
                                    </td>
                                    @foreach ($columns as $col)
                                        <td class="px-2 py-2 text-center">
                                            <input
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
            </div>
        @endif
    </div>
</x-filament-panels::page>
