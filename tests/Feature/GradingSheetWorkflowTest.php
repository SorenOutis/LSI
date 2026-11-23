<?php

use App\Filament\Pages\GradingSheetWorkspace;
use App\Filament\Resources\Grades\Pages\ListGrades;
use App\Models\ActivityTask;
use App\Models\ActivityTaskScore;
use App\Models\Assignment;
use App\Models\Exam;
use App\Models\ExamPart;
use App\Models\ExamSubmission;
use App\Models\Grade;
use App\Models\GradingSheet;
use App\Models\Section;
use App\Models\Setting;
use App\Models\Submission;
use App\Models\User;
use App\Services\GradingSheets\AiGradingSheetAnalyzer;
use App\Services\GradingSheets\GradingFormulaEngine;
use App\Services\GradingSheets\GradingSheetExporter;
use App\Services\GradingSheets\GradingSheetPublisher;
use App\Services\GradingSheets\PlatformScoreSyncService;
use App\Services\GradingSheets\StudentRosterMatcher;
use Filament\Actions\Testing\TestAction;
use Livewire\Livewire;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

beforeEach(function () {
    Setting::flushAllCaches();
    Setting::setGlobal('ai_provider', 'none');
});

function createSampleGradingWorkbook(string $path): void
{
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Midterm');

    $sheet->fromArray([
        ['Student Name', 'Quiz 1', 'Performance Task 1', 'Midterm Exam', 'Final Grade'],
        ['HPS', 20, 50, 100, 100],
        ['Dela Cruz, Juan', 18, 45, 90, '=(B3/20)*30+(C3/50)*40+(D3/100)*30'],
        ['Unknown Student', 15, 40, 80, '=(B4/20)*30+(C4/50)*40+(D4/100)*30'],
    ]);

    (new Xlsx($spreadsheet))->save($path);
    $spreadsheet->disconnectWorksheets();
}

it('parses an Excel grading sheet with formulas, matches students, and keeps it as a draft without touching student grades', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create([
        'name' => 'BSIT 2A',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);
    $student = User::factory()->create(['name' => 'Juan Dela Cruz']);
    $student->sections()->attach($section->id);

    $tmpPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'test_grading_'.uniqid().'.xlsx';
    createSampleGradingWorkbook($tmpPath);

    try {
        $result = app(AiGradingSheetAnalyzer::class)->analyze($tmpPath, $section, 'Midterm');
    } finally {
        @unlink($tmpPath);
    }

    expect($result['columns'])->toHaveCount(3)
        ->and($result['columns'][1]['task_type'])->toBe('Performance Task')
        ->and($result['rows'])->toHaveCount(2)
        ->and($result['rows'][0]['user_id'])->toBe($student->id)
        ->and($result['rows'][0]['computed_grade'])->toBe(90)
        ->and($result['rows'][1]['user_id'])->toBeNull();

    // Draft analysis must never write to student grades or activity tasks.
    expect(Grade::query()->count())->toBe(0)
        ->and(ActivityTask::query()->count())->toBe(0);
});

it('supports editing drafts, adding/deleting columns, publishing grades and per-activity performance tasks, and reverting to draft', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create([
        'name' => 'Grade 11 - STEM',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
    ]);
    $student = User::factory()->create(['name' => 'Maria Santos']);
    $student->sections()->attach($section->id);

    $sheet = GradingSheet::factory()->create([
        'workspace_id' => $section->workspace_id,
        'admin_id' => $admin->id,
        'section_id' => $section->id,
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'term' => 'First Semester - 1st Quarter Grade',
        'status' => GradingSheet::STATUS_DRAFT,
        'formula_spec' => [
            'components' => [
                ['key' => 'written_work', 'label' => 'Written Work', 'task_type' => 'Written Work', 'weight_percent' => 50],
                ['key' => 'performance_task', 'label' => 'Performance Task', 'task_type' => 'Performance Task', 'weight_percent' => 50],
            ],
            'transmutation' => 'none',
            'rounding_mode' => 'half_up',
        ],
        'columns' => [
            [
                'key' => 'quiz_1',
                'col_letter' => 'B',
                'title' => 'Quiz 1',
                'task_type' => 'Written Work',
                'weight_group' => 'written_work',
                'max_points' => 100,
                'activity_task_id' => null,
            ],
            [
                'key' => 'pt_1',
                'col_letter' => 'C',
                'title' => 'Performance Task 1',
                'task_type' => 'Performance Task',
                'weight_group' => 'performance_task',
                'max_points' => 100,
                'activity_task_id' => null,
            ],
        ],
        'rows' => [
            [
                'row_id' => 'row-1',
                'raw_name' => 'Maria Santos',
                'student_id_code' => null,
                'user_id' => $student->id,
                'matched_name' => $student->name,
                'match_confidence' => 100,
                'scores' => ['quiz_1' => 97, 'pt_1' => 98],
                'initial_grade' => null,
                'computed_grade' => null,
                'excel_cached_grade' => null,
                'delta_warning' => false,
            ],
        ],
    ]);

    // Verify 97.50 rounds up to 98 deterministically.
    $recalculated = app(GradingFormulaEngine::class)->recalculateRows(
        $sheet->formula_spec,
        $sheet->columns,
        $sheet->rows,
    );
    expect($recalculated[0]['computed_grade'])->toBe(98);

    // Edit in Livewire workspace (add a column, save draft — still no student grades written).
    Livewire::test(GradingSheetWorkspace::class)
        ->call('openSheet', $sheet->id)
        ->set('newColTitle', 'Performance Task 2')
        ->set('newColTaskType', 'Performance Task')
        ->set('newColWeightGroup', 'performance_task')
        ->set('newColMaxPoints', 50)
        ->call('addColumn')
        ->call('saveDraft')
        ->assertNotified();

    $sheet->refresh();
    expect($sheet->status)->toBe(GradingSheet::STATUS_DRAFT)
        ->and($sheet->columns)->toHaveCount(3)
        ->and(Grade::query()->count())->toBe(0)
        ->and(ActivityTask::query()->count())->toBe(0);

    // Publish both grades and per-activity tasks to Activity Record.
    $summary = app(GradingSheetPublisher::class)->publish($sheet, syncGrades: true, syncActivities: true);

    expect($summary['grades_synced'])->toBe(1)
        ->and($summary['tasks_synced'])->toBe(3)
        ->and($summary['scores_synced'])->toBe(2);

    $sheet->refresh();
    expect($sheet->isPublished())->toBeTrue();

    // With Performance Task 2 (max 50) left blank, PT is 98/150 (65.33%) and WW is 97/100 (97%) => 81.17 => 81.
    expect(Grade::query()->where('user_id', $student->id)->value('score'))->toEqual(81.0);
    expect(ActivityTask::query()->where('section_id', $section->id)->where('task_type', 'Performance Task')->count())->toBe(2);
    expect(ActivityTaskScore::query()->where('user_id', $student->id)->count())->toBe(2);

    // Revert to Draft and remove synced records.
    app(GradingSheetPublisher::class)->unpublish($sheet, removeSyncedRecords: true);
    $sheet->refresh();
    expect($sheet->isDraft())->toBeTrue()
        ->and(Grade::query()->count())->toBe(0)
        ->and(ActivityTask::query()->count())->toBe(0);
});

it('auto-detects header row, student name column, skips MALE/FEMALE dividers, and matches names with middle initials', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create([
        'name' => 'Grade 11 - STEM',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
    ]);
    $juan = User::factory()->create(['name' => 'Juan Dela Cruz']);
    $maria = User::factory()->create(['name' => 'Maria Santos']);
    $section->users()->attach([$juan->id, $maria->id]);

    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Q1');
    $sheet->fromArray([
        ['Republic of the Philippines'],
        ['Department of Education'],
        ['Senior High School Class Record'],
        ['Grade & Section: Grade 11 - STEM'],
        ['#', "Learners' Names", 'WW 1', 'PT 1', 'Quarterly Exam', 'Final Grade'],
        ['', 'HIGHEST POSSIBLE SCORE', 20, 50, 100, 100],
        ['', 'MALE', '', '', '', ''],
        [1, '1. DELA CRUZ, JUAN M.', 18, 45, 90, 93],
        ['', 'FEMALE', '', '', '', ''],
        [2, 'Santos, Maria', 20, 50, 95, 98],
    ]);

    $tmpPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'test_deped_'.uniqid().'.xlsx';
    (new Xlsx($spreadsheet))->save($tmpPath);
    $spreadsheet->disconnectWorksheets();

    try {
        $result = app(AiGradingSheetAnalyzer::class)->analyze($tmpPath, $section, 'First Semester - 1st Quarter Grade');
    } finally {
        @unlink($tmpPath);
    }

    expect($result['columns'])->toHaveCount(3)
        ->and($result['rows'])->toHaveCount(2)
        ->and($result['rows'][0]['user_id'])->toBe($juan->id)
        ->and($result['rows'][1]['user_id'])->toBe($maria->id);
});

it('links unmatched students whose platform nickname differs from Excel, enrolls them on publish, and remembers the link on future sheets', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create([
        'name' => 'BSIT 3B',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);
    $nicknameStudent = User::factory()->create([
        'name' => 'ShadowFox99',
        'email' => 'carlo.reyes@school.edu',
    ]);

    // Save a draft where the teacher manually links "Reyes, Carlo" -> ShadowFox99
    $sheet = GradingSheet::factory()->create([
        'workspace_id' => $section->workspace_id,
        'admin_id' => $admin->id,
        'section_id' => $section->id,
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
        'term' => 'Prelim',
        'columns' => [
            [
                'key' => 'quiz_1',
                'col_letter' => 'B',
                'title' => 'Quiz 1',
                'task_type' => 'Activity',
                'weight_group' => 'written_work',
                'max_points' => 100,
                'activity_task_id' => null,
            ],
        ],
        'rows' => [
            [
                'row_id' => 'row-nick',
                'raw_name' => 'Reyes, Carlo',
                'student_id_code' => null,
                'user_id' => $nicknameStudent->id,
                'matched_name' => $nicknameStudent->name,
                'match_confidence' => 100,
                'scores' => ['quiz_1' => 92],
                'initial_grade' => 92,
                'computed_grade' => 92,
                'excel_cached_grade' => 92,
                'delta_warning' => false,
            ],
        ],
    ]);

    // Publishing automatically attaches the manually linked student to the section so /grades shows it.
    app(GradingSheetPublisher::class)->publish($sheet, syncGrades: true, syncActivities: true);
    expect($section->users()->where('users.id', $nicknameStudent->id)->exists())->toBeTrue();

    // Future sheet with "Reyes, Carlo" automatically remembers the link to ShadowFox99.
    $matched = app(StudentRosterMatcher::class)->matchRows($section, [
        ['raw_name' => 'Reyes, Carlo', 'student_id_code' => null],
    ]);
    expect($matched[0]['user_id'])->toBe($nicknameStudent->id)
        ->and($matched[0]['match_confidence'])->toBe(100);
});

it('syncs Exams, Assignments, and Performance Tasks from the platform into a grading sheet and supports adding columns on College sheets', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create([
        'name' => 'BSBA 2-1',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);
    $student = User::factory()->create(['name' => 'Alex Cruz']);
    $section->users()->attach($student->id);

    // 1. Create a graded Exam in Prelim
    $exam = Exam::factory()->create([
        'section_id' => $section->id,
        'term' => 'Prelim',
        'title' => 'Prelim Exam',
        'status' => 'published',
    ]);
    $part = ExamPart::create([
        'exam_id' => $exam->id,
        'title' => 'Part 1',
        'type' => 'section',
        'points' => 50,
        'order' => 1,
    ]);
    ExamSubmission::create([
        'user_id' => $student->id,
        'exam_id' => $exam->id,
        'exam_part_id' => $part->id,
        'answers' => [],
        'status' => 'graded',
        'score' => 45,
    ]);

    // 2. Create a graded Assignment in Prelim
    $assignment = Assignment::create([
        'title' => 'Lab Assignment 1',
        'term' => 'Prelim',
        'points_possible' => 50,
        'admin_id' => $admin->id,
        'workspace_id' => $section->workspace_id,
    ]);
    $assignment->sections()->attach($section->id);
    Submission::create([
        'user_id' => $student->id,
        'assignment_id' => $assignment->id,
        'submitted' => true,
        'points' => 45,
    ]);

    // 3. Create a Performance Task in Prelim
    $pt = ActivityTask::create([
        'workspace_id' => $section->workspace_id,
        'admin_id' => $admin->id,
        'section_id' => $section->id,
        'term' => 'Prelim',
        'title' => 'Practical Demo 1',
        'task_type' => 'Performance Task',
        'max_points' => 50,
    ]);
    ActivityTaskScore::create([
        'workspace_id' => $section->workspace_id,
        'activity_task_id' => $pt->id,
        'user_id' => $student->id,
        'score' => 48,
    ]);

    $sheet = GradingSheet::factory()->create([
        'workspace_id' => $section->workspace_id,
        'admin_id' => $admin->id,
        'section_id' => $section->id,
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
        'term' => 'Prelim',
        'formula_spec' => [
            'components' => [
                ['key' => 'class_standing', 'label' => 'Class Standing', 'task_type' => 'Activity', 'weight_percent' => 60],
                ['key' => 'exam', 'label' => 'Major Exam', 'task_type' => 'Major Exam', 'weight_percent' => 40],
            ],
            'transmutation' => 'dccp_college',
            'rounding_mode' => 'half_up',
        ],
        'columns' => [],
        'rows' => [],
    ]);

    Livewire::test(GradingSheetWorkspace::class)
        ->call('openSheet', $sheet->id)
        ->call('syncFromPlatform')
        ->assertCount('columns', 3)
        ->assertCount('rows', 1)
        ->set('newColTitle', 'Extra Quiz')
        ->set('newColTaskType', 'Quiz')
        ->set('newColWeightGroup', 'class_standing')
        ->set('newColMaxPoints', 20)
        ->call('addColumn')
        ->assertCount('columns', 4)
        ->call('publishSheet');

    // Exam & Assignment columns must NOT be duplicated into ActivityTask on publish!
    expect(ActivityTask::query()->where('section_id', $section->id)->count())->toBe(2); // Practical Demo 1 + Extra Quiz
    expect(Grade::query()->where('user_id', $student->id)->where('period', 'Prelim')->exists())->toBeTrue();

    // Switching the term dropdown to Midterm creates a new Draft for the same section and preserves linked students.
    Livewire::test(GradingSheetWorkspace::class)
        ->call('openSheet', $sheet->id)
        ->call('switchOrCreateTerm', 'Midterm')
        ->assertSet('activeTerm', 'Midterm')
        ->assertSet('activeStatus', GradingSheet::STATUS_DRAFT);

    expect(GradingSheet::query()->where('section_id', $section->id)->where('term', 'Midterm')->exists())->toBeTrue();
});

it('displays the uploaded source filename and exports the grading sheet with recorded inputs as Excel', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create([
        'name' => 'BSBA 2-1',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);
    $student = User::factory()->create([
        'name' => 'Ana Reyes',
        'email' => 'ana.reyes@school.edu',
    ]);
    $section->users()->attach($student->id);

    $sheet = GradingSheet::factory()->create([
        'workspace_id' => $section->workspace_id,
        'admin_id' => $admin->id,
        'section_id' => $section->id,
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
        'term' => 'Prelim',
        'title' => 'BSBA 2-1 — Prelim',
        'source_filename' => 'BSBA-2 Computer Application.xls',
        'formula_spec' => [
            'components' => [
                ['key' => 'class_standing', 'label' => 'Class Standing', 'task_type' => 'Activity', 'weight_percent' => 60],
                ['key' => 'exam', 'label' => 'Major Exam', 'task_type' => 'Major Exam', 'weight_percent' => 40],
            ],
            'transmutation' => 'dccp_college',
            'rounding_mode' => 'half_up',
        ],
        'columns' => [
            [
                'key' => 'assign_1',
                'col_letter' => 'C',
                'title' => 'Assign1',
                'task_type' => 'Activity',
                'weight_group' => 'class_standing',
                'max_points' => 50,
                'activity_task_id' => null,
            ],
            [
                'key' => 'prelim_exam',
                'col_letter' => 'G',
                'title' => 'Prelim Exam',
                'task_type' => 'Major Exam',
                'weight_group' => 'exam',
                'max_points' => 100,
                'activity_task_id' => null,
            ],
        ],
        'rows' => [
            [
                'row_id' => 'row-1',
                'raw_name' => 'Reyes, Ana',
                'student_id_code' => null,
                'user_id' => $student->id,
                'matched_name' => $student->name,
                'match_confidence' => 100,
                'scores' => ['assign_1' => 45, 'prelim_exam' => 90],
                'initial_grade' => 93.4,
                'computed_grade' => 93,
                'excel_cached_grade' => 93,
                'delta_warning' => false,
            ],
        ],
    ]);

    Livewire::test(GradingSheetWorkspace::class)
        ->call('openSheet', $sheet->id)
        ->assertSet('activeSourceFilename', 'BSBA-2 Computer Application.xls')
        ->assertSee('BSBA-2 Computer Application.xls')
        ->set('rows.0.scores.assign_1', 50)
        ->call('exportExcel')
        ->assertFileDownloaded();

    // Verify exported spreadsheet structure and recorded inputs directly.
    $recalculated = app(GradingFormulaEngine::class)->recalculateRows(
        $sheet->formula_spec,
        $sheet->columns,
        [array_merge($sheet->rows[0], ['scores' => ['assign_1' => 50, 'prelim_exam' => 90]])],
    );

    $spreadsheet = app(GradingSheetExporter::class)->buildSpreadsheet(
        $sheet->load('section'),
        $sheet->title,
        $sheet->formula_spec,
        $sheet->columns,
        $recalculated,
    );

    $ws = $spreadsheet->getActiveSheet();
    expect($ws->getTitle())->toBe('Prelim')
        ->and($ws->getCell('A1')->getValue())->toBe('BSBA 2-1 — Prelim')
        ->and((string) $ws->getCell('A2')->getValue())->toContain('BSBA-2 Computer Application.xls')
        ->and($ws->getCell('D6')->getValue())->toEqual(50.0)
        ->and($ws->getCell('E6')->getValue())->toEqual(100.0)
        ->and($ws->getCell('B7')->getValue())->toBe('Reyes, Ana')
        ->and((string) $ws->getCell('C7')->getValue())->toContain('Ana Reyes')
        ->and($ws->getCell('D7')->getValue())->toEqual(50.0)
        ->and($ws->getCell('E7')->getValue())->toEqual(90.0)
        ->and($ws->getCell('G7')->getValue())->toEqual((float) $recalculated[0]['computed_grade']);
});

it('organizes sheets by section on the hub with Prelim/Midterm/Final inside each section and toggles the create drawer', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create([
        'name' => 'BSBA 2-1',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);

    GradingSheet::factory()->create([
        'workspace_id' => $section->workspace_id,
        'admin_id' => $admin->id,
        'section_id' => $section->id,
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
        'term' => 'Prelim',
        'title' => 'BSBA 2-1 — Prelim',
        'source_filename' => 'BSBA-2 Computer Application.xls',
        'status' => GradingSheet::STATUS_PUBLISHED,
    ]);

    GradingSheet::factory()->create([
        'workspace_id' => $section->workspace_id,
        'admin_id' => $admin->id,
        'section_id' => $section->id,
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
        'term' => 'Midterm',
        'title' => 'BSBA 2-1 — Midterm',
        'source_filename' => 'BSBA-2 Computer Application.xls',
        'status' => GradingSheet::STATUS_DRAFT,
    ]);

    $component = Livewire::test(GradingSheetWorkspace::class)
        ->assertSet('activeSheetId', null)
        ->assertSet('showCreateForm', false)
        ->assertSee('Create Grading Sheet')
        ->assertSee('BSBA 2-1')
        ->assertSee('Prelim')
        ->assertSee('Midterm')
        ->assertSee('+ Final')
        ->call('openCreateForm')
        ->assertSet('showCreateForm', true)
        ->call('closeCreateForm')
        ->assertSet('showCreateForm', false)
        ->call('openSectionTerm', $section->id, 'Final')
        ->assertSet('activeSectionId', $section->id)
        ->assertSet('activeTerm', 'Final')
        ->assertSet('activeStatus', GradingSheet::STATUS_DRAFT)
        ->call('closeSection')
        ->assertSet('activeSheetId', null);

    expect($component->instance()->sectionGroups)->toHaveCount(1)
        ->and($component->instance()->sectionGroups[0]['terms'])->toHaveCount(3);

    $latestId = $component->instance()->sectionGroups[0]['latest_sheet_id'];

    $component
        ->assertSee('Edit')
        ->assertSee('Export')
        ->assertSee('Delete')
        ->call('exportSheetById', $latestId)
        ->assertFileDownloaded()
        ->call('deleteSectionSheets', $section->id);

    expect(GradingSheet::query()->where('section_id', $section->id)->count())->toBe(0);
});

it('counts missing activity and exam scores as 0 against total HPS in DCCP College 60/40 formulas', function () {
    $formulaSpec = [
        'components' => [
            ['key' => 'class_standing', 'label' => 'Class Standing', 'task_type' => 'Activity', 'weight_percent' => 60],
            ['key' => 'exam', 'label' => 'Major Exam', 'task_type' => 'Major Exam', 'weight_percent' => 40],
        ],
        'transmutation' => 'dccp_college',
        'rounding_mode' => 'half_up',
    ];

    $columns = [
        ['key' => 'act_1', 'title' => 'Act 1', 'task_type' => 'Activity', 'weight_group' => 'class_standing', 'max_points' => 50],
        ['key' => 'act_2', 'title' => 'Act 2', 'task_type' => 'Activity', 'weight_group' => 'class_standing', 'max_points' => 50],
        ['key' => 'act_3', 'title' => 'Act 3', 'task_type' => 'Activity', 'weight_group' => 'class_standing', 'max_points' => 50],
        ['key' => 'act_4', 'title' => 'Act 4', 'task_type' => 'Activity', 'weight_group' => 'class_standing', 'max_points' => 50],
        ['key' => 'exam', 'title' => 'Exam', 'task_type' => 'Major Exam', 'weight_group' => 'exam', 'max_points' => 100],
    ];

    // Matches De Vera, Trixie on BSBA-2 MIDTERM: Act 1 = 45, Act 2-4 blank, Exam blank.
    // CS = 45/200 => 70 + 10*(45/200) = 72.25; Exam = 0/100 => 70; Final = 72.25*0.6 + 70*0.4 = 71.35 => 71.
    $rows = app(GradingFormulaEngine::class)->recalculateRows($formulaSpec, $columns, [
        [
            'row_id' => 'trixie',
            'raw_name' => 'De Vera, Trixie',
            'scores' => ['act_1' => 45, 'act_2' => null, 'act_3' => null, 'act_4' => null, 'exam' => null],
            'excel_cached_grade' => 71.35,
        ],
        [
            'row_id' => 'blank-student',
            'raw_name' => 'Blank Student',
            'scores' => ['act_1' => null, 'act_2' => null, 'act_3' => null, 'act_4' => null, 'exam' => null],
            'excel_cached_grade' => null,
        ],
    ]);

    expect($rows[0]['initial_grade'])->toBe(71.35)
        ->and($rows[0]['computed_grade'])->toBe(71)
        ->and($rows[0]['delta_warning'])->toBeFalse()
        ->and($rows[1]['computed_grade'])->toBeNull();
});

it('resets a single student manual grade override back to their grading sheet without affecting other students', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create([
        'name' => 'BSBA 2-1',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);
    $studentA = User::factory()->create(['name' => 'Student Alpha']);
    $studentB = User::factory()->create(['name' => 'Student Beta']);
    $section->users()->attach([$studentA->id, $studentB->id]);

    $sheet = GradingSheet::factory()->create([
        'workspace_id' => $section->workspace_id,
        'admin_id' => $admin->id,
        'section_id' => $section->id,
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
        'term' => 'Prelim',
        'formula_spec' => [
            'components' => [
                ['key' => 'class_standing', 'label' => 'Class Standing', 'task_type' => 'Activity', 'weight_percent' => 60],
                ['key' => 'exam', 'label' => 'Major Exam', 'task_type' => 'Major Exam', 'weight_percent' => 40],
            ],
            'transmutation' => 'none',
            'rounding_mode' => 'half_up',
        ],
        'columns' => [
            ['key' => 'act_1', 'title' => 'Act 1', 'task_type' => 'Activity', 'weight_group' => 'class_standing', 'max_points' => 100],
            ['key' => 'exam', 'title' => 'Exam', 'task_type' => 'Major Exam', 'weight_group' => 'exam', 'max_points' => 100],
        ],
        'rows' => [
            [
                'row_id' => 'row-a',
                'raw_name' => 'Alpha, Student',
                'user_id' => $studentA->id,
                'scores' => ['act_1' => 90, 'exam' => 95],
                'computed_grade' => 92,
            ],
            [
                'row_id' => 'row-b',
                'raw_name' => 'Beta, Student',
                'user_id' => $studentB->id,
                'scores' => ['act_1' => 85, 'exam' => 95],
                'computed_grade' => 89,
            ],
        ],
    ]);

    app(GradingSheetPublisher::class)->publish($sheet, syncGrades: true, syncActivities: false);

    $gradeA = Grade::query()->where('user_id', $studentA->id)->firstOrFail();
    $gradeB = Grade::query()->where('user_id', $studentB->id)->firstOrFail();

    // Manually override both students on /admin/grades.
    $gradeA->update(['score' => 75]);
    $gradeB->update(['score' => 80]);

    // Reset only Student A from the ListGrades table action.
    Livewire::test(ListGrades::class)
        ->callAction(TestAction::make('resetToSheet')->table($gradeA))
        ->assertNotified();

    expect((float) $gradeA->fresh()->score)->toEqual(92.0)
        ->and((float) $gradeB->fresh()->score)->toEqual(80.0);
});

it('scopes student Activity Record to only activities, assignments, and exams in the published grading sheet', function () {
    $admin = User::factory()->superAdmin()->create();
    $section = Section::factory()->create([
        'name' => 'Drinks',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
        'activity_record_enabled' => true,
    ]);
    $student = User::factory()->create([
        'name' => 'Bazan, Ryza',
    ]);
    if ($section->workspace_id) {
        $student->workspaces()->syncWithoutDetaching([$section->workspace_id => ['role' => 'student']]);
    }
    $section->users()->attach($student->id);

    // 1. An unrelated online Exam & Assignment in the same section+term NOT included in the Grading Sheet.
    $unrelatedExam = Exam::factory()->create([
        'workspace_id' => $section->workspace_id,
        'section_id' => $section->id,
        'term' => 'Prelim',
        'title' => 'erty',
        'status' => 'published',
    ]);
    ExamPart::create([
        'exam_id' => $unrelatedExam->id,
        'title' => 'Part 1',
        'type' => 'section',
        'points' => 10,
        'order' => 1,
    ]);

    $unrelatedAssignment = Assignment::create([
        'title' => 'Unrelated HW',
        'term' => 'Prelim',
        'points_possible' => 20,
        'admin_id' => $admin->id,
        'workspace_id' => $section->workspace_id,
    ]);
    $unrelatedAssignment->sections()->attach($section->id);

    // 2. An online Exam that IS synced into the Grading Sheet.
    $syncedExam = Exam::factory()->create([
        'workspace_id' => $section->workspace_id,
        'section_id' => $section->id,
        'term' => 'Prelim',
        'title' => 'Synced Online Exam',
        'status' => 'published',
    ]);
    ExamPart::create([
        'exam_id' => $syncedExam->id,
        'title' => 'Part 1',
        'type' => 'section',
        'points' => 50,
        'order' => 1,
    ]);

    // 3. Publish a GradingSheet containing Assign1 (ActivityTask) + Synced Online Exam (exam source).
    $sheet = GradingSheet::factory()->create([
        'workspace_id' => $section->workspace_id,
        'admin_id' => $admin->id,
        'section_id' => $section->id,
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
        'term' => 'Prelim',
        'formula_spec' => [
            'components' => [
                ['key' => 'class_standing', 'label' => 'Class Standing', 'task_type' => 'Activity', 'weight_percent' => 60],
                ['key' => 'exam', 'label' => 'Major Exam', 'task_type' => 'Major Exam', 'weight_percent' => 40],
            ],
            'transmutation' => 'dccp_college',
            'rounding_mode' => 'half_up',
        ],
        'columns' => [
            [
                'key' => 'assign1',
                'title' => 'Assign1',
                'task_type' => 'Activity',
                'weight_group' => 'class_standing',
                'max_points' => 50,
                'activity_task_id' => null,
            ],
            [
                'key' => 'synced_exam',
                'title' => 'Synced Online Exam',
                'task_type' => 'Major Exam',
                'weight_group' => 'exam',
                'max_points' => 50,
                'source_type' => 'exam',
                'source_id' => $syncedExam->id,
                'activity_task_id' => null,
            ],
        ],
        'rows' => [
            [
                'row_id' => 'row-1',
                'raw_name' => 'Bazan, Ryza',
                'user_id' => $student->id,
                'scores' => ['assign1' => 45, 'synced_exam' => 48],
                'computed_grade' => 95,
            ],
        ],
    ]);

    app(GradingSheetPublisher::class)->publish($sheet, syncGrades: true, syncActivities: true);

    $response = $this->actingAs($student)->get('/activities');
    $response->assertSuccessful();

    $props = $response->original->getData()['page']['props'] ?? [];
    $titles = collect($props['activityScores'] ?? [])
        ->flatMap(fn (array $season) => $season['exams'] ?? [])
        ->pluck('title')
        ->all();

    expect($titles)->toContain('Assign1')
        ->toContain('Synced Online Exam')
        ->not->toContain('erty')
        ->not->toContain('Unrelated HW');
});

it('extracts and applies all 4 DepEd SHS track formulas on creation and allows switching tracks live in the editor', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create([
        'name' => 'Grade 12 - ICT A',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
    ]);
    $juan = User::factory()->create(['name' => 'Juan Dela Cruz']);
    $section->users()->attach($juan->id);

    $columns = [
        ['key' => 'ww_1', 'col_letter' => 'F', 'title' => 'WW 1', 'task_type' => 'Written Work', 'weight_group' => 'written_work', 'max_points' => 100],
        ['key' => 'pt_1', 'col_letter' => 'S', 'title' => 'PT 1', 'task_type' => 'Performance Task', 'weight_group' => 'performance_task', 'max_points' => 100],
        ['key' => 'qa_1', 'col_letter' => 'AF', 'title' => 'Quarterly Exam', 'task_type' => 'Quarterly Assessment', 'weight_group' => 'quarterly_assessment', 'max_points' => 100],
    ];
    $rawRow = [
        'row_id' => 'row-shs',
        'raw_name' => 'Dela Cruz, Juan',
        'user_id' => $juan->id,
        'scores' => ['ww_1' => 95, 'pt_1' => 60, 'qa_1' => 85],
    ];

    $expectedByTrack = [
        'tvl_sports_arts' => ['initial' => 72.0, 'grade' => 82],
        'core_subject' => ['initial' => 75.0, 'grade' => 84],
        'academic_track' => ['initial' => 76.25, 'grade' => 85],
        'work_immersion' => ['initial' => 78.5, 'grade' => 86],
    ];

    $engine = app(GradingFormulaEngine::class);
    foreach ($expectedByTrack as $trackKey => $expected) {
        $spec = GradingFormulaEngine::applyShsTrack([], $trackKey);
        $recalculated = $engine->recalculateRow($spec, $columns, $rawRow);
        expect($recalculated['initial_grade'])->toBe($expected['initial'])
            ->and($recalculated['computed_grade'])->toBe($expected['grade']);
    }

    // Build an SHS DepEd workbook and analyze with an explicit track override ('academic_track').
    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Q1');
    $sheet->fromArray([
        ['Department of Education'],
        ["Learners' Names", 'WW 1', 'PT 1', 'Quarterly Exam', 'Final Grade'],
        ['HPS', 100, 100, 100, 100],
        ['Dela Cruz, Juan', 95, 60, 85, 84],
    ]);

    $tmpPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'test_shs_tracks_'.uniqid().'.xlsx';
    (new Xlsx($spreadsheet))->save($tmpPath);
    $spreadsheet->disconnectWorksheets();

    try {
        $result = app(AiGradingSheetAnalyzer::class)->analyze(
            $tmpPath,
            $section,
            'First Semester - 1st Quarter Grade',
            'academic_track',
        );
    } finally {
        @unlink($tmpPath);
    }

    expect($result['formula_spec']['shs_track'] ?? null)->toBe('academic_track')
        ->and($result['rows'][0]['computed_grade'])->toBe(85);

    $gradingSheet = GradingSheet::factory()->create([
        'workspace_id' => $section->workspace_id,
        'admin_id' => $admin->id,
        'section_id' => $section->id,
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'term' => 'First Semester - 1st Quarter Grade',
        'formula_spec' => $result['formula_spec'],
        'columns' => $result['columns'],
        'rows' => $result['rows'],
    ]);

    // Switching the SHS track live in the editor updates weights, recalculates, and persists.
    Livewire::test(GradingSheetWorkspace::class)
        ->call('openSheet', $gradingSheet->id)
        ->assertSet('activeShsTrack', 'academic_track')
        ->call('applyShsTrack', 'work_immersion')
        ->assertSet('activeShsTrack', 'work_immersion')
        ->assertSet('rows.0.computed_grade', 86)
        ->call('saveDraft')
        ->assertNotified();

    $gradingSheet->refresh();
    expect($gradingSheet->formula_spec['shs_track'] ?? null)->toBe('work_immersion')
        ->and($gradingSheet->rows[0]['computed_grade'])->toBe(86);
});

it('scopes student account assignment strictly to the selected section and rematches students when changing section', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);

    $sectionAlpha = Section::factory()->create([
        'name' => 'Section Alpha',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);
    $sectionBeta = Section::factory()->create([
        'name' => 'Section Beta',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
        'workspace_id' => $sectionAlpha->workspace_id,
    ]);
    $sectionShs = Section::factory()->create([
        'name' => '12-ICT-A',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'workspace_id' => $sectionAlpha->workspace_id,
    ]);

    $studentAlpha = User::factory()->create(['name' => 'Juan Dela Cruz', 'email' => 'alpha@school.edu']);
    $studentBeta = User::factory()->create(['name' => 'Maria Santos', 'email' => 'beta@school.edu']);
    $studentShs = User::factory()->create(['name' => 'Pedro Reyes', 'email' => 'shs@school.edu']);

    $sectionAlpha->users()->attach($studentAlpha->id);
    $sectionBeta->users()->attach($studentBeta->id);
    $sectionShs->users()->attach($studentShs->id);

    $sheet = GradingSheet::factory()->create([
        'workspace_id' => $sectionAlpha->workspace_id,
        'admin_id' => $admin->id,
        'section_id' => $sectionAlpha->id,
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
        'term' => 'Prelim',
        'title' => 'Section Alpha — Prelim',
        'rows' => [
            [
                'row_id' => 'row-1',
                'raw_name' => 'Santos, Maria',
                'user_id' => null,
                'matched_name' => null,
                'match_confidence' => 0,
                'scores' => ['quiz_1' => 90],
                'computed_grade' => 90,
            ],
        ],
    ]);

    $component = Livewire::test(GradingSheetWorkspace::class)
        ->call('openSheet', $sheet->id);

    // While assigned to Section Alpha, only Student Alpha appears in roster options.
    $alphaRoster = $component->instance()->activeRosterOptions;
    expect($alphaRoster)->toHaveKey($studentAlpha->id)
        ->not->toHaveKey($studentBeta->id)
        ->not->toHaveKey($studentShs->id);

    // Switching section to Section Beta updates activeSectionId, scopes roster to Student Beta, and auto-matches Maria Santos.
    $component->call('changeActiveSection', $sectionBeta->id)
        ->assertSet('activeSectionId', $sectionBeta->id)
        ->assertSet('activeSectionName', 'Section Beta')
        ->assertSet('activeTitle', 'Section Beta — Prelim')
        ->assertSet('rows.0.user_id', $studentBeta->id)
        ->assertNotified();

    $betaRoster = $component->instance()->activeRosterOptions;
    expect($betaRoster)->toHaveKey($studentBeta->id)
        ->not->toHaveKey($studentAlpha->id)
        ->not->toHaveKey($studentShs->id);

    $sheet->refresh();
    expect($sheet->section_id)->toBe($sectionBeta->id);
});

it('normalizes SHS quarter terms for Activity Record scoping, platform score sync, and stale score cleanup', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);
    $section = Section::factory()->create([
        'name' => '12-ICT-A',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'activity_record_enabled' => true,
        'activity_record_terms' => ['First Semester - 1st Quarter'],
    ]);
    $student = User::factory()->create(['name' => 'Collin Abaya']);
    if ($section->workspace_id) {
        $student->workspaces()->syncWithoutDetaching([$section->workspace_id => ['role' => 'student']]);
    }
    $section->users()->attach($student->id);

    // 1. Un-synced SHS Exam, Assignment, and pre-existing ActivityTask with "First Semester - 1st Quarter"
    $unrelatedExam = Exam::factory()->create([
        'workspace_id' => $section->workspace_id,
        'section_id' => $section->id,
        'term' => 'First Semester - 1st Quarter',
        'title' => 'Unrelated SHS Quiz',
        'status' => 'published',
    ]);
    ExamPart::create([
        'exam_id' => $unrelatedExam->id,
        'title' => 'Part 1',
        'type' => 'section',
        'points' => 20,
        'order' => 1,
    ]);

    $unrelatedAssignment = Assignment::create([
        'title' => 'Unrelated SHS Assignment',
        'term' => 'First Semester - 1st Quarter',
        'points_possible' => 30,
        'admin_id' => $admin->id,
        'workspace_id' => $section->workspace_id,
    ]);
    $unrelatedAssignment->sections()->attach($section->id);

    ActivityTask::create([
        'workspace_id' => $section->workspace_id,
        'admin_id' => $admin->id,
        'section_id' => $section->id,
        'term' => 'First Semester - 1st Quarter',
        'title' => 'Old Manual PT',
        'task_type' => 'Performance Task',
        'max_points' => 50,
    ]);

    // 2. Synced SHS online Exam in "First Semester - 1st Quarter"
    $syncedExam = Exam::factory()->create([
        'workspace_id' => $section->workspace_id,
        'section_id' => $section->id,
        'term' => 'First Semester - 1st Quarter',
        'title' => 'Q1 Online Exam',
        'status' => 'published',
    ]);
    $syncedPart = ExamPart::create([
        'exam_id' => $syncedExam->id,
        'title' => 'Part 1',
        'type' => 'section',
        'points' => 50,
        'order' => 1,
    ]);
    ExamSubmission::create([
        'user_id' => $student->id,
        'exam_id' => $syncedExam->id,
        'exam_part_id' => $syncedPart->id,
        'answers' => [],
        'status' => 'graded',
        'score' => 42,
    ]);

    $shsSpec = GradingFormulaEngine::applyShsTrack([], 'tvl_sports_arts');

    // Verify PlatformScoreSyncService finds "First Semester - 1st Quarter" items when sheet term is "... Grade"
    $probeSheet = GradingSheet::factory()->make([
        'workspace_id' => $section->workspace_id,
        'admin_id' => $admin->id,
        'section_id' => $section->id,
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'term' => 'First Semester - 1st Quarter Grade',
    ]);
    $syncResult = app(PlatformScoreSyncService::class)->syncIntoSheet($probeSheet, $shsSpec, [], []);
    expect($syncResult['exams_synced'])->toBe(2)
        ->and($syncResult['assignments_synced'])->toBe(1)
        ->and($syncResult['tasks_synced'])->toBe(1);

    // 3. Publish the main SHS GradingSheet (term = "... Grade") containing WW1, PT1, QA, and synced Q1 Online Exam
    $sheet = GradingSheet::factory()->create([
        'workspace_id' => $section->workspace_id,
        'admin_id' => $admin->id,
        'section_id' => $section->id,
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
        'term' => 'First Semester - 1st Quarter Grade',
        'formula_spec' => $shsSpec,
        'columns' => [
            [
                'key' => 'ww_1',
                'title' => 'Written Work 1',
                'task_type' => 'Written Work',
                'weight_group' => 'written_work',
                'max_points' => 20,
                'activity_task_id' => null,
            ],
            [
                'key' => 'pt_1',
                'title' => 'Performance Task 1',
                'task_type' => 'Performance Task',
                'weight_group' => 'performance_task',
                'max_points' => 50,
                'activity_task_id' => null,
            ],
            [
                'key' => 'qa_1',
                'title' => 'Quarterly Assessment',
                'task_type' => 'Quarterly Assessment',
                'weight_group' => 'quarterly_assessment',
                'max_points' => 50,
                'activity_task_id' => null,
            ],
            [
                'key' => 'synced_qa',
                'title' => 'Q1 Online Exam',
                'task_type' => 'Quarterly Assessment',
                'weight_group' => 'quarterly_assessment',
                'max_points' => 50,
                'source_type' => 'exam',
                'source_id' => $syncedExam->id,
                'activity_task_id' => null,
            ],
        ],
        'rows' => [
            [
                'row_id' => 'row-1',
                'raw_name' => 'Abaya, Collin',
                'user_id' => $student->id,
                'scores' => [
                    'ww_1' => 15,
                    'pt_1' => 45,
                    'qa_1' => 37,
                    'synced_qa' => 42,
                ],
                'computed_grade' => null,
            ],
        ],
    ]);

    app(GradingSheetPublisher::class)->publish($sheet, syncGrades: true, syncActivities: true);

    expect(Grade::query()->where('user_id', $student->id)->where('section_id', $section->id)->value('period'))
        ->toBe('First Semester - 1st Quarter Grade');

    $syncedTaskTerms = ActivityTask::query()
        ->where('section_id', $section->id)
        ->whereIn('title', ['Written Work 1', 'Performance Task 1', 'Quarterly Assessment'])
        ->pluck('term')
        ->unique()
        ->values()
        ->all();
    expect($syncedTaskTerms)->toBe(['First Semester - 1st Quarter']);

    $response = $this->actingAs($student)->get('/activities');
    $response->assertSuccessful();

    $props = $response->original->getData()['page']['props'] ?? [];
    $items = collect($props['activityScores'] ?? [])
        ->flatMap(fn (array $season) => $season['exams'] ?? [])
        ->values();

    expect($items->pluck('title')->all())->toBe([
        'Written Work 1',
        'Performance Task 1',
        'Quarterly Assessment',
        'Q1 Online Exam',
    ])
        ->and($items->pluck('term')->unique()->values()->all())->toBe(['First Semester - 1st Quarter'])
        ->and($items->firstWhere('title', 'Written Work 1')['activity_type'])->toBe('Written Work')
        ->and($items->firstWhere('title', 'Performance Task 1')['activity_type'])->toBe('Performance Task')
        ->and($items->firstWhere('title', 'Quarterly Assessment')['activity_type'])->toBe('Quarterly Assessment')
        ->and($items->firstWhere('title', 'Q1 Online Exam')['activity_type'])->toBe('Quarterly Assessment')
        ->and($items->pluck('title')->all())->not->toContain('Unrelated SHS Quiz')
        ->and($items->pluck('title')->all())->not->toContain('Unrelated SHS Assignment')
        ->and($items->pluck('title')->all())->not->toContain('Old Manual PT');

    // Clearing Written Work 1 and re-publishing removes the stale ActivityTaskScore row.
    $this->actingAs($admin);
    $sheet->refresh();
    $updatedRows = $sheet->rows;
    $updatedRows[0]['scores']['ww_1'] = null;
    $sheet->update(['rows' => $updatedRows]);

    app(GradingSheetPublisher::class)->publish($sheet->fresh(), syncGrades: true, syncActivities: true);

    $wwTaskId = (int) ($sheet->fresh()->columns[0]['activity_task_id'] ?? 0);
    expect(ActivityTaskScore::query()->where('activity_task_id', $wwTaskId)->where('user_id', $student->id)->exists())->toBeFalse();

    $afterClearResponse = $this->actingAs($student)->get('/activities');
    $afterClearResponse->assertSuccessful();
    $afterClearItems = collect($afterClearResponse->original->getData()['page']['props']['activityScores'] ?? [])
        ->flatMap(fn (array $season) => $season['exams'] ?? []);
    expect($afterClearItems->firstWhere('title', 'Written Work 1')['score'])->toBeNull();
});

it('preserves a names-only uploaded Excel template and fills newly added columns, scores, and grades on export', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create([
        'name' => 'BSIT 4A',
        'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
    ]);
    $juan = User::factory()->create(['name' => 'Juan Dela Cruz']);
    $maria = User::factory()->create(['name' => 'Maria Santos']);
    $section->users()->attach([$juan->id, $maria->id]);

    $spreadsheet = new Spreadsheet;
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->setTitle('Roster');
    $sheet->fromArray([
        ['Custom Class Roster 2026'],
        [],
        ['#', 'Student Name'],
        [1, 'Dela Cruz, Juan'],
        [2, 'Santos, Maria'],
    ]);

    $relPath = 'grading-sheets/test_names_only_'.uniqid().'.xlsx';
    $absPath = storage_path('app/private/'.$relPath);
    if (! is_dir(dirname($absPath))) {
        mkdir(dirname($absPath), 0777, true);
    }
    (new Xlsx($spreadsheet))->save($absPath);
    $spreadsheet->disconnectWorksheets();

    $exportedPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'exported_names_only_'.uniqid().'.xlsx';

    try {
        $analyzed = app(AiGradingSheetAnalyzer::class)->analyze($absPath, $section, 'Prelim');

        expect($analyzed['columns'])->toHaveCount(0)
            ->and($analyzed['rows'])->toHaveCount(2)
            ->and($analyzed['rows'][0]['source_row'])->toBe(4)
            ->and($analyzed['rows'][1]['source_row'])->toBe(5)
            ->and($analyzed['formula_spec']['source_layout']['layout_type'] ?? null)->toBe('generic');

        $gradingSheet = GradingSheet::factory()->create([
            'workspace_id' => $section->workspace_id,
            'admin_id' => $admin->id,
            'section_id' => $section->id,
            'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
            'term' => 'Prelim',
            'title' => 'BSIT 4A — Prelim',
            'source_filename' => 'names-only-roster.xlsx',
            'source_path' => $relPath,
            'formula_spec' => $analyzed['formula_spec'],
            'columns' => $analyzed['columns'],
            'rows' => $analyzed['rows'],
        ]);

        // Teacher adds Quiz 1 (50) and Exam (100), enters scores, and saves in Livewire.
        $component = Livewire::test(GradingSheetWorkspace::class)
            ->call('openSheet', $gradingSheet->id)
            ->set('newColTitle', 'Quiz 1')
            ->set('newColTaskType', 'Activity')
            ->set('newColWeightGroup', 'written_work')
            ->set('newColMaxPoints', 50)
            ->call('addColumn')
            ->set('newColTitle', 'Exam')
            ->set('newColTaskType', 'Major Exam')
            ->set('newColWeightGroup', 'quarterly_assessment')
            ->set('newColMaxPoints', 100)
            ->call('addColumn')
            ->assertCount('columns', 2);

        $quizKey = $component->get('columns.0.key');
        $examKey = $component->get('columns.1.key');

        $component
            ->set("rows.0.scores.{$quizKey}", 45)
            ->set("rows.0.scores.{$examKey}", 90)
            ->set("rows.1.scores.{$quizKey}", 50)
            ->set("rows.1.scores.{$examKey}", 95)
            ->call('saveDraft')
            ->assertNotified()
            ->call('exportExcel')
            ->assertFileDownloaded();

        $gradingSheet->refresh();

        $exportedSpreadsheet = app(GradingSheetExporter::class)->buildSpreadsheet(
            $gradingSheet->load('section'),
            $gradingSheet->title,
            $gradingSheet->formula_spec,
            $gradingSheet->columns,
            $gradingSheet->rows,
        );
        $writer = new Xlsx($exportedSpreadsheet);
        $writer->setPreCalculateFormulas(false);
        $writer->save($exportedPath);
        $exportedSpreadsheet->disconnectWorksheets();

        $reloaded = IOFactory::load($exportedPath);
        $ws = $reloaded->getSheetByName('Roster');

        expect($ws)->not->toBeNull()
            ->and($ws->getCell('A1')->getValue())->toBe('Custom Class Roster 2026')
            ->and($ws->getCell('B3')->getValue())->toBe('Student Name')
            ->and($ws->getCell('C3')->getValue())->toBe('Quiz 1')
            ->and($ws->getCell('D3')->getValue())->toBe('Exam')
            ->and($ws->getCell('E3')->getValue())->toBe('Final Grade')
            ->and($ws->getCell('B4')->getValue())->toBe('Dela Cruz, Juan')
            ->and($ws->getCell('C4')->getValue())->toEqual(45.0)
            ->and($ws->getCell('D4')->getValue())->toEqual(90.0)
            ->and($ws->getCell('E4')->getValue())->toEqual((float) $gradingSheet->rows[0]['computed_grade'])
            ->and($ws->getCell('B5')->getValue())->toBe('Santos, Maria')
            ->and($ws->getCell('C5')->getValue())->toEqual(50.0)
            ->and($ws->getCell('D5')->getValue())->toEqual(95.0)
            ->and($ws->getCell('E5')->getValue())->toEqual((float) $gradingSheet->rows[1]['computed_grade']);

        $reloaded->disconnectWorksheets();
    } finally {
        @unlink($absPath);
        @unlink($exportedPath);
    }
});

it('preserves multi-tab DepEd SHS workbooks and native formulas when inputting scores, adding columns, and switching tracks before export', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);

    $section = Section::factory()->create([
        'name' => '12-ICT-A',
        'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
    ]);
    $collin = User::factory()->create(['name' => 'Collin Abaya']);
    $raeganne = User::factory()->create(['name' => 'Raeganne Amistad']);
    $section->users()->attach([$collin->id, $raeganne->id]);

    $spreadsheet = new Spreadsheet;

    $inputSheet = $spreadsheet->getActiveSheet();
    $inputSheet->setTitle('INPUT DATA');
    $inputSheet->setCellValue('AE8', 'TVL/ Sports/ Arts and Design Track');
    $inputSheet->setCellValue('B13', 'Abaya, Collin');
    $inputSheet->setCellValue('B14', 'Amistad, Raeganne');

    $q1Sheet = $spreadsheet->createSheet();
    $q1Sheet->setTitle('1ST');
    $q1Sheet->setCellValue('B9', "Learners' Names");
    $q1Sheet->setCellValue('F9', 'WRITTEN WORK');
    $q1Sheet->setCellValue('S9', 'PERFORMANCE TASKS');
    $q1Sheet->setCellValue('AF9', 'QUARTERLY ASSESSMENT');
    $q1Sheet->setCellValue('F10', '1');
    $q1Sheet->setCellValue('G10', '2');
    $q1Sheet->setCellValue('S10', '1');
    $q1Sheet->setCellValue('B11', 'HIGHEST POSSIBLE SCORE');
    $q1Sheet->setCellValue('F11', 20);
    $q1Sheet->setCellValue('R11', 0.20);
    $q1Sheet->setCellValue('S11', 50);
    $q1Sheet->setCellValue('AE11', 0.60);
    $q1Sheet->setCellValue('AF11', 50);
    $q1Sheet->setCellValue('AH11', 0.20);

    $q1Sheet->setCellValue('B13', "='INPUT DATA'!B13");
    $q1Sheet->setCellValue('P13', '=SUM(F13:O13)');
    $q1Sheet->setCellValue('AJ13', '=IF(AI13>=60,75,60)');
    $q1Sheet->setCellValue('B14', "='INPUT DATA'!B14");

    $relPath = 'grading-sheets/test_deped_export_'.uniqid().'.xlsx';
    $absPath = storage_path('app/private/'.$relPath);
    if (! is_dir(dirname($absPath))) {
        mkdir(dirname($absPath), 0777, true);
    }
    (new Xlsx($spreadsheet))->save($absPath);
    $spreadsheet->disconnectWorksheets();

    $exportedPath = sys_get_temp_dir().DIRECTORY_SEPARATOR.'exported_deped_'.uniqid().'.xlsx';

    try {
        $analyzed = app(AiGradingSheetAnalyzer::class)->analyze($absPath, $section, 'First Semester - 1st Quarter Grade');

        $gradingSheet = GradingSheet::factory()->create([
            'workspace_id' => $section->workspace_id,
            'admin_id' => $admin->id,
            'section_id' => $section->id,
            'school_level' => Section::SCHOOL_LEVEL_SENIOR_HIGH,
            'term' => 'First Semester - 1st Quarter Grade',
            'title' => '12-ICT-A — First Semester - 1st Quarter Grade',
            'source_filename' => '12-ICT-A.xlsx',
            'source_path' => $relPath,
            'formula_spec' => $analyzed['formula_spec'],
            'columns' => $analyzed['columns'],
            'rows' => $analyzed['rows'],
        ]);

        // Add Written Work 2 (col G), switch track to Academic Track, fill scores for both students.
        $component = Livewire::test(GradingSheetWorkspace::class)
            ->call('openSheet', $gradingSheet->id)
            ->set('newColTitle', 'Written Work 2')
            ->set('newColTaskType', 'Written Work')
            ->set('newColWeightGroup', 'written_work')
            ->set('newColMaxPoints', 25)
            ->call('addColumn')
            ->call('applyShsTrack', 'academic_track')
            ->assertSet('activeShsTrack', 'academic_track')
            ->assertCount('columns', 4);

        $ww2Key = $component->get('columns.3.key');

        $component
            ->set('rows.0.scores.written_work_1', 18)
            ->set("rows.0.scores.{$ww2Key}", 22)
            ->set('rows.0.scores.performance_task_1', 45)
            ->set('rows.0.scores.quarterly_assessment', 40)
            ->set('rows.1.scores.written_work_1', 15)
            ->set("rows.1.scores.{$ww2Key}", 20)
            ->set('rows.1.scores.performance_task_1', 42)
            ->set('rows.1.scores.quarterly_assessment', 38)
            ->call('saveDraft')
            ->assertNotified();

        $gradingSheet->refresh();

        $exportedSpreadsheet = app(GradingSheetExporter::class)->buildSpreadsheet(
            $gradingSheet->load('section'),
            $gradingSheet->title,
            $gradingSheet->formula_spec,
            $gradingSheet->columns,
            $gradingSheet->rows,
        );
        $writer = new Xlsx($exportedSpreadsheet);
        $writer->setPreCalculateFormulas(false);
        $writer->save($exportedPath);
        $exportedSpreadsheet->disconnectWorksheets();

        $reloaded = IOFactory::load($exportedPath);
        $reloadedInput = $reloaded->getSheetByName('INPUT DATA');
        $reloadedFirst = $reloaded->getSheetByName('1ST');

        expect($reloaded->getSheetNames())->toBe(['INPUT DATA', '1ST'])
            ->and($reloadedInput)->not->toBeNull()
            ->and($reloadedInput->getCell('AE8')->getValue())->toBe('Academic Track (except Immersion)')
            ->and($reloadedFirst)->not->toBeNull()
            ->and($reloadedFirst->getCell('G11')->getValue())->toEqual(25.0)
            ->and($reloadedFirst->getCell('F13')->getValue())->toEqual(18.0)
            ->and($reloadedFirst->getCell('G13')->getValue())->toEqual(22.0)
            ->and($reloadedFirst->getCell('S13')->getValue())->toEqual(45.0)
            ->and($reloadedFirst->getCell('AF13')->getValue())->toEqual(40.0)
            ->and($reloadedFirst->getCell('F14')->getValue())->toEqual(15.0)
            ->and($reloadedFirst->getCell('G14')->getValue())->toEqual(20.0)
            ->and($reloadedFirst->getCell('B13')->isFormula())->toBeTrue()
            ->and($reloadedFirst->getCell('P13')->isFormula())->toBeTrue()
            ->and($reloadedFirst->getCell('P13')->getValue())->toBe('=SUM(F13:O13)')
            ->and($reloadedFirst->getCell('AJ13')->isFormula())->toBeTrue()
            ->and($reloadedFirst->getCell('AJ13')->getValue())->toBe('=IF(AI13>=60,75,60)');

        $reloaded->disconnectWorksheets();
    } finally {
        @unlink($absPath);
        @unlink($exportedPath);
    }
});
