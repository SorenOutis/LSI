<?php

namespace App\Filament\Pages;

use App\Models\GradingSheet;
use App\Models\Section;
use App\Models\User;
use App\Services\GradingSheets\AiGradingSheetAnalyzer;
use App\Services\GradingSheets\GradingFormulaEngine;
use App\Services\GradingSheets\GradingSheetExporter;
use App\Services\GradingSheets\GradingSheetPublisher;
use App\Services\GradingSheets\PlatformScoreSyncService;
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
                ->visible(fn (): bool => $this->activeSheetId === null)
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

        $this->showCreateForm = true;
    }

    public function closeCreateForm(): void
    {
        $this->showCreateForm = false;
    }

    public function closeSection(): void
    {
        $this->activeSheetId = null;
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
        $this->columns = is_array($sheet->columns) ? $sheet->columns : [];
        $this->rows = app(GradingFormulaEngine::class)->recalculateRows(
            $this->formulaSpec,
            $this->columns,
            is_array($sheet->rows) ? $sheet->rows : [],
        );
        $this->publishSyncGrades = (bool) ($sheet->publish_options['sync_grades'] ?? true);
        $this->publishSyncActivities = (bool) ($sheet->publish_options['sync_activities'] ?? true);

        $firstComponentKey = $this->formulaSpec['components'][0]['key'] ?? 'written_work';
        $this->newColWeightGroup = (string) $firstComponentKey;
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

    public function deleteRow(int $rowIndex): void
    {
        if (! isset($this->rows[$rowIndex])) {
            return;
        }

        array_splice($this->rows, $rowIndex, 1);
    }

    public function saveDraft(GradingFormulaEngine $engine): void
    {
        $sheet = $this->activeSheetId ? GradingSheet::query()->find($this->activeSheetId) : null;
        if (! $sheet) {
            return;
        }

        $this->recalculate($engine);

        $sheet->update([
            'title' => trim($this->activeTitle) !== '' ? trim($this->activeTitle) : $sheet->title,
            'formula_spec' => $this->formulaSpec,
            'columns' => array_values($this->columns),
            'rows' => array_values($this->rows),
            'ai_summary' => $this->activeAiSummary,
            'publish_options' => [
                'sync_grades' => $this->publishSyncGrades,
                'sync_activities' => $this->publishSyncActivities,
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
