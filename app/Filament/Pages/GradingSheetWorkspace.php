<?php

namespace App\Filament\Pages;

use App\Models\Grade;
use App\Models\GradingSheet;
use App\Models\Section;
use App\Models\User;
use App\Services\GradingSheets\AiGradingSheetAnalyzer;
use App\Services\GradingSheets\CollegeFfgSyncService;
use App\Services\GradingSheets\FfgReportConfigService;
use App\Services\GradingSheets\GradingFormulaEngine;
use App\Services\GradingSheets\GradingSheetExporter;
use App\Services\GradingSheets\GradingSheetPublisher;
use App\Services\GradingSheets\PlatformScoreSyncService;
use App\Services\GradingSheets\ShsSemestralSyncService;
use App\Services\GradingSheets\StudentRosterMatcher;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GradingSheetWorkspace extends Page
{
    use WithFileUploads;

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-table-cells';

    protected static string|\UnitEnum|null $navigationGroup = 'Assessments & Grading';

    protected static ?int $navigationSort = 5;

    protected static ?string $title = 'AI Grading Sheets';

    protected static ?string $navigationLabel = 'Grading Sheets';

    protected string $view = 'filament.pages.grading-sheet-workspace';

    protected function getHeaderActions(): array
    {
        return [
            Action::make('createGradingSheet')
                ->label('Create Grading Sheet')
                ->icon('heroicon-o-plus')
                ->color('primary')
                ->visible(fn (): bool => $this->activeSheetId === null && ! $this->viewingFfg && ! $this->viewingShsFinal)
                ->action(fn () => $this->openCreateForm()),
        ];
    }

    // Organizer filters & UI toggles
    public string $search = '';

    public string $filterSchoolLevel = 'all';

    public ?int $filterSectionId = null;

    public bool $showCreateForm = false;

    // Upload form state
    public string $uploadSchoolLevel = Section::SCHOOL_LEVEL_COLLEGE;

    public ?int $uploadSectionId = null;

    public string $uploadTerm = '';

    public string $uploadShsTrack = 'auto';

    public string $uploadTitle = '';

    public mixed $uploadFile = null;

    // Active sheet editor state
    public ?int $activeSheetId = null;

    public bool $viewingFfg = false;

    public bool $showFfgSignatoriesForm = false;

    public string $ffgPreparedByName = '';

    public string $ffgPreparedByTitle = 'Instructor';

    public string $ffgNotedByName = '';

    public string $ffgNotedByTitle = 'VP for Academic Affairs';

    public string $ffgSubmittedToName = '';

    public string $ffgSubmittedToTitle = 'School Registrar';

    public string $ffgCertificationText = Section::DEFAULT_FFG_CERTIFICATION;

    public bool $ffgHasSectionSignatoryOverride = false;

    public bool $viewingShsFinal = false;

    public string $shsFinalSemester = 'first_semester';

    public ?int $activeSectionId = null;

    public string $activeSectionName = '';

    public string $activeSchoolLevel = '';

    public string $activeShsTrack = '';

    public string $activeStatus = GradingSheet::STATUS_DRAFT;

    public string $activeTitle = '';

    public string $activeTerm = '';

    public string $activeSourceFilename = '';

    public string $activeAiSummary = '';

    /** @var array<string, mixed> */
    public array $formulaSpec = [];

    /** @var list<array<string, mixed>> */
    public array $columns = [];

    /** @var list<array<string, mixed>> */
    public array $rows = [];

    // Add-column inline form
    public string $newColTitle = '';

    public string $newColTaskType = 'Performance Task';

    public string $newColWeightGroup = 'performance_task';

    public float $newColMaxPoints = 50;

    // Publish options
    public bool $publishSyncGrades = true;

    public bool $publishSyncActivities = true;

    public bool $unpublishRemoveSynced = false;

    public function mount(): void
    {
        $firstSection = Section::query()
            ->where('school_level', $this->uploadSchoolLevel)
            ->orderBy('name')
            ->first();

        if ($firstSection) {
            $this->uploadSectionId = (int) $firstSection->id;
            $periods = array_keys($firstSection->gradePeriods());
            $this->uploadTerm = $periods[0] ?? 'Prelim';
        }
    }

    public function openCreateForm(?int $sectionId = null, ?string $term = null): void
    {
        if ($sectionId !== null) {
            $section = Section::query()->find($sectionId);
            if ($section) {
                $this->uploadSchoolLevel = (string) $section->school_level;
                $this->uploadSectionId = (int) $section->id;
                $periods = array_keys($section->gradePeriods());
                $this->uploadTerm = ($term && in_array($term, $periods, true))
                    ? $term
                    : ($periods[0] ?? 'Prelim');
            }
        }

        $this->viewingFfg = false;
        $this->viewingShsFinal = false;
        $this->showCreateForm = true;
    }

    public function closeCreateForm(): void
    {
        $this->showCreateForm = false;
    }

    public function closeSection(): void
    {
        $this->activeSheetId = null;
        $this->viewingFfg = false;
        $this->viewingShsFinal = false;
        $this->activeSectionId = null;
        $this->activeSectionName = '';
        $this->activeSchoolLevel = '';
        $this->activeShsTrack = '';
        $this->activeSourceFilename = '';
        $this->activeTitle = '';
        $this->activeTerm = '';
        $this->activeAiSummary = '';
        $this->formulaSpec = [];
        $this->columns = [];
        $this->rows = [];
    }

    public function openSectionTerm(int $sectionId, string $term, AiGradingSheetAnalyzer $analyzer): void
    {
        $existing = GradingSheet::query()
            ->where('section_id', $sectionId)
            ->where('term', $term)
            ->latest('updated_at')
            ->first();

        if ($existing) {
            $this->openSheet((int) $existing->id);

            return;
        }

        $seed = GradingSheet::query()
            ->where('section_id', $sectionId)
            ->latest('updated_at')
            ->first();

        if (! $seed) {
            $this->openCreateForm($sectionId, $term);

            return;
        }

        $this->activeSheetId = (int) $seed->id;
        $this->switchOrCreateTerm($term, $analyzer);
    }

    public function updatedUploadSchoolLevel(): void
    {
        $section = Section::query()
            ->where('school_level', $this->uploadSchoolLevel)
            ->orderBy('name')
            ->first();

        $this->uploadSectionId = $section ? (int) $section->id : null;
        $periods = $section ? array_keys($section->gradePeriods()) : [];
        $this->uploadTerm = $periods[0] ?? '';
    }

    public function updatedUploadSectionId(): void
    {
        $section = $this->uploadSectionId ? Section::query()->find($this->uploadSectionId) : null;
        $periods = $section ? array_keys($section->gradePeriods()) : [];
        $this->uploadTerm = $periods[0] ?? '';
    }

    /** @return Collection<int, Section> */
    public function getUploadSectionsProperty(): Collection
    {
        return Section::query()
            ->where('school_level', $this->uploadSchoolLevel)
            ->orderBy('name')
            ->get(['id', 'name', 'school_level']);
    }

    /** @return array<string, string> */
    public function getShsTrackOptionsProperty(): array
    {
        return GradingFormulaEngine::shsTrackOptions();
    }

    /** @return array<string, string> */
    public function getUploadTermOptionsProperty(): array
    {
        $section = $this->uploadSectionId ? Section::query()->find($this->uploadSectionId) : null;

        return $section ? $section->gradePeriods() : [];
    }

    /** @return Collection<int, Section> */
    public function getFilterSectionsProperty(): Collection
    {
        return Section::query()
            ->when(
                $this->filterSchoolLevel !== 'all',
                fn ($query) => $query->where('school_level', $this->filterSchoolLevel),
            )
            ->orderBy('name')
            ->get(['id', 'name', 'school_level']);
    }

    /**
     * Group saved grading sheets by Section so each section displays its Prelim/Midterm/Final
     * (or 1st–4th Quarter) terms neatly inside one section card.
     *
     * @return list<array<string, mixed>>
     */
    public function getSectionGroupsProperty(): array
    {
        $sheets = GradingSheet::query()
            ->with('section:id,name,school_level')
            ->when(
                $this->filterSchoolLevel !== 'all',
                fn ($query) => $query->where('school_level', $this->filterSchoolLevel),
            )
            ->when(
                $this->filterSectionId,
                fn ($query) => $query->where('section_id', $this->filterSectionId),
            )
            ->latest('updated_at')
            ->get();

        $search = mb_strtolower(trim($this->search));

        $groups = [];
        foreach ($sheets->groupBy('section_id') as $sectionId => $sectionSheets) {
            /** @var GradingSheet $latest */
            $latest = $sectionSheets->first();
            $section = $latest->section;
            if (! $section) {
                continue;
            }

            if ($search !== '') {
                $haystack = mb_strtolower(
                    $section->name.' '.($latest->source_filename ?? '').' '.($latest->title ?? '')
                );
                if (! str_contains($haystack, $search)) {
                    continue;
                }
            }

            $byTerm = [];
            foreach ($sectionSheets as $sheet) {
                if (! isset($byTerm[$sheet->term])) {
                    $byTerm[$sheet->term] = $sheet;
                }
            }

            $terms = [];
            foreach ($section->gradePeriods() as $termKey => $termLabel) {
                /** @var GradingSheet|null $termSheet */
                $termSheet = $byTerm[$termKey] ?? null;
                $terms[] = [
                    'key' => $termKey,
                    'label' => $termLabel,
                    'short_label' => preg_replace('/^(First|Second) Semester - /', '', $termLabel) ?: $termLabel,
                    'sheet_id' => $termSheet ? (int) $termSheet->id : null,
                    'status' => $termSheet?->status,
                    'matched_count' => $termSheet ? $termSheet->matchedRowCount() : 0,
                    'column_count' => $termSheet ? count($termSheet->columns ?? []) : 0,
                    'source_filename' => $termSheet?->source_filename,
                ];
            }

            $groups[] = [
                'section_id' => (int) $sectionId,
                'section_name' => $section->name,
                'school_level' => (string) $section->school_level,
                'latest_sheet_id' => (int) $latest->id,
                'latest_source_filename' => (string) ($latest->source_filename ?? ''),
                'matched_rows' => $latest->matchedRowCount(),
                'total_rows' => count($latest->rows ?? []),
                'updated_at' => $latest->updated_at,
                'terms' => $terms,
            ];
        }

        return $groups;
    }

    /**
     * Ordered term tabs for the currently open section.
     *
     * @return list<array<string, mixed>>
     */
    public function getActiveSectionTermsProperty(): array
    {
        if (! $this->activeSectionId) {
            return [];
        }

        $section = Section::query()->find($this->activeSectionId);
        if (! $section) {
            return [];
        }

        $existingByTerm = GradingSheet::query()
            ->where('section_id', $section->id)
            ->latest('updated_at')
            ->get(['id', 'term', 'status', 'source_filename'])
            ->unique('term')
            ->keyBy('term');

        $tabs = [];
        foreach ($section->gradePeriods() as $termKey => $termLabel) {
            /** @var GradingSheet|null $termSheet */
            $termSheet = $existingByTerm->get($termKey);
            $tabs[] = [
                'key' => $termKey,
                'label' => $termLabel,
                'short_label' => preg_replace('/^(First|Second) Semester - /', '', $termLabel) ?: $termLabel,
                'sheet_id' => $termSheet ? (int) $termSheet->id : null,
                'status' => $termSheet?->status,
                'is_active' => strcasecmp(trim($this->activeTerm), trim((string) $termKey)) === 0,
                'source_filename' => $termSheet?->source_filename,
            ];
        }

        return $tabs;
    }

    /** @return Collection<int, GradingSheet> */
    public function getSheetsProperty(): Collection
    {
        return GradingSheet::query()
            ->with('section:id,name,school_level')
            ->when(
                $this->filterSchoolLevel !== 'all',
                fn ($query) => $query->where('school_level', $this->filterSchoolLevel),
            )
            ->when(
                $this->filterSectionId,
                fn ($query) => $query->where('section_id', $this->filterSectionId),
            )
            ->latest('updated_at')
            ->limit(40)
            ->get();
    }

    /**
     * @return array<int, string>
     */
    public function getActiveRosterOptionsProperty(): array
    {
        $sectionId = $this->activeSectionId;
        if (! $sectionId && $this->activeSheetId) {
            $sectionId = GradingSheet::query()->whereKey($this->activeSheetId)->value('section_id');
        }

        $section = $sectionId ? Section::query()->find($sectionId) : null;
        if (! $section) {
            return [];
        }

        return $section->users()
            ->select(['users.id', 'users.name', 'users.email'])
            ->orderBy('users.name')
            ->get()
            ->mapWithKeys(fn (User $u): array => [
                (int) $u->id => $u->email ? "{$u->name} ({$u->email})" : $u->name,
            ])
            ->all();
    }

    /** @return Collection<int, Section> */
    public function getActiveSectionOptionsProperty(): Collection
    {
        return Section::query()
            ->when(
                $this->activeSchoolLevel !== '',
                fn ($query) => $query->where('school_level', $this->activeSchoolLevel),
            )
            ->orderBy('name')
            ->get(['id', 'name', 'school_level']);
    }

    public function changeActiveSection(int $sectionId, StudentRosterMatcher $matcher): void
    {
        if ($this->viewingFfg || $this->viewingShsFinal) {
            $newSection = Section::query()->find($sectionId);
            if (! $newSection || (int) $this->activeSectionId === (int) $newSection->id) {
                return;
            }

            if ($this->viewingFfg && $newSection->school_level === Section::SCHOOL_LEVEL_COLLEGE) {
                $this->openFfg((int) $newSection->id);
            } elseif ($this->viewingShsFinal && $newSection->school_level === Section::SCHOOL_LEVEL_SENIOR_HIGH) {
                $this->openShsFinal((int) $newSection->id, $this->shsFinalSemester);
            } else {
                $this->closeSection();
            }

            return;
        }

        $sheet = $this->activeSheetId ? GradingSheet::query()->with('section')->find($this->activeSheetId) : null;
        $newSection = Section::query()->find($sectionId);
        if (! $sheet || ! $newSection || (int) $sheet->section_id === (int) $newSection->id) {
            return;
        }

        $oldSectionName = (string) ($sheet->section?->name ?? $this->activeSectionName);
        if ($oldSectionName !== '' && str_starts_with($this->activeTitle, "{$oldSectionName} — ")) {
            $this->activeTitle = $newSection->name.mb_substr($this->activeTitle, mb_strlen($oldSectionName));
        } elseif ($this->activeTitle === '' || $this->activeTitle === $oldSectionName) {
            $this->activeTitle = "{$newSection->name} — {$sheet->term}";
        }

        $rematchedRows = $matcher->matchRows($newSection, array_values($this->rows));

        $sheet->update([
            'section_id' => $newSection->id,
            'school_level' => $newSection->school_level,
            'title' => $this->activeTitle,
            'rows' => $rematchedRows,
        ]);

        $this->activeSectionId = (int) $newSection->id;
        $this->activeSectionName = $newSection->name;
        $this->activeSchoolLevel = (string) $newSection->school_level;
        $this->rows = $rematchedRows;

        $matchedCount = collect($rematchedRows)->filter(fn (array $r): bool => ! empty($r['user_id']))->count();

        Notification::make()
            ->title("Switched section to {$newSection->name}")
            ->body("Re-matched {$matchedCount} student ".Str::plural('account', $matchedCount)." from {$newSection->name}'s roster.")
            ->success()
            ->send();
    }

    /** @return array<string, string> */
    public function getActiveTermOptionsProperty(): array
    {
        $sheet = $this->activeSheetId ? GradingSheet::query()->with('section')->find($this->activeSheetId) : null;

        return $sheet?->section ? $sheet->section->gradePeriods() : [];
    }

    public function switchOrCreateTerm(string $newTerm, AiGradingSheetAnalyzer $analyzer): void
    {
        $newTerm = trim($newTerm);
        if (($this->viewingFfg || $this->viewingShsFinal) && $this->activeSectionId && $newTerm !== '') {
            $this->openSectionTerm($this->activeSectionId, $newTerm, $analyzer);

            return;
        }

        $current = $this->activeSheetId ? GradingSheet::query()->with('section')->find($this->activeSheetId) : null;
        if (! $current || ! $current->section || $newTerm === '' || $newTerm === $current->term) {
            return;
        }

        $existing = GradingSheet::query()
            ->where('section_id', $current->section_id)
            ->where('term', $newTerm)
            ->latest('updated_at')
            ->first();

        if ($existing) {
            $this->openSheet((int) $existing->id);

            Notification::make()
                ->title("Switched to {$existing->title}")
                ->info()
                ->send();

            return;
        }

        $section = $current->section;
        $title = "{$section->name} — {$newTerm}";

        // If the original workbook is still stored, try parsing the matching tab (e.g. MIDTERM / FINAL / 2ND) from it.
        $parsed = null;
        if ($current->source_path) {
            $candidatePath = storage_path('app/private/'.$current->source_path);
            if (! is_file($candidatePath)) {
                $candidatePath = storage_path('app/'.$current->source_path);
            }
            if (is_file($candidatePath)) {
                try {
                    $parsed = $analyzer->analyze($candidatePath, $section, $newTerm);
                } catch (\Throwable) {
                    $parsed = null;
                }
            }
        }

        if ($parsed !== null) {
            $newSheet = GradingSheet::query()->create([
                'workspace_id' => $current->workspace_id,
                'admin_id' => auth()->id() ?? $current->admin_id,
                'section_id' => $section->id,
                'school_level' => $section->school_level,
                'term' => $newTerm,
                'title' => $title,
                'source_filename' => $current->source_filename,
                'source_path' => $current->source_path,
                'status' => GradingSheet::STATUS_DRAFT,
                'formula_spec' => $parsed['formula_spec'],
                'columns' => $parsed['columns'],
                'rows' => $parsed['rows'],
                'ai_summary' => $parsed['ai_summary'],
                'publish_options' => ['sync_grades' => true, 'sync_activities' => true],
            ]);
        } else {
            // Carry over linked students & formula structure with blank scores for the new term.
            $blankRows = array_map(fn (array $row): array => [
                'row_id' => (string) Str::uuid(),
                'raw_name' => (string) ($row['raw_name'] ?? ''),
                'student_id_code' => $row['student_id_code'] ?? null,
                'user_id' => $row['user_id'] ?? null,
                'matched_name' => $row['matched_name'] ?? null,
                'match_confidence' => $row['match_confidence'] ?? 0,
                'scores' => [],
                'initial_grade' => null,
                'computed_grade' => null,
                'excel_cached_grade' => null,
                'delta_warning' => false,
            ], is_array($current->rows) ? $current->rows : []);

            $newSheet = GradingSheet::query()->create([
                'workspace_id' => $current->workspace_id,
                'admin_id' => auth()->id() ?? $current->admin_id,
                'section_id' => $section->id,
                'school_level' => $section->school_level,
                'term' => $newTerm,
                'title' => $title,
                'source_filename' => $current->source_filename,
                'source_path' => $current->source_path,
                'status' => GradingSheet::STATUS_DRAFT,
                'formula_spec' => $current->formula_spec,
                'columns' => [],
                'rows' => $blankRows,
                'ai_summary' => $current->ai_summary,
                'publish_options' => ['sync_grades' => true, 'sync_activities' => true],
            ]);
        }

        $this->openSheet((int) $newSheet->id);

        Notification::make()
            ->title("Created {$title} Draft")
            ->body($parsed !== null
                ? "Loaded the {$parsed['sheet_name']} tab from your uploaded workbook with remembered student links."
                : 'Created a fresh draft with your section roster and formula. Add columns or click Sync from Platform.')
            ->success()
            ->send();
    }

    public function analyzeUpload(AiGradingSheetAnalyzer $analyzer): void
    {
        $this->validate([
            'uploadSectionId' => ['required', 'integer', 'exists:sections,id'],
            'uploadTerm' => ['required', 'string', 'max:120'],
            'uploadFile' => ['required', 'file', 'extensions:xlsx,xls,csv', 'max:15360'],
        ]);

        $section = Section::query()->findOrFail($this->uploadSectionId);

        /** @var TemporaryUploadedFile $file */
        $file = $this->uploadFile;
        $storedPath = $file->store('grading-sheets', 'local');
        $absolutePath = storage_path('app/private/'.$storedPath);

        if (! is_file($absolutePath)) {
            $absolutePath = storage_path('app/'.$storedPath);
        }

        $shsTrackOverride = ($section->school_level === Section::SCHOOL_LEVEL_SENIOR_HIGH && $this->uploadShsTrack !== 'auto')
            ? $this->uploadShsTrack
            : null;

        $result = $analyzer->analyze($absolutePath, $section, $this->uploadTerm, $shsTrackOverride);

        $title = trim($this->uploadTitle) !== ''
            ? trim($this->uploadTitle)
            : "{$section->name} — {$this->uploadTerm}";

        $sheet = GradingSheet::query()->create([
            'workspace_id' => $section->workspace_id,
            'admin_id' => auth()->id(),
            'section_id' => $section->id,
            'school_level' => $section->school_level,
            'term' => $this->uploadTerm,
            'title' => $title,
            'source_filename' => $file->getClientOriginalName(),
            'source_path' => $storedPath,
            'status' => GradingSheet::STATUS_DRAFT,
            'formula_spec' => $result['formula_spec'],
            'columns' => $result['columns'],
            'rows' => $result['rows'],
            'ai_summary' => $result['ai_summary'],
            'publish_options' => [
                'sync_grades' => true,
                'sync_activities' => true,
            ],
        ]);

        $this->uploadFile = null;
        $this->uploadTitle = '';
        $this->uploadShsTrack = 'auto';
        $this->showCreateForm = false;
        $this->openSheet((int) $sheet->id);

        Notification::make()
            ->title('Grading sheet analyzed and saved as Draft')
            ->body($result['analyzed_with_ai']
                ? 'AI translated your Excel formulas and matched enrolled students. Review before publishing.'
                : 'Parsed your Excel workbook using heuristic grading rules. Review weights and students before publishing.')
            ->success()
            ->send();
    }

    public function openSheet(int $sheetId): void
    {
        $sheet = GradingSheet::query()->with('section:id,name,school_level')->find($sheetId);
        if (! $sheet) {
            return;
        }

        $this->viewingFfg = false;
        $this->viewingShsFinal = false;
        $this->showCreateForm = false;
        $this->activeSheetId = (int) $sheet->id;
        $this->activeSectionId = $sheet->section_id ? (int) $sheet->section_id : null;
        $this->activeSectionName = (string) ($sheet->section?->name ?? '');
        $this->activeSchoolLevel = (string) $sheet->school_level;
        $this->activeStatus = $sheet->status;
        $this->activeTitle = $sheet->title;
        $this->activeTerm = $sheet->term;
        $this->activeSourceFilename = (string) ($sheet->source_filename ?? '');
        $this->activeAiSummary = (string) ($sheet->ai_summary ?? '');
        $this->formulaSpec = is_array($sheet->formula_spec) ? $sheet->formula_spec : [];
        $this->activeShsTrack = $this->resolveActiveShsTrack($this->formulaSpec);
        $this->columns = array_values(is_array($sheet->columns) ? $sheet->columns : []);
        $rawRows = array_values(is_array($sheet->rows) ? $sheet->rows : []);
        foreach ($rawRows as $idx => $row) {
            if (empty($row['row_id'])) {
                $rawRows[$idx]['row_id'] = (string) Str::uuid();
            }
        }
        $this->rows = app(GradingFormulaEngine::class)->recalculateRows(
            $this->formulaSpec,
            $this->columns,
            $rawRows,
        );
        $this->publishSyncGrades = (bool) ($sheet->publish_options['sync_grades'] ?? true);
        $this->publishSyncActivities = (bool) ($sheet->publish_options['sync_activities'] ?? true);

        $firstComponentKey = $this->formulaSpec['components'][0]['key'] ?? 'written_work';
        $this->newColWeightGroup = (string) $firstComponentKey;
    }

    public function openFfg(?int $sectionId = null): void
    {
        $targetSectionId = $sectionId ?? $this->activeSectionId;
        if (! $targetSectionId) {
            return;
        }

        $section = Section::query()->find($targetSectionId);
        if (! $section || $section->school_level !== Section::SCHOOL_LEVEL_COLLEGE) {
            return;
        }

        $this->activeSheetId = null;
        $this->viewingFfg = true;
        $this->viewingShsFinal = false;
        $this->showCreateForm = false;
        $this->showFfgSignatoriesForm = false;
        $this->activeSectionId = (int) $section->id;
        $this->activeSectionName = $section->name;
        $this->activeSchoolLevel = (string) $section->school_level;
        $this->activeTerm = Section::COLLEGE_PERIOD_FFG;
        $this->activeTitle = "{$section->name} — FFG";
        $this->loadFfgSignatoryState($section);
    }

    private function loadFfgSignatoryState(Section $section): void
    {
        $resolved = app(FfgReportConfigService::class)->resolveForSection($section, auth()->user());
        $this->ffgPreparedByName = $resolved['prepared_by_name'];
        $this->ffgPreparedByTitle = $resolved['prepared_by_title'];
        $this->ffgNotedByName = $resolved['noted_by_name'];
        $this->ffgNotedByTitle = $resolved['noted_by_title'];
        $this->ffgSubmittedToName = $resolved['submitted_to_name'];
        $this->ffgSubmittedToTitle = $resolved['submitted_to_title'];
        $this->ffgCertificationText = $resolved['certification_text'];
        $this->ffgHasSectionSignatoryOverride = (bool) $resolved['has_section_override'];
    }

    public function toggleFfgSignatoriesForm(): void
    {
        $this->showFfgSignatoriesForm = ! $this->showFfgSignatoriesForm;
    }

    public function saveFfgSignatories(bool $asWorkspaceDefault = false): void
    {
        $section = $this->activeSectionId ? Section::query()->find($this->activeSectionId) : null;
        if (! $section || $section->school_level !== Section::SCHOOL_LEVEL_COLLEGE) {
            return;
        }

        $payload = [
            'prepared_by_name' => $this->ffgPreparedByName,
            'prepared_by_title' => $this->ffgPreparedByTitle,
            'noted_by_name' => $this->ffgNotedByName,
            'noted_by_title' => $this->ffgNotedByTitle,
            'submitted_to_name' => $this->ffgSubmittedToName,
            'submitted_to_title' => $this->ffgSubmittedToTitle,
            'certification_text' => $this->ffgCertificationText,
        ];

        $config = app(FfgReportConfigService::class);
        if ($asWorkspaceDefault) {
            $config->saveWorkspaceDefaults($payload);
            $config->clearSectionOverrides($section);
            $label = 'Workspace default signatories updated.';
        } else {
            $config->saveSectionOverrides($section, $payload);
            $label = "Signatories saved for {$section->name}.";
        }

        $this->loadFfgSignatoryState($section->fresh());

        Notification::make()
            ->title('FFG Signatories Saved')
            ->body($label)
            ->success()
            ->send();
    }

    public function setFfgRemarkOverride(string $entryKey, string $remark): void
    {
        $section = $this->activeSectionId ? Section::query()->find($this->activeSectionId) : null;
        if (! $section || $section->school_level !== Section::SCHOOL_LEVEL_COLLEGE) {
            return;
        }

        $normalized = strtoupper(trim($remark));
        app(FfgReportConfigService::class)->setRemarkOverride(
            $section,
            $entryKey,
            $normalized !== '' ? $normalized : null,
        );

        if (str_starts_with($entryKey, 'u:')) {
            $userId = (int) substr($entryKey, 2);
            if ($userId > 0) {
                $hasPersistedFfg = Grade::query()
                    ->where('user_id', $userId)
                    ->where('section_id', $section->id)
                    ->where('period', Section::COLLEGE_PERIOD_FFG)
                    ->exists();

                if ($hasPersistedFfg || in_array($normalized, Section::COLLEGE_FFG_SPECIAL_REMARKS, true)) {
                    app(CollegeFfgSyncService::class)->syncForStudent($userId, (int) $section->id, auth()->id());
                }
            }
        }
    }

    /**
     * Dynamically aggregate College Prelim (30%), Midterm (30%), and Final / TFG (40%)
     * across the section's term sheets (or persisted Grade fallback) into live FFG rows.
     *
     * @return list<array<string, mixed>>
     */
    public function getFfgRowsProperty(): array
    {
        if (! $this->viewingFfg || ! $this->activeSectionId) {
            return [];
        }

        $section = Section::query()->find($this->activeSectionId);
        if (! $section || $section->school_level !== Section::SCHOOL_LEVEL_COLLEGE) {
            return [];
        }

        $sheetsByTerm = [];
        foreach (array_keys(Section::COLLEGE_FFG_WEIGHTS) as $termKey) {
            $sheetsByTerm[$termKey] = GradingSheet::query()
                ->where('section_id', $section->id)
                ->where('term', $termKey)
                ->latest('updated_at')
                ->first();
        }

        $persistedGrades = Grade::query()
            ->where('section_id', $section->id)
            ->whereIn('period', [...array_keys(Section::COLLEGE_FFG_WEIGHTS), Section::COLLEGE_PERIOD_FFG])
            ->get()
            ->groupBy('user_id');

        $students = [];

        foreach (['Final', 'Midterm', 'Prelim'] as $termKey) {
            $sheet = $sheetsByTerm[$termKey] ?? null;
            if (! $sheet) {
                continue;
            }

            $sheetRows = is_array($sheet->rows) ? $sheet->rows : [];
            foreach ($sheetRows as $row) {
                $userId = isset($row['user_id']) && is_numeric($row['user_id']) && (int) $row['user_id'] > 0
                    ? (int) $row['user_id']
                    : null;
                $rawName = trim((string) ($row['raw_name'] ?? ''));

                if ($userId === null && $rawName === '') {
                    continue;
                }

                $entryKey = $userId !== null
                    ? "u:{$userId}"
                    : 'n:'.mb_strtolower((string) preg_replace('/\s+/', ' ', $rawName));

                if (! isset($students[$entryKey])) {
                    $students[$entryKey] = [
                        'user_id' => $userId,
                        'raw_name' => $rawName !== '' ? $rawName : ($row['matched_name'] ?? 'Student'),
                        'matched_name' => $row['matched_name'] ?? null,
                        'scores' => ['Prelim' => null, 'Midterm' => null, 'Final' => null],
                    ];
                }

                if ($rawName !== '' && $students[$entryKey]['raw_name'] === 'Student') {
                    $students[$entryKey]['raw_name'] = $rawName;
                }

                $gradeValue = isset($row['computed_grade']) && is_numeric($row['computed_grade'])
                    ? round((float) $row['computed_grade'], 2)
                    : null;

                if ($gradeValue !== null) {
                    $students[$entryKey]['scores'][$termKey] = $gradeValue;
                }
            }
        }

        foreach ($persistedGrades as $userId => $userGrades) {
            $entryKey = 'u:'.(int) $userId;
            if (! isset($students[$entryKey])) {
                $students[$entryKey] = [
                    'user_id' => (int) $userId,
                    'raw_name' => '',
                    'matched_name' => null,
                    'scores' => ['Prelim' => null, 'Midterm' => null, 'Final' => null],
                ];
            }

            foreach (array_keys(Section::COLLEGE_FFG_WEIGHTS) as $termKey) {
                if ($students[$entryKey]['scores'][$termKey] !== null) {
                    continue;
                }

                /** @var Grade|null $gradeRecord */
                $gradeRecord = $userGrades->firstWhere('period', $termKey);
                if ($gradeRecord) {
                    $students[$entryKey]['scores'][$termKey] = (float) $gradeRecord->max_score > 0
                        ? round(((float) $gradeRecord->score / (float) $gradeRecord->max_score) * 100, 2)
                        : round((float) $gradeRecord->score, 2);
                }
            }
        }

        $matchedUserIds = collect($students)
            ->pluck('user_id')
            ->filter(fn (mixed $id): bool => is_int($id) && $id > 0)
            ->unique()
            ->values()
            ->all();

        $usersById = $matchedUserIds !== []
            ? User::query()
                ->whereIn('id', $matchedUserIds)
                ->get(['id', 'name', 'email'])
                ->keyBy('id')
            : collect();

        $remarkOverrides = app(FfgReportConfigService::class)->getRemarkOverrides($section);
        $ffgRows = [];
        foreach ($students as $entryKey => $student) {
            $userId = $student['user_id'];
            /** @var User|null $matchedUser */
            $matchedUser = $userId ? $usersById->get($userId) : null;
            $matchedLabel = 'Unmatched';
            if ($matchedUser) {
                $matchedLabel = $matchedUser->email
                    ? "{$matchedUser->name} ({$matchedUser->email})"
                    : $matchedUser->name;
            } elseif (! empty($student['matched_name'])) {
                $matchedLabel = (string) $student['matched_name'];
            }

            $prelim = $student['scores']['Prelim'];
            $midterm = $student['scores']['Midterm'];
            $final = $student['scores']['Final'];
            $remarkOverride = $remarkOverrides[(string) $entryKey] ?? null;
            $calc = GradingFormulaEngine::computeCollegeFfg($prelim, $midterm, $final, $remarkOverride);

            $persistedFfgRow = $userId && $persistedGrades->has($userId)
                ? $persistedGrades->get($userId)->firstWhere('period', Section::COLLEGE_PERIOD_FFG)
                : null;

            $ffgRows[] = [
                'entry_key' => (string) $entryKey,
                'user_id' => $userId,
                'raw_name' => $student['raw_name'] !== '' ? $student['raw_name'] : ($matchedUser?->name ?? 'Student'),
                'matched_label' => $matchedLabel,
                'prelim' => $prelim,
                'midterm' => $midterm,
                'final' => $final,
                'raw_ffg' => $calc['raw_ffg'],
                'ffg' => $calc['ffg'],
                'provisional_average' => $calc['provisional_average'],
                'remarks' => $calc['remarks'],
                'remark_override' => $remarkOverride,
                'is_complete' => $calc['is_complete'],
                'persisted_ffg' => $persistedFfgRow ? (int) round((float) $persistedFfgRow->score, 0, PHP_ROUND_HALF_UP) : null,
            ];
        }

        return $ffgRows;
    }

    /**
     * Summary counters for the live College FFG report.
     *
     * @return array<string, mixed>
     */
    public function getFfgSummaryProperty(): array
    {
        $rows = collect($this->ffgRows);
        $complete = $rows->where('is_complete', true);
        $outstanding = $rows->where('remarks', 'OUTSTANDING')->count();
        $passed = $rows->where('remarks', 'PASSED')->count();
        $failed = $rows->where('remarks', 'FAILED')->count();
        $dropped = $rows->where('remarks', 'DROPPED')->count();
        $inc = $rows->where('remarks', 'INC')->count();
        $nfe = $rows->where('remarks', 'NFE')->count();
        $incomplete = $rows->filter(fn (array $row): bool => $row['remarks'] === null)->count();

        $sheetStatuses = [];
        if ($this->activeSectionId) {
            foreach (array_keys(Section::COLLEGE_FFG_WEIGHTS) as $termKey) {
                $sheet = GradingSheet::query()
                    ->where('section_id', $this->activeSectionId)
                    ->where('term', $termKey)
                    ->latest('updated_at')
                    ->first(['id', 'status']);
                $sheetStatuses[$termKey] = $sheet?->status ?? 'missing';
            }
        }

        return [
            'total' => $rows->count(),
            'complete' => $complete->count(),
            'outstanding' => $outstanding,
            'passed' => $passed,
            'failed' => $failed,
            'dropped' => $dropped,
            'inc' => $inc,
            'nfe' => $nfe,
            'incomplete' => $incomplete,
            'sheet_statuses' => $sheetStatuses,
        ];
    }

    public function publishFfgGrades(GradingSheetPublisher $publisher, CollegeFfgSyncService $ffgSync): void
    {
        $section = $this->activeSectionId ? Section::query()->find($this->activeSectionId) : null;
        if (! $section || $section->school_level !== Section::SCHOOL_LEVEL_COLLEGE) {
            return;
        }

        $sheetsPublished = 0;
        foreach (array_keys(Section::COLLEGE_FFG_WEIGHTS) as $termKey) {
            $sheet = GradingSheet::query()
                ->with('section')
                ->where('section_id', $section->id)
                ->where('term', $termKey)
                ->latest('updated_at')
                ->first();

            if (! $sheet) {
                continue;
            }

            $publisher->publish(
                $sheet,
                syncGrades: (bool) ($sheet->publish_options['sync_grades'] ?? true),
                syncActivities: (bool) ($sheet->publish_options['sync_activities'] ?? true),
            );
            $sheetsPublished++;
        }

        $syncedCount = $ffgSync->syncForSection($section, auth()->id());

        Notification::make()
            ->title('FFG Grades Published & Synced')
            ->body("Published {$sheetsPublished} term ".Str::plural('sheet', $sheetsPublished)." and synced {$syncedCount} complete FFG ".Str::plural('grade', $syncedCount).' into the Grades table.')
            ->success()
            ->send();
    }

    public function exportFfgSheet(GradingSheetExporter $exporter): ?StreamedResponse
    {
        $section = $this->activeSectionId ? Section::query()->find($this->activeSectionId) : null;
        if (! $section || $section->school_level !== Section::SCHOOL_LEVEL_COLLEGE) {
            return null;
        }

        $ffgRows = $this->ffgRows;
        $termSheets = [];
        foreach (array_keys(Section::COLLEGE_FFG_WEIGHTS) as $termKey) {
            $termSheet = GradingSheet::query()
                ->with('section')
                ->where('section_id', $section->id)
                ->where('term', $termKey)
                ->latest('updated_at')
                ->first();

            if ($termSheet) {
                $termSheets[] = $termSheet;
            }
        }

        $sourceFilename = collect($termSheets)
            ->pluck('source_filename')
            ->filter(fn (mixed $name): bool => is_string($name) && trim($name) !== '')
            ->first();

        $filename = is_string($sourceFilename)
            ? Str::slug(pathinfo($sourceFilename, PATHINFO_FILENAME)).'-ffg-updated-'.now()->format('Y-m-d').'.xlsx'
            : Str::slug($section->name).'-ffg-report-'.now()->format('Y-m-d').'.xlsx';

        $signatories = app(FfgReportConfigService::class)->resolveForSection($section, auth()->user());

        return response()->streamDownload(
            function () use ($exporter, $section, $ffgRows, $termSheets, $signatories): void {
                $exporter->writeFfgToOutput($section, $ffgRows, $termSheets, $signatories);
            },
            $filename,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ],
        );
    }

    public function openShsFinal(?int $sectionId = null, ?string $semesterKey = null): void
    {
        $targetSectionId = $sectionId ?? $this->activeSectionId;
        if (! $targetSectionId) {
            return;
        }

        $section = Section::query()->find($targetSectionId);
        if (! $section || $section->school_level !== Section::SCHOOL_LEVEL_SENIOR_HIGH) {
            return;
        }

        $resolvedSemester = $semesterKey;
        if ($resolvedSemester !== 'first_semester' && $resolvedSemester !== 'second_semester') {
            $hasFirstSem = GradingSheet::query()
                ->where('section_id', $section->id)
                ->where('term', 'like', 'First Semester%')
                ->exists();
            $hasSecondSem = GradingSheet::query()
                ->where('section_id', $section->id)
                ->where('term', 'like', 'Second Semester%')
                ->exists();
            $resolvedSemester = (! $hasFirstSem && $hasSecondSem) ? 'second_semester' : 'first_semester';
        }

        $this->activeSheetId = null;
        $this->viewingFfg = false;
        $this->viewingShsFinal = true;
        $this->showCreateForm = false;
        $this->shsFinalSemester = $resolvedSemester;
        $this->activeSectionId = (int) $section->id;
        $this->activeSectionName = $section->name;
        $this->activeSchoolLevel = (string) $section->school_level;
        $this->activeTerm = Section::seniorHighFinalPeriodForSemester($resolvedSemester);
        $this->activeTitle = "{$section->name} — Final Semestral Grade";
    }

    public function setShsFinalSemester(string $semesterKey): void
    {
        if (! in_array($semesterKey, ['first_semester', 'second_semester'], true)) {
            return;
        }

        $this->shsFinalSemester = $semesterKey;
        $this->activeTerm = Section::seniorHighFinalPeriodForSemester($semesterKey);
    }

    /**
     * Find the latest quarter grading sheets for an SHS semester (normalizing `"Grade"` suffix).
     *
     * @return array{q1: GradingSheet|null, q2: GradingSheet|null, q1_key: string, q2_key: string, q1_label: string, q2_label: string, semester_label: string}
     */
    private function resolveShsSemesterQuarterSheets(Section $section, string $semesterKey): array
    {
        $semSpec = collect(Section::seniorHighGradeSemesters())->firstWhere('key', $semesterKey)
            ?? Section::seniorHighGradeSemesters()[0];

        $q1Key = (string) $semSpec['quarters'][0]['key'];
        $q2Key = (string) $semSpec['quarters'][1]['key'];
        $q1Label = (string) $semSpec['quarters'][0]['label'];
        $q2Label = (string) $semSpec['quarters'][1]['label'];
        $semesterLabel = (string) $semSpec['label'];

        $allSectionSheets = GradingSheet::query()
            ->with('section')
            ->where('section_id', $section->id)
            ->latest('updated_at')
            ->get();

        $findSheet = static function (string $targetTerm) use ($allSectionSheets): ?GradingSheet {
            $norm = Section::normalizeTermKey($targetTerm);

            return $allSectionSheets->first(
                fn (GradingSheet $sheet): bool => Section::normalizeTermKey((string) $sheet->term) === $norm
            );
        };

        return [
            'q1' => $findSheet($q1Key),
            'q2' => $findSheet($q2Key),
            'q1_key' => $q1Key,
            'q2_key' => $q2Key,
            'q1_label' => $q1Label,
            'q2_label' => $q2Label,
            'semester_label' => $semesterLabel,
        ];
    }

    /**
     * Dynamically aggregate SHS 1st & 2nd Quarter (or 3rd & 4th Quarter) grades for a semester
     * into live Final Semestral Grade rows: ROUND(AVERAGE(Q1, Q2), 0), PASSED >= 75 / FAILED < 75.
     *
     * @return list<array<string, mixed>>
     */
    public function getShsFinalRowsProperty(): array
    {
        if (! $this->viewingShsFinal || ! $this->activeSectionId) {
            return [];
        }

        $section = Section::query()->find($this->activeSectionId);
        if (! $section || $section->school_level !== Section::SCHOOL_LEVEL_SENIOR_HIGH) {
            return [];
        }

        $resolved = $this->resolveShsSemesterQuarterSheets($section, $this->shsFinalSemester);
        $q1Key = $resolved['q1_key'];
        $q2Key = $resolved['q2_key'];
        $finalPeriod = Section::seniorHighFinalPeriodForSemester($this->shsFinalSemester);

        $persistedGrades = Grade::query()
            ->where('section_id', $section->id)
            ->whereIn('period', [$q1Key, $q2Key, $finalPeriod])
            ->get()
            ->groupBy('user_id');

        $students = [];
        foreach (['q2' => $resolved['q2'], 'q1' => $resolved['q1']] as $slot => $sheet) {
            if (! $sheet) {
                continue;
            }

            foreach (is_array($sheet->rows) ? $sheet->rows : [] as $row) {
                $userId = isset($row['user_id']) && is_numeric($row['user_id']) && (int) $row['user_id'] > 0
                    ? (int) $row['user_id']
                    : null;
                $rawName = trim((string) ($row['raw_name'] ?? ''));

                if ($userId === null && $rawName === '') {
                    continue;
                }

                $entryKey = $userId !== null
                    ? "u:{$userId}"
                    : 'n:'.mb_strtolower((string) preg_replace('/\s+/', ' ', $rawName));

                if (! isset($students[$entryKey])) {
                    $students[$entryKey] = [
                        'user_id' => $userId,
                        'raw_name' => $rawName !== '' ? $rawName : ($row['matched_name'] ?? 'Student'),
                        'matched_name' => $row['matched_name'] ?? null,
                        'q1' => null,
                        'q2' => null,
                    ];
                }

                if ($rawName !== '' && $students[$entryKey]['raw_name'] === 'Student') {
                    $students[$entryKey]['raw_name'] = $rawName;
                }

                $gradeValue = isset($row['computed_grade']) && is_numeric($row['computed_grade'])
                    ? (float) $row['computed_grade']
                    : null;

                if ($gradeValue !== null) {
                    $students[$entryKey][$slot] = round($gradeValue, 2);
                }
            }
        }

        foreach ($persistedGrades as $userId => $userGrades) {
            $entryKey = 'u:'.(int) $userId;
            if (! isset($students[$entryKey])) {
                $students[$entryKey] = [
                    'user_id' => (int) $userId,
                    'raw_name' => '',
                    'matched_name' => null,
                    'q1' => null,
                    'q2' => null,
                ];
            }

            foreach (['q1' => $q1Key, 'q2' => $q2Key] as $slot => $periodKey) {
                if ($students[$entryKey][$slot] !== null) {
                    continue;
                }

                /** @var Grade|null $gradeRecord */
                $gradeRecord = $userGrades->firstWhere('period', $periodKey);
                if ($gradeRecord) {
                    $students[$entryKey][$slot] = (float) $gradeRecord->max_score > 0
                        ? round(((float) $gradeRecord->score / (float) $gradeRecord->max_score) * 100, 2)
                        : round((float) $gradeRecord->score, 2);
                }
            }
        }

        $matchedUserIds = collect($students)
            ->pluck('user_id')
            ->filter(fn (mixed $id): bool => is_int($id) && $id > 0)
            ->unique()
            ->values()
            ->all();

        $usersById = $matchedUserIds !== []
            ? User::query()
                ->whereIn('id', $matchedUserIds)
                ->get(['id', 'name', 'email'])
                ->keyBy('id')
            : collect();

        $semestralRows = [];
        foreach ($students as $student) {
            $userId = $student['user_id'];
            /** @var User|null $matchedUser */
            $matchedUser = $userId ? $usersById->get($userId) : null;
            $matchedLabel = 'Unmatched';
            if ($matchedUser) {
                $matchedLabel = $matchedUser->email
                    ? "{$matchedUser->name} ({$matchedUser->email})"
                    : $matchedUser->name;
            } elseif (! empty($student['matched_name'])) {
                $matchedLabel = (string) $student['matched_name'];
            }

            $q1 = $student['q1'];
            $q2 = $student['q2'];
            $calc = GradingFormulaEngine::computeShsSemestralGrade($q1, $q2);

            $persistedFinalRow = $userId && $persistedGrades->has($userId)
                ? $persistedGrades->get($userId)->firstWhere('period', $finalPeriod)
                : null;

            $semestralRows[] = [
                'user_id' => $userId,
                'raw_name' => $student['raw_name'] !== '' ? $student['raw_name'] : ($matchedUser?->name ?? 'Student'),
                'matched_label' => $matchedLabel,
                'q1' => $q1,
                'q2' => $q2,
                'raw_average' => $calc['raw_average'],
                'final_grade' => $calc['final_grade'],
                'remarks' => $calc['remarks'],
                'is_complete' => $calc['is_complete'],
                'persisted_final' => $persistedFinalRow ? (int) round((float) $persistedFinalRow->score, 0, PHP_ROUND_HALF_UP) : null,
            ];
        }

        return $semestralRows;
    }

    /**
     * Summary counters for the live SHS Final Semestral Grade report.
     *
     * @return array<string, mixed>
     */
    public function getShsFinalSummaryProperty(): array
    {
        $rows = $this->shsFinalRows;
        $complete = collect($rows)->where('is_complete', true);

        $semSpec = collect(Section::seniorHighGradeSemesters())->firstWhere('key', $this->shsFinalSemester)
            ?? Section::seniorHighGradeSemesters()[0];

        return [
            'total' => count($rows),
            'complete' => $complete->count(),
            'passed' => $complete->where('remarks', 'PASSED')->count(),
            'failed' => $complete->where('remarks', 'FAILED')->count(),
            'incomplete' => count($rows) - $complete->count(),
            'semester_label' => (string) $semSpec['label'],
            'q1_label' => (string) $semSpec['quarters'][0]['label'],
            'q2_label' => (string) $semSpec['quarters'][1]['label'],
        ];
    }

    public function publishShsFinalGrades(GradingSheetPublisher $publisher, ShsSemestralSyncService $shsSync): void
    {
        $section = $this->activeSectionId ? Section::query()->find($this->activeSectionId) : null;
        if (! $section || $section->school_level !== Section::SCHOOL_LEVEL_SENIOR_HIGH) {
            return;
        }

        $resolved = $this->resolveShsSemesterQuarterSheets($section, $this->shsFinalSemester);
        $sheetsPublished = 0;

        foreach (['q1', 'q2'] as $slot) {
            $sheet = $resolved[$slot];
            if (! $sheet) {
                continue;
            }

            $publisher->publish(
                $sheet,
                syncGrades: (bool) ($sheet->publish_options['sync_grades'] ?? true),
                syncActivities: (bool) ($sheet->publish_options['sync_activities'] ?? true),
            );
            $sheetsPublished++;
        }

        $syncedCount = $shsSync->syncForSection($section, $this->shsFinalSemester, auth()->id());

        Notification::make()
            ->title('SHS Final Semestral Grades Published & Synced')
            ->body("Published {$sheetsPublished} quarter ".Str::plural('sheet', $sheetsPublished)." and synced {$syncedCount} complete Final Semestral ".Str::plural('grade', $syncedCount).' into the Grades table.')
            ->success()
            ->send();
    }

    public function exportShsFinalSheet(GradingSheetExporter $exporter): ?StreamedResponse
    {
        $section = $this->activeSectionId ? Section::query()->find($this->activeSectionId) : null;
        if (! $section || $section->school_level !== Section::SCHOOL_LEVEL_SENIOR_HIGH) {
            return null;
        }

        $semestralRows = $this->shsFinalRows;
        $resolved = $this->resolveShsSemesterQuarterSheets($section, $this->shsFinalSemester);
        $quarterSheets = array_values(array_filter([$resolved['q1'], $resolved['q2']]));

        $sourceFilename = collect($quarterSheets)
            ->pluck('source_filename')
            ->filter(fn (mixed $name): bool => is_string($name) && trim($name) !== '')
            ->first();

        $semesterSlug = $this->shsFinalSemester === 'second_semester' ? 'sem2' : 'sem1';
        $filename = is_string($sourceFilename)
            ? Str::slug(pathinfo($sourceFilename, PATHINFO_FILENAME))."-final-semestral-{$semesterSlug}-updated-".now()->format('Y-m-d').'.xlsx'
            : Str::slug($section->name)."-final-semestral-{$semesterSlug}-".now()->format('Y-m-d').'.xlsx';

        $semesterKey = $this->shsFinalSemester;

        return response()->streamDownload(
            function () use ($exporter, $section, $semesterKey, $semestralRows, $quarterSheets): void {
                $exporter->writeShsSemestralToOutput($section, $semesterKey, $semestralRows, $quarterSheets);
            },
            $filename,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ],
        );
    }

    public function syncFromPlatform(PlatformScoreSyncService $syncService): void
    {
        $sheet = $this->activeSheetId ? GradingSheet::query()->with('section')->find($this->activeSheetId) : null;
        if (! $sheet) {
            return;
        }

        $result = $syncService->syncIntoSheet($sheet, $this->formulaSpec, $this->columns, $this->rows);
        $this->columns = $result['columns'];
        $this->rows = $result['rows'];

        Notification::make()
            ->title('Synced scores from platform')
            ->body("{$result['exams_synced']} exams, {$result['assignments_synced']} assignments, and {$result['tasks_synced']} performance tasks synced into this draft. Click Save Draft to keep changes.")
            ->success()
            ->send();
    }

    public function applyShsTrack(string $trackKey, GradingFormulaEngine $engine): void
    {
        if (! isset(GradingFormulaEngine::SHS_TRACKS[$trackKey])) {
            return;
        }

        $this->formulaSpec = GradingFormulaEngine::applyShsTrack($this->formulaSpec, $trackKey);
        $this->activeShsTrack = $trackKey;
        $this->activeAiSummary = GradingFormulaEngine::shsTrackSummary($trackKey);
        $this->recalculate($engine);

        $label = GradingFormulaEngine::SHS_TRACKS[$trackKey]['label'];

        Notification::make()
            ->title("Applied {$label}")
            ->body('Weights and final grades updated. Click Save Draft or Publish to Students to save.')
            ->success()
            ->send();
    }

    public function recalculate(GradingFormulaEngine $engine): void
    {
        $this->rows = $engine->recalculateRows($this->formulaSpec, $this->columns, $this->rows);
        if ($this->activeSchoolLevel === Section::SCHOOL_LEVEL_SENIOR_HIGH) {
            $matchedTrack = $this->inferTrackFromWeights($this->formulaSpec);
            $this->formulaSpec['shs_track'] = $matchedTrack ?? 'custom';
            $this->activeShsTrack = $matchedTrack ?? '';
        }
    }

    /**
     * @param  array<string, mixed>  $formulaSpec
     */
    private function resolveActiveShsTrack(array $formulaSpec): string
    {
        if ($this->activeSchoolLevel !== Section::SCHOOL_LEVEL_SENIOR_HIGH) {
            return '';
        }

        $stored = (string) ($formulaSpec['shs_track'] ?? '');
        if ($stored !== '' && isset(GradingFormulaEngine::SHS_TRACKS[$stored])) {
            return $stored;
        }

        return $this->inferTrackFromWeights($formulaSpec) ?? '';
    }

    /**
     * @param  array<string, mixed>  $formulaSpec
     */
    private function inferTrackFromWeights(array $formulaSpec): ?string
    {
        $weights = [];
        foreach ($formulaSpec['components'] ?? [] as $comp) {
            $key = (string) ($comp['key'] ?? '');
            if ($key !== '') {
                $weights[$key] = (float) ($comp['weight_percent'] ?? 0);
            }
        }

        return GradingFormulaEngine::resolveShsTrackKey(
            null,
            $weights['written_work'] ?? null,
            $weights['performance_task'] ?? null,
            $weights['quarterly_assessment'] ?? null,
        );
    }

    public function addColumn(GradingFormulaEngine $engine): void
    {
        $title = trim($this->newColTitle);
        if ($title === '') {
            Notification::make()
                ->title('Enter a column title first')
                ->warning()
                ->send();

            return;
        }

        $validGroups = collect($this->formulaSpec['components'] ?? [])->pluck('key')->all();
        $weightGroup = in_array($this->newColWeightGroup, $validGroups, true)
            ? $this->newColWeightGroup
            : (string) ($validGroups[0] ?? 'written_work');

        $key = Str::slug($title, '_').'_'.Str::lower(Str::random(4));
        $this->columns[] = [
            'key' => $key,
            'col_letter' => '',
            'title' => $title,
            'task_type' => trim($this->newColTaskType) !== '' ? trim($this->newColTaskType) : 'Activity',
            'weight_group' => $weightGroup,
            'max_points' => max(1.0, (float) $this->newColMaxPoints),
            'activity_task_id' => null,
        ];

        foreach ($this->rows as $idx => $row) {
            $this->rows[$idx]['scores'][$key] = null;
        }

        $this->newColTitle = '';
        $this->recalculate($engine);

        Notification::make()
            ->title("Added column \"{$title}\"")
            ->success()
            ->send();
    }

    public function deleteColumn(int $colIndex, GradingFormulaEngine $engine): void
    {
        if (! isset($this->columns[$colIndex])) {
            return;
        }

        $colKey = (string) ($this->columns[$colIndex]['key'] ?? '');
        array_splice($this->columns, $colIndex, 1);
        $this->columns = array_values($this->columns);

        foreach ($this->rows as $idx => $row) {
            unset($this->rows[$idx]['scores'][$colKey]);
        }

        $this->recalculate($engine);
    }

    public function addRow(): void
    {
        $scores = [];
        foreach ($this->columns as $col) {
            $scores[(string) $col['key']] = null;
        }

        $this->rows[] = [
            'row_id' => (string) Str::uuid(),
            'raw_name' => 'New Student',
            'student_id_code' => null,
            'user_id' => null,
            'matched_name' => null,
            'match_confidence' => 0,
            'scores' => $scores,
            'initial_grade' => null,
            'computed_grade' => null,
            'excel_cached_grade' => null,
            'delta_warning' => false,
        ];
    }

    public function deleteRow(int $rowIndex, GradingFormulaEngine $engine): void
    {
        if (! isset($this->rows[$rowIndex])) {
            return;
        }

        array_splice($this->rows, $rowIndex, 1);
        $this->rows = array_values($this->rows);
        $this->recalculate($engine);
    }

    public function saveDraft(GradingFormulaEngine $engine): void
    {
        $sheet = $this->activeSheetId ? GradingSheet::query()->find($this->activeSheetId) : null;
        if (! $sheet) {
            return;
        }

        $this->recalculate($engine);

        $existingUserIds = collect(is_array($sheet->rows) ? $sheet->rows : [])
            ->pluck('user_id')
            ->filter(fn (mixed $id): bool => is_numeric($id) && (int) $id > 0)
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
        $existingTrackedIds = array_merge(
            $existingUserIds,
            array_map('intval', (array) ($sheet->publish_options['pending_removed_user_ids'] ?? [])),
            array_map('intval', (array) ($sheet->publish_options['synced_user_ids'] ?? [])),
        );
        $currentUserIds = collect($this->rows)
            ->pluck('user_id')
            ->filter(fn (mixed $id): bool => is_numeric($id) && (int) $id > 0)
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
        $pendingRemovedUserIds = array_values(array_diff(
            array_values(array_unique(array_filter($existingTrackedIds, fn (int $id): bool => $id > 0))),
            $currentUserIds,
        ));

        $existingTaskIds = collect(is_array($sheet->columns) ? $sheet->columns : [])
            ->pluck('activity_task_id')
            ->filter(fn (mixed $id): bool => is_numeric($id) && (int) $id > 0)
            ->map(fn (mixed $id): int => (int) $id)
            ->all();
        $existingTrackedTaskIds = array_merge(
            $existingTaskIds,
            array_map('intval', (array) ($sheet->publish_options['pending_removed_task_ids'] ?? [])),
            array_map('intval', (array) ($sheet->publish_options['synced_task_ids'] ?? [])),
        );
        $currentTaskIds = collect($this->columns)
            ->pluck('activity_task_id')
            ->filter(fn (mixed $id): bool => is_numeric($id) && (int) $id > 0)
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();
        $pendingRemovedTaskIds = array_values(array_diff(
            array_values(array_unique(array_filter($existingTrackedTaskIds, fn (int $id): bool => $id > 0))),
            $currentTaskIds,
        ));

        $sheet->update([
            'title' => trim($this->activeTitle) !== '' ? trim($this->activeTitle) : $sheet->title,
            'formula_spec' => $this->formulaSpec,
            'columns' => array_values($this->columns),
            'rows' => array_values($this->rows),
            'ai_summary' => $this->activeAiSummary,
            'publish_options' => [
                'sync_grades' => $this->publishSyncGrades,
                'sync_activities' => $this->publishSyncActivities,
                'synced_user_ids' => array_values(array_map('intval', (array) ($sheet->publish_options['synced_user_ids'] ?? []))),
                'pending_removed_user_ids' => $pendingRemovedUserIds,
                'synced_task_ids' => array_values(array_map('intval', (array) ($sheet->publish_options['synced_task_ids'] ?? []))),
                'pending_removed_task_ids' => $pendingRemovedTaskIds,
            ],
        ]);

        Notification::make()
            ->title('Draft saved')
            ->body('Your edits are saved safely without affecting live student grades.')
            ->success()
            ->send();
    }

    public function publishSheet(GradingFormulaEngine $engine, GradingSheetPublisher $publisher): void
    {
        $sheet = $this->activeSheetId ? GradingSheet::query()->find($this->activeSheetId) : null;
        if (! $sheet) {
            return;
        }

        $this->saveDraft($engine);
        $sheet->refresh();

        $summary = $publisher->publish(
            $sheet,
            syncGrades: $this->publishSyncGrades,
            syncActivities: $this->publishSyncActivities,
        );

        $this->openSheet((int) $sheet->id);

        Notification::make()
            ->title('Grading sheet published')
            ->body("{$summary['grades_synced']} grades, {$summary['tasks_synced']} activity tasks, and {$summary['scores_synced']} activity scores synced ({$summary['skipped_unmatched']} unmatched skipped).")
            ->success()
            ->send();
    }

    public function unpublishSheet(GradingSheetPublisher $publisher): void
    {
        $sheet = $this->activeSheetId ? GradingSheet::query()->find($this->activeSheetId) : null;
        if (! $sheet) {
            return;
        }

        $publisher->unpublish($sheet, removeSyncedRecords: $this->unpublishRemoveSynced);
        $this->unpublishRemoveSynced = false;
        $this->openSheet((int) $sheet->id);

        Notification::make()
            ->title('Reverted to Draft')
            ->success()
            ->send();
    }

    public function exportExcel(GradingFormulaEngine $engine, GradingSheetExporter $exporter): ?StreamedResponse
    {
        $sheet = $this->activeSheetId ? GradingSheet::query()->with('section')->find($this->activeSheetId) : null;
        if (! $sheet) {
            return null;
        }

        $this->recalculate($engine);

        $title = trim($this->activeTitle) !== '' ? trim($this->activeTitle) : $sheet->title;
        $filename = Str::slug($title).'-'.now()->format('Y-m-d').'.xlsx';
        $formulaSpec = $this->formulaSpec;
        $columns = array_values($this->columns);
        $rows = array_values($this->rows);

        return response()->streamDownload(
            function () use ($exporter, $sheet, $title, $formulaSpec, $columns, $rows): void {
                $exporter->writeToOutput($sheet, $title, $formulaSpec, $columns, $rows);
            },
            $filename,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ],
        );
    }

    public function exportSheetById(int $sheetId, GradingFormulaEngine $engine, GradingSheetExporter $exporter): ?StreamedResponse
    {
        $sheet = GradingSheet::query()->with('section')->find($sheetId);
        if (! $sheet) {
            return null;
        }

        $formulaSpec = is_array($sheet->formula_spec) ? $sheet->formula_spec : [];
        $columns = is_array($sheet->columns) ? array_values($sheet->columns) : [];
        $rows = $engine->recalculateRows($formulaSpec, $columns, is_array($sheet->rows) ? array_values($sheet->rows) : []);
        $title = $sheet->title;
        $filename = Str::slug($title).'-'.now()->format('Y-m-d').'.xlsx';

        return response()->streamDownload(
            function () use ($exporter, $sheet, $title, $formulaSpec, $columns, $rows): void {
                $exporter->writeToOutput($sheet, $title, $formulaSpec, $columns, $rows);
            },
            $filename,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            ],
        );
    }

    public function deleteSectionSheets(int $sectionId): void
    {
        $deleted = GradingSheet::query()
            ->where('section_id', $sectionId)
            ->delete();

        if ($this->activeSectionId === $sectionId) {
            $this->closeSection();
        }

        if ($deleted > 0) {
            Notification::make()
                ->title("Deleted {$deleted} grading ".Str::plural('sheet', $deleted))
                ->success()
                ->send();
        }
    }

    public function deleteSheet(int $sheetId): void
    {
        $sheet = GradingSheet::query()->find($sheetId);
        if (! $sheet) {
            return;
        }

        $sectionId = $sheet->section_id;
        $sheet->delete();

        if ($this->activeSheetId === $sheetId) {
            $next = $sectionId
                ? GradingSheet::query()->where('section_id', $sectionId)->latest('updated_at')->first()
                : null;

            if ($next) {
                $this->openSheet((int) $next->id);
            } else {
                $this->closeSection();
            }
        }

        Notification::make()
            ->title('Grading sheet deleted')
            ->success()
            ->send();
    }
}
