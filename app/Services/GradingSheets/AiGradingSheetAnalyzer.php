<?php

namespace App\Services\GradingSheets;

use App\Models\Section;
use App\Models\Setting;
use App\Services\AiProviderConfigurator;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

use function Laravel\Ai\agent;

class AiGradingSheetAnalyzer
{
    public function __construct(
        private readonly ExcelWorkbookReader $reader,
        private readonly StudentRosterMatcher $matcher,
        private readonly GradingFormulaEngine $engine,
    ) {}

    /**
     * Parse an uploaded Excel grading sheet, translate formulas with the configured AI
     * (falling back cleanly to deterministic heuristics), match students, and compute grades.
     *
     * @return array{
     *     formula_spec: array<string, mixed>,
     *     columns: list<array<string, mixed>>,
     *     rows: list<array<string, mixed>>,
     *     ai_summary: string,
     *     analyzed_with_ai: bool,
     *     sheet_name: string,
     * }
     */
    public function analyze(string $absolutePath, Section $section, string $term, ?string $shsTrackOverride = null): array
    {
        $workbook = $this->reader->read($absolutePath);
        $sheets = $workbook['sheets'] ?? [];

        if ($sheets === []) {
            throw new \RuntimeException('The uploaded workbook does not contain any readable rows.');
        }

        $aiResult = $this->analyzeWithConfiguredAi($sheets, $section, $term);
        $analyzedWithAi = $aiResult !== null;
        $blueprint = $aiResult ?? $this->analyzeHeuristically($sheets, $section, $term);

        $selectedSheetName = mb_strtolower(trim((string) ($blueprint['selected_sheet'] ?? '')));
        if ($selectedSheetName === 'ffg' || str_contains($selectedSheetName, 'final grade report') || str_contains($selectedSheetName, 'final final grade')) {
            $blueprint = $this->analyzeHeuristically($sheets, $section, $term);
        }

        $selectedSheet = collect($sheets)->firstWhere('name', $blueprint['selected_sheet'] ?? '') ?? $sheets[0];

        $extracted = $this->extractColumnsAndRows($selectedSheet, $blueprint, $section, $sheets);
        $formulaSpec = $extracted['formula_spec'];
        $aiSummary = $blueprint['plain_english_summary'] ?? $this->defaultSummary($formulaSpec);

        if ($section->school_level === Section::SCHOOL_LEVEL_SENIOR_HIGH) {
            if ($shsTrackOverride !== null && isset(GradingFormulaEngine::SHS_TRACKS[$shsTrackOverride])) {
                $formulaSpec = GradingFormulaEngine::applyShsTrack($formulaSpec, $shsTrackOverride);
                $aiSummary = GradingFormulaEngine::shsTrackSummary($shsTrackOverride);
            } elseif (empty($formulaSpec['shs_track'])) {
                $detectedTrack = $this->detectDepEdTrackFromWorkbook($sheets, $formulaSpec['components'] ?? []);
                if ($detectedTrack !== null) {
                    $formulaSpec['shs_track'] = $detectedTrack;
                }
            }
        }

        $matchedRows = $this->matcher->matchRows($section, $extracted['rows']);
        $computedRows = $this->engine->recalculateRows(
            $formulaSpec,
            $extracted['columns'],
            $matchedRows,
        );

        return [
            'formula_spec' => $formulaSpec,
            'columns' => $extracted['columns'],
            'rows' => $computedRows,
            'ai_summary' => $aiSummary,
            'analyzed_with_ai' => $analyzedWithAi,
            'sheet_name' => $selectedSheet['name'],
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $sheets
     * @return array<string, mixed>|null
     */
    protected function analyzeWithConfiguredAi(array $sheets, Section $section, string $term): ?array
    {
        $provider = (string) Setting::get('ai_provider', '');
        if ($provider === '' || $provider === 'none') {
            return null;
        }

        $snapshot = [
            'school_level' => $section->school_level,
            'section_name' => $section->name,
            'term' => $term,
            'sheets' => array_map(function (array $sheet): array {
                $sampleRows = array_slice($sheet['rows'], 0, 25);

                return [
                    'name' => $sheet['name'],
                    'sample_rows' => array_map(function (array $row, int $idx): array {
                        $sanitizedCells = [];
                        foreach ($row['cells'] as $col => $cell) {
                            $val = $cell['raw'];
                            // Anonymize likely student names after row 12 before sending to external AI.
                            if ($idx >= 12 && ! $cell['is_formula'] && is_string($val) && ! is_numeric($val)) {
                                $val = 'Student '.$idx;
                            }
                            $sanitizedCells[$col] = [
                                'raw' => $val,
                                'value' => is_numeric($cell['value']) ? (float) $cell['value'] : null,
                                'is_formula' => $cell['is_formula'],
                            ];
                        }

                        return ['row' => $row['row'], 'cells' => $sanitizedCells];
                    }, $sampleRows, array_keys($sampleRows)),
                ];
            }, array_slice(array_values(array_filter($sheets, fn (array $s): bool => ! $this->isSummaryFfgTab((string) ($s['name'] ?? '')))), 0, 5)),
        ];

        $instructions = <<<'PROMPT'
You are an expert Philippine academic grading-sheet analyzer (College and Senior High School).
Given an Excel workbook snapshot containing headers, max scores, and raw Excel formulas, return ONLY a valid JSON object (no markdown fences) with this exact shape:
{
  "selected_sheet": "string (exact sheet name)",
  "header_row": 1,
  "max_score_row": 2 or null,
  "data_start_row": 3,
  "student_name_col": "A",
  "student_id_col": "B" or null,
  "final_grade_col": "H" or null,
  "transmutation": "none" or "deped_shs",
  "rounding_mode": "half_up",
  "components": [
    {"key": "written_work", "label": "Written Work", "task_type": "Written Work", "weight_percent": 25},
    {"key": "performance_task", "label": "Performance Task", "task_type": "Performance Task", "weight_percent": 50},
    {"key": "quarterly_assessment", "label": "Quarterly Assessment", "task_type": "Quarterly Assessment", "weight_percent": 25}
  ],
  "columns": [
    {"col_letter": "C", "title": "Quiz 1", "task_type": "Written Work", "weight_group": "written_work", "max_points": 20}
  ],
  "plain_english_summary": "1-2 sentence explanation of the detected grading formula and weights."
}
Rules:
- Exclude summary/total/average/final columns from `columns`; put only individual gradable activities, quizzes, written works, performance tasks, labs, and exams in `columns`.
- Exclude attendance columns such as "Present", "Absent", "No. of Days", or "Attendance" from `columns`.
- Never select a summary FFG tab (like "FFG" or "Final Grade Report"); select the period tab matching `term` (e.g. PRELIM, MIDTERM, FINAL).
- Infer weights from Excel formulas (e.g., *0.25, *0.40, *0.50). If Senior High School uses DepEd transmutation or VLOOKUP transmutation, set transmutation to "deped_shs".
- Always set rounding_mode to "half_up".
PROMPT;

        try {
            if (class_exists(AiProviderConfigurator::class)) {
                app(AiProviderConfigurator::class)->configure();
            }

            $response = agent(instructions: $instructions)->prompt(
                json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            );

            $text = trim((string) $response);
            $text = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text) ?? $text;
            $decoded = json_decode($text, true);

            if (! is_array($decoded) || empty($decoded['columns']) || ! is_array($decoded['columns'])) {
                return null;
            }

            return $decoded;
        } catch (\Throwable $e) {
            Log::info('AI grading sheet analyzer fell back to heuristic parser.', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }
    }

    /**
     * Deterministic fallback parser when AI is unavailable or unconfigured.
     *
     * @param  list<array<string, mixed>>  $sheets
     * @return array<string, mixed>
     */
    private function analyzeHeuristically(array $sheets, Section $section, string $term = ''): array
    {
        $sheet = $this->selectBestSheet($sheets, $term);

        if ($deped = $this->detectDepEdShsLayout($sheet)) {
            return $deped;
        }

        if ($dccp = $this->detectDccpCollegeLayout($sheet)) {
            return $dccp;
        }

        $rows = $sheet['rows'];
        $headerIndex = $this->detectHeaderRowIndex($rows);
        $headerRowObj = $rows[$headerIndex] ?? ['row' => 1, 'cells' => []];
        $headerRowNum = (int) $headerRowObj['row'];

        // Detect optional max-score row right below the header (e.g. "HPS", "Max", "Highest Possible Score", or numeric row).
        $maxScoreRowNum = null;
        $maxScoreCells = [];
        $dataStartRow = $headerRowNum + 1;

        if (isset($rows[$headerIndex + 1])) {
            $next = $rows[$headerIndex + 1];
            $nextJoined = mb_strtolower(implode(' ', array_map(
                fn (array $c): string => trim((string) ($c['raw'] ?? '')),
                $next['cells'],
            )));
            if (
                str_contains($nextJoined, 'hps')
                || str_contains($nextJoined, 'max')
                || str_contains($nextJoined, 'highest')
                || str_contains($nextJoined, 'total points')
                || str_contains($nextJoined, 'possible score')
            ) {
                $maxScoreRowNum = (int) $next['row'];
                $maxScoreCells = $next['cells'];
                $dataStartRow = $maxScoreRowNum + 1;
            }
        }

        $studentNameCol = null;
        $firstNameCol = null;
        $lastNameCol = null;
        $studentIdCol = null;
        $finalGradeCol = null;
        $columns = [];

        foreach ($headerRowObj['cells'] as $colLetter => $cell) {
            $label = trim((string) $cell['raw']);
            $lower = mb_strtolower($label);

            if ($lower === '' || $lower === '#' || $lower === 'no' || $lower === 'no.' || $this->isAttendanceHeader($lower)) {
                continue;
            }

            if ($lower === 'first name' || $lower === 'firstname' || $lower === 'given name') {
                $firstNameCol = $colLetter;

                continue;
            }

            if ($lower === 'last name' || $lower === 'lastname' || $lower === 'surname') {
                $lastNameCol = $colLetter;

                continue;
            }

            if (
                str_contains($lower, 'learner')
                || str_contains($lower, 'student name')
                || str_contains($lower, 'full name')
                || $lower === 'name'
                || $lower === 'names'
                || $lower === 'student'
            ) {
                $studentNameCol = $colLetter;

                continue;
            }

            if (str_contains($lower, 'email') || str_contains($lower, 'student id') || $lower === 'id' || $lower === 'lrn') {
                $studentIdCol = $colLetter;

                continue;
            }

            if (
                $this->isSummaryGradeHeader($lower)
                || str_contains($lower, 'total')
                || str_contains($lower, 'remarks')
                || $lower === 'ps'
                || $lower === 'ws'
            ) {
                if ($this->isSummaryGradeHeader($lower)) {
                    $finalGradeCol = $colLetter;
                }

                continue;
            }

            [$taskType, $weightGroup] = $this->classifyColumn($label, $section->school_level);
            $maxPoints = isset($maxScoreCells[$colLetter]['value']) && is_numeric($maxScoreCells[$colLetter]['value'])
                ? (float) $maxScoreCells[$colLetter]['value']
                : $this->inferMaxPointsFromHeader($label);

            $columns[] = [
                'col_letter' => $colLetter,
                'title' => $label,
                'task_type' => $taskType,
                'weight_group' => $weightGroup,
                'max_points' => $maxPoints > 0 ? $maxPoints : 100.0,
            ];
        }

        // If no explicit name header was found, detect the leftmost text-heavy column in data rows.
        if ($studentNameCol === null && $firstNameCol === null && $lastNameCol === null) {
            $studentNameCol = $this->detectNameColumnFromData($rows, $dataStartRow);
        }

        $isShs = $section->school_level === Section::SCHOOL_LEVEL_SENIOR_HIGH;
        $components = $this->inferComponentsFromFormulas($rows, $columns, $isShs);

        return [
            'selected_sheet' => $sheet['name'],
            'layout_type' => 'generic',
            'header_row' => $headerRowNum,
            'max_score_row' => $maxScoreRowNum,
            'data_start_row' => $dataStartRow,
            'student_name_col' => $studentNameCol ?? 'A',
            'first_name_col' => $firstNameCol,
            'last_name_col' => $lastNameCol,
            'student_id_col' => $studentIdCol,
            'final_grade_col' => $finalGradeCol,
            'transmutation' => $isShs ? 'deped_shs' : 'none',
            'rounding_mode' => 'half_up',
            'components' => $components,
            'columns' => $columns,
            'plain_english_summary' => null,
        ];
    }

    /** @param list<array<string, mixed>> $rows */
    private function detectHeaderRowIndex(array $rows): int
    {
        $bestIndex = 0;
        $bestScore = -1;
        $limit = min(count($rows), 25);

        for ($i = 0; $i < $limit; $i++) {
            $cells = $rows[$i]['cells'] ?? [];
            $score = 0;

            foreach ($cells as $cell) {
                $text = mb_strtolower(trim((string) ($cell['raw'] ?? '')));
                if ($text === '' || is_numeric($text)) {
                    continue;
                }

                if (str_contains($text, 'learner') || str_contains($text, 'student') || $text === 'name' || $text === 'names' || $text === 'first name' || $text === 'last name') {
                    $score += 6;
                }
                if (str_contains($text, 'quiz') || str_contains($text, 'activity') || str_contains($text, 'written') || str_contains($text, 'performance') || str_contains($text, 'exam') || str_contains($text, 'pt') || str_contains($text, 'ww')) {
                    $score += 3;
                }
                if (str_contains($text, 'final') || str_contains($text, 'grade') || str_contains($text, 'total')) {
                    $score += 2;
                }
            }

            if ($score > $bestScore) {
                $bestScore = $score;
                $bestIndex = $i;
            }
        }

        return $bestIndex;
    }

    /** @param list<array<string, mixed>> $rows */
    private function detectNameColumnFromData(array $rows, int $dataStartRow): string
    {
        $textCounts = [];

        foreach ($rows as $rowObj) {
            if ((int) $rowObj['row'] < $dataStartRow) {
                continue;
            }

            foreach ($rowObj['cells'] as $colLetter => $cell) {
                $val = trim((string) ($cell['value'] ?? $cell['raw'] ?? ''));
                if ($val !== '' && ! is_numeric($val) && preg_match('/\p{L}{2,}/u', $val)) {
                    $textCounts[$colLetter] = ($textCounts[$colLetter] ?? 0) + 1;
                }
            }
        }

        if ($textCounts === []) {
            return 'A';
        }

        arsort($textCounts);

        return (string) array_key_first($textCounts);
    }

    /**
     * Pick the worksheet tab that best matches the chosen term, skipping helper/input tabs.
     *
     * @param  list<array<string, mixed>>  $sheets
     * @return array<string, mixed>
     */
    private function selectBestSheet(array $sheets, string $term): array
    {
        $lowerTerm = mb_strtolower($term);

        $candidates = array_values(array_filter($sheets, function (array $s): bool {
            $name = mb_strtolower(trim((string) ($s['name'] ?? '')));

            return ! $this->isSummaryFfgTab($name)
                && ! str_contains($name, 'helper')
                && ! str_contains($name, 'input data')
                && ! str_contains($name, 'final semestral');
        }));

        if ($candidates === []) {
            $candidates = $sheets;
        }

        $termMatchers = [
            'prelim' => ['prelim'],
            'midterm' => ['midterm', 'mid'],
            'final' => ['final', 'tfg'],
            '1st quarter' => ['1st', 'q1', 'quarter 1', 'first'],
            '2nd quarter' => ['2nd', 'q2', 'quarter 2', 'second'],
            '3rd quarter' => ['3rd', 'q3', 'quarter 3', 'third'],
            '4th quarter' => ['4th', 'q4', 'quarter 4', 'fourth'],
        ];

        foreach ($termMatchers as $needle => $tabNeedles) {
            if (! str_contains($lowerTerm, $needle)) {
                continue;
            }

            foreach ($candidates as $candidate) {
                $tabName = mb_strtolower(trim((string) ($candidate['name'] ?? '')));
                foreach ($tabNeedles as $tabNeedle) {
                    if ($tabName === $tabNeedle) {
                        return $candidate;
                    }
                }
            }

            foreach ($candidates as $candidate) {
                $tabName = mb_strtolower(trim((string) ($candidate['name'] ?? '')));
                foreach ($tabNeedles as $tabNeedle) {
                    if (str_contains($tabName, $tabNeedle)) {
                        return $candidate;
                    }
                }
            }
        }

        return $candidates[0];
    }

    private function isSummaryFfgTab(string $sheetName): bool
    {
        $name = mb_strtolower(trim($sheetName));

        return $name === 'ffg'
            || str_contains($name, 'final grade report')
            || str_contains($name, 'final final grade');
    }

    private function isAttendanceHeader(string $lowerHeader): bool
    {
        return $lowerHeader === 'present'
            || $lowerHeader === 'absent'
            || str_contains($lowerHeader, 'no. of days')
            || str_contains($lowerHeader, 'days present')
            || str_contains($lowerHeader, 'days absent')
            || str_contains($lowerHeader, 'attendance');
    }

    private function isSummaryGradeHeader(string $lowerHeader): bool
    {
        if (
            str_contains($lowerHeader, 'exam')
            || str_contains($lowerHeader, 'quiz')
            || str_contains($lowerHeader, 'project')
            || str_contains($lowerHeader, 'task')
            || str_contains($lowerHeader, 'activity')
        ) {
            return false;
        }

        return str_contains($lowerHeader, '_grd')
            || str_contains($lowerHeader, 'final')
            || str_contains($lowerHeader, 'grade')
            || str_contains($lowerHeader, 'average')
            || $lowerHeader === 'tfg'
            || $lowerHeader === 'ffg';
    }

    /**
     * Detect official DepEd Senior High School E-Class Record layout (DO 8 s. 2015).
     *
     * @param  array<string, mixed>  $sheet
     * @return array<string, mixed>|null
     */
    private function detectDepEdShsLayout(array $sheet): ?array
    {
        $rowsByNum = [];
        foreach ($sheet['rows'] as $rowObj) {
            $rowsByNum[(int) $rowObj['row']] = $rowObj['cells'];
        }

        $catRowNum = null;
        $hpsRowNum = null;

        foreach ($rowsByNum as $rNum => $cells) {
            if ($rNum > 20) {
                break;
            }

            $joined = mb_strtolower(implode(' ', array_map(
                fn (array $c): string => trim((string) ($c['value'] ?? $c['raw'] ?? '')),
                $cells,
            )));

            if ($catRowNum === null && str_contains($joined, 'written work') && str_contains($joined, 'performance task')) {
                $catRowNum = $rNum;
            }

            if ($hpsRowNum === null && (str_contains($joined, 'highest possible score') || str_contains($joined, 'hps'))) {
                $hpsRowNum = $rNum;
            }
        }

        if ($catRowNum === null || $hpsRowNum === null) {
            return null;
        }

        $catCells = $rowsByNum[$catRowNum] ?? [];
        $hpsCells = $rowsByNum[$hpsRowNum] ?? [];
        $subCells = $rowsByNum[$catRowNum + 1] ?? [];

        // Extract exact weights from HPS row (R11, AE11, AH11) or category header text "(20%)" / "(60%)".
        $wwWeight = $this->extractDepEdWeight($hpsCells['R'] ?? null, $catCells['F'] ?? null, 25.0);
        $ptWeight = $this->extractDepEdWeight($hpsCells['AE'] ?? null, $catCells['S'] ?? null, 50.0);
        $qaWeight = $this->extractDepEdWeight($hpsCells['AH'] ?? null, $catCells['AF'] ?? null, 25.0);

        $columns = [];
        $wwCols = ['F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O'];
        $ptCols = ['S', 'T', 'U', 'V', 'W', 'X', 'Y', 'Z', 'AA', 'AB'];

        foreach ($wwCols as $idx => $colLetter) {
            $max = $hpsCells[$colLetter]['value'] ?? $hpsCells[$colLetter]['raw'] ?? null;
            if (is_numeric($max) && (float) $max > 0) {
                $num = trim((string) ($subCells[$colLetter]['value'] ?? ($idx + 1)));
                $columns[] = [
                    'col_letter' => $colLetter,
                    'title' => "Written Work {$num}",
                    'task_type' => 'Written Work',
                    'weight_group' => 'written_work',
                    'max_points' => (float) $max,
                ];
            }
        }

        foreach ($ptCols as $idx => $colLetter) {
            $max = $hpsCells[$colLetter]['value'] ?? $hpsCells[$colLetter]['raw'] ?? null;
            if (is_numeric($max) && (float) $max > 0) {
                $num = trim((string) ($subCells[$colLetter]['value'] ?? ($idx + 1)));
                $columns[] = [
                    'col_letter' => $colLetter,
                    'title' => "Performance Task {$num}",
                    'task_type' => 'Performance Task',
                    'weight_group' => 'performance_task',
                    'max_points' => (float) $max,
                ];
            }
        }

        $qaMax = $hpsCells['AF']['value'] ?? $hpsCells['AF']['raw'] ?? null;
        if (is_numeric($qaMax) && (float) $qaMax > 0) {
            $columns[] = [
                'col_letter' => 'AF',
                'title' => 'Quarterly Assessment',
                'task_type' => 'Quarterly Assessment',
                'weight_group' => 'quarterly_assessment',
                'max_points' => (float) $qaMax,
            ];
        }

        return [
            'selected_sheet' => $sheet['name'],
            'layout_type' => 'deped_shs',
            'header_row' => $catRowNum,
            'max_score_row' => $hpsRowNum,
            'data_start_row' => $hpsRowNum + 1,
            'student_name_col' => 'B',
            'first_name_col' => null,
            'last_name_col' => null,
            'student_id_col' => null,
            'final_grade_col' => 'AJ',
            'transmutation' => 'deped_shs',
            'rounding_mode' => 'half_up',
            'components' => [
                ['key' => 'written_work', 'label' => 'Written Work', 'task_type' => 'Written Work', 'weight_percent' => $wwWeight],
                ['key' => 'performance_task', 'label' => 'Performance Task', 'task_type' => 'Performance Task', 'weight_percent' => $ptWeight],
                ['key' => 'quarterly_assessment', 'label' => 'Quarterly Assessment', 'task_type' => 'Quarterly Assessment', 'weight_percent' => $qaWeight],
            ],
            'columns' => $columns,
            'plain_english_summary' => "Detected DepEd SHS E-Class Record ({$sheet['name']}): Written Work ({$wwWeight}%) + Performance Tasks ({$ptWeight}%) + Quarterly Assessment ({$qaWeight}%) with DepEd transmutation.",
        ];
    }

    /**
     * @param  array<string, mixed>|null  $hpsWeightCell
     * @param  array<string, mixed>|null  $catHeaderCell
     */
    private function extractDepEdWeight(?array $hpsWeightCell, ?array $catHeaderCell, float $fallback): float
    {
        $val = $hpsWeightCell['value'] ?? $hpsWeightCell['raw'] ?? null;
        if (is_numeric($val) && (float) $val > 0) {
            $num = (float) $val;

            return $num <= 1.0 ? round($num * 100, 2) : round($num, 2);
        }

        $header = (string) ($catHeaderCell['value'] ?? $catHeaderCell['raw'] ?? '');
        if (preg_match('/(\d+(?:\.\d+)?)\s*%/', $header, $m)) {
            return (float) $m[1];
        }

        return $fallback;
    }

    /**
     * Detect DCCP College Grading Sheet layout (60% Class Standing Equivalent + 40% Exam Equivalent).
     *
     * @param  array<string, mixed>  $sheet
     * @return array<string, mixed>|null
     */
    private function detectDccpCollegeLayout(array $sheet): ?array
    {
        $rows = $sheet['rows'];
        $headerIdx = null;

        for ($i = 0; $i < min(count($rows), 15); $i++) {
            $joined = mb_strtolower(implode(' ', array_map(
                fn (array $c): string => trim((string) ($c['value'] ?? $c['raw'] ?? '')),
                $rows[$i]['cells'] ?? [],
            )));

            if (str_contains($joined, 'name of students') && (str_contains($joined, 'cs') || str_contains($joined, 'pre_grd') || str_contains($joined, 'mid_grd') || str_contains($joined, 'fin_grd'))) {
                $headerIdx = $i;
                break;
            }
        }

        if ($headerIdx === null || ! isset($rows[$headerIdx + 1])) {
            return null;
        }

        $headerRow = $rows[$headerIdx];
        $hpsRow = $rows[$headerIdx + 1];
        $hpsJoined = mb_strtolower(implode(' ', array_map(
            fn (array $c): string => trim((string) ($c['value'] ?? $c['raw'] ?? '')),
            $hpsRow['cells'] ?? [],
        )));

        if (! str_contains($hpsJoined, 'equival')) {
            return null;
        }

        $nameCol = 'B';
        $finalCol = null;
        $columns = [];
        $fallbackColumns = [];

        foreach ($headerRow['cells'] as $colLetter => $cell) {
            $label = trim((string) ($cell['value'] ?? $cell['raw'] ?? ''));
            $lower = mb_strtolower($label);
            $hpsVal = $hpsRow['cells'][$colLetter]['value'] ?? $hpsRow['cells'][$colLetter]['raw'] ?? null;
            $hpsIsFormula = (bool) ($hpsRow['cells'][$colLetter]['is_formula'] ?? false);

            if ($lower === '' || $lower === 'no' || $lower === 'no.' || $lower === 'course' || $this->isAttendanceHeader($lower)) {
                continue;
            }

            if (str_contains($lower, 'name of students') || $lower === 'name') {
                $nameCol = $colLetter;

                continue;
            }

            if ($this->isSummaryGradeHeader($lower)) {
                $finalCol = $colLetter;

                continue;
            }

            // Skip CS total (=SUM) and Equivalent columns
            if ($lower === 'cs' || str_contains(mb_strtolower((string) $hpsVal), 'equival') || $hpsIsFormula) {
                continue;
            }

            $isExam = str_contains($lower, 'exam');
            $entry = [
                'col_letter' => $colLetter,
                'title' => $label,
                'task_type' => $isExam ? 'Major Exam' : 'Activity',
                'weight_group' => $isExam ? 'exam' : 'class_standing',
                'max_points' => (is_numeric($hpsVal) && (float) $hpsVal > 0) ? (float) $hpsVal : 100.0,
            ];

            if (! is_numeric($hpsVal) || (float) $hpsVal <= 0) {
                $fallbackColumns[] = $entry;

                continue;
            }

            $columns[] = $entry;
        }

        if ($columns === []) {
            $columns = $fallbackColumns;
        }

        return [
            'selected_sheet' => $sheet['name'],
            'layout_type' => 'dccp_college',
            'header_row' => (int) $headerRow['row'],
            'max_score_row' => (int) $hpsRow['row'],
            'data_start_row' => (int) $hpsRow['row'] + 1,
            'student_name_col' => $nameCol,
            'first_name_col' => null,
            'last_name_col' => null,
            'student_id_col' => null,
            'final_grade_col' => $finalCol,
            'transmutation' => 'dccp_college',
            'rounding_mode' => 'half_up',
            'components' => [
                ['key' => 'class_standing', 'label' => 'Class Standing (Activities/Quizzes)', 'task_type' => 'Activity', 'weight_percent' => 60.0],
                ['key' => 'exam', 'label' => 'Major Exam', 'task_type' => 'Major Exam', 'weight_percent' => 40.0],
            ],
            'columns' => $columns,
            'plain_english_summary' => "Detected DCCP College Grading Sheet ({$sheet['name']}): 60% Class Standing Equivalent + 40% Exam Equivalent (75 + ((2*score-max)/max)*23 for >=50%, else 70 + 10*score/max), rounded half-up.",
        ];
    }

    /**
     * @param  array<string, mixed>  $sheet
     * @param  array<string, mixed>  $blueprint
     * @param  list<array<string, mixed>>  $allSheets
     * @return array{
     *     formula_spec: array<string, mixed>,
     *     columns: list<array<string, mixed>>,
     *     rows: list<array<string, mixed>>
     * }
     */
    private function extractColumnsAndRows(array $sheet, array $blueprint, Section $section, array $allSheets = []): array
    {
        $rawColumns = is_array($blueprint['columns'] ?? null) ? $blueprint['columns'] : [];
        $columns = [];
        $usedKeys = [];

        foreach ($rawColumns as $index => $col) {
            $colLetter = strtoupper(trim((string) ($col['col_letter'] ?? '')));
            $title = trim((string) ($col['title'] ?? 'Activity '.($index + 1)));
            $baseKey = Str::slug($title, '_') ?: 'col_'.($index + 1);
            $key = $baseKey;
            $suffix = 2;
            while (in_array($key, $usedKeys, true)) {
                $key = "{$baseKey}_{$suffix}";
                $suffix++;
            }
            $usedKeys[] = $key;

            $columns[] = [
                'key' => $key,
                'col_letter' => $colLetter,
                'title' => $title,
                'task_type' => trim((string) ($col['task_type'] ?? ($section->school_level === Section::SCHOOL_LEVEL_SENIOR_HIGH ? 'Performance Task' : 'Activity'))),
                'weight_group' => (string) ($col['weight_group'] ?? 'written_work'),
                'max_points' => max(1.0, (float) ($col['max_points'] ?? 100)),
                'activity_task_id' => null,
            ];
        }

        $dataStartRow = (int) ($blueprint['data_start_row'] ?? 2);
        $nameCol = strtoupper(trim((string) ($blueprint['student_name_col'] ?? 'A')));
        $firstNameCol = ! empty($blueprint['first_name_col']) ? strtoupper(trim((string) $blueprint['first_name_col'])) : null;
        $lastNameCol = ! empty($blueprint['last_name_col']) ? strtoupper(trim((string) $blueprint['last_name_col'])) : null;
        $idCol = ! empty($blueprint['student_id_col']) ? strtoupper(trim((string) $blueprint['student_id_col'])) : null;
        $finalCol = ! empty($blueprint['final_grade_col']) ? strtoupper(trim((string) $blueprint['final_grade_col'])) : null;

        $rows = [];
        foreach ($sheet['rows'] as $rowObj) {
            if ((int) $rowObj['row'] < $dataStartRow) {
                continue;
            }

            $cells = $rowObj['cells'];
            if ($firstNameCol || $lastNameCol) {
                $first = $firstNameCol ? trim((string) ($cells[$firstNameCol]['value'] ?? $cells[$firstNameCol]['raw'] ?? '')) : '';
                $last = $lastNameCol ? trim((string) ($cells[$lastNameCol]['value'] ?? $cells[$lastNameCol]['raw'] ?? '')) : '';
                $rawName = trim("{$first} {$last}");
            } else {
                $rawName = trim((string) ($cells[$nameCol]['value'] ?? $cells[$nameCol]['raw'] ?? ''));
                // Resolve cross-sheet formula like ='INPUT DATA'!B13 if cached value was 0/blank
                if (($rawName === '' || $rawName === '0') && ! empty($cells[$nameCol]['is_formula'])) {
                    $rawName = $this->resolveCrossSheetName((string) ($cells[$nameCol]['raw'] ?? ''), $allSheets);
                }
            }
            $studentId = $idCol ? trim((string) ($cells[$idCol]['value'] ?? $cells[$idCol]['raw'] ?? '')) : '';

            // Check if row has any numeric score in activity columns; if name is blank/0 and no scores exist, skip blank template rows.
            $scores = [];
            $hasAnyScore = false;
            foreach ($columns as $col) {
                $letter = $col['col_letter'];
                $val = $letter !== '' ? ($cells[$letter]['value'] ?? $cells[$letter]['raw'] ?? null) : null;
                if (is_numeric($val)) {
                    $scores[$col['key']] = (float) $val;
                    $hasAnyScore = true;
                } else {
                    $scores[$col['key']] = null;
                }
            }

            if (($rawName === '' || $rawName === '0') && $studentId === '') {
                if (! $hasAnyScore) {
                    continue;
                }
                $rawName = 'Row '.(int) $rowObj['row'];
            }

            $lowerName = mb_strtolower($rawName);
            if (in_array($lowerName, ['average', 'mean', 'total', 'class average', 'hps', 'highest possible score', 'male', 'female', 'boys', 'girls', 'summary', 'prepared by', 'noted by', 'approved by'], true)) {
                continue;
            }
            if (! $hasAnyScore && (str_starts_with($lowerName, 'prepared') || str_starts_with($lowerName, 'noted') || str_starts_with($lowerName, 'submitted'))) {
                continue;
            }

            $excelCached = null;
            if ($finalCol && isset($cells[$finalCol])) {
                $cachedVal = $cells[$finalCol]['value'] ?? $cells[$finalCol]['raw'] ?? null;
                if (is_numeric($cachedVal)) {
                    $excelCached = round((float) $cachedVal, 2);
                }
            }

            $rows[] = [
                'row_id' => (string) Str::uuid(),
                'source_row' => (int) $rowObj['row'],
                'raw_name' => $rawName,
                'student_id_code' => $studentId !== '' ? $studentId : null,
                'user_id' => null,
                'matched_name' => null,
                'match_confidence' => 0,
                'scores' => $scores,
                'initial_grade' => null,
                'computed_grade' => null,
                'excel_cached_grade' => $excelCached,
                'delta_warning' => false,
            ];
        }

        $components = is_array($blueprint['components'] ?? null) ? $blueprint['components'] : [];
        $formulaSpec = [
            'components' => array_values($components),
            'transmutation' => (string) ($blueprint['transmutation'] ?? ($section->school_level === Section::SCHOOL_LEVEL_SENIOR_HIGH ? 'deped_shs' : 'none')),
            'rounding_mode' => 'half_up',
            'source_layout' => [
                'sheet_name' => (string) ($blueprint['selected_sheet'] ?? $sheet['name'] ?? ''),
                'layout_type' => (string) ($blueprint['layout_type'] ?? 'generic'),
                'header_row' => isset($blueprint['header_row']) ? (int) $blueprint['header_row'] : null,
                'max_score_row' => isset($blueprint['max_score_row']) ? (int) $blueprint['max_score_row'] : null,
                'data_start_row' => isset($blueprint['data_start_row']) ? (int) $blueprint['data_start_row'] : 2,
                'student_name_col' => $nameCol,
                'first_name_col' => $firstNameCol,
                'last_name_col' => $lastNameCol,
                'final_grade_col' => $finalCol,
            ],
        ];

        $detectedTrack = $section->school_level === Section::SCHOOL_LEVEL_SENIOR_HIGH
            ? $this->detectDepEdTrackFromWorkbook($allSheets, $components)
            : null;
        if ($detectedTrack !== null) {
            $formulaSpec['shs_track'] = $detectedTrack;
        }

        return [
            'formula_spec' => $formulaSpec,
            'columns' => $columns,
            'rows' => $rows,
        ];
    }

    /**
     * Detect one of the 4 official DepEd SHS tracks from `'INPUT DATA'!AE8` or component weights.
     *
     * @param  list<array<string, mixed>>  $allSheets
     * @param  list<array<string, mixed>>  $components
     */
    private function detectDepEdTrackFromWorkbook(array $allSheets, array $components): ?string
    {
        $rawTrackLabel = null;
        foreach ($allSheets as $sheet) {
            if (strcasecmp((string) ($sheet['name'] ?? ''), 'INPUT DATA') !== 0) {
                continue;
            }

            foreach ($sheet['rows'] ?? [] as $r) {
                if ((int) ($r['row'] ?? 0) === 8) {
                    $cell = $r['cells']['AE'] ?? null;
                    $candidate = trim((string) ($cell['value'] ?? $cell['raw'] ?? ''));
                    if ($candidate !== '') {
                        $rawTrackLabel = $candidate;
                    }
                    break 2;
                }
            }
        }

        $weights = [];
        foreach ($components as $comp) {
            $key = (string) ($comp['key'] ?? '');
            if ($key !== '') {
                $weights[$key] = (float) ($comp['weight_percent'] ?? 0);
            }
        }

        return GradingFormulaEngine::resolveShsTrackKey(
            $rawTrackLabel,
            $weights['written_work'] ?? null,
            $weights['performance_task'] ?? null,
            $weights['quarterly_assessment'] ?? null,
        );
    }

    /**
     * Resolve simple cross-sheet references like ='INPUT DATA'!B13 from already-read sheets.
     *
     * @param  list<array<string, mixed>>  $allSheets
     */
    private function resolveCrossSheetName(string $formula, array $allSheets): string
    {
        if (! preg_match("/^='?([^'!]+)'?!\\$?([A-Z]+)\\$?(\d+)$/i", trim($formula), $m)) {
            return '';
        }

        $targetSheetName = $m[1];
        $targetCol = strtoupper($m[2]);
        $targetRow = (int) $m[3];

        foreach ($allSheets as $candidate) {
            if (strcasecmp((string) ($candidate['name'] ?? ''), $targetSheetName) !== 0) {
                continue;
            }

            foreach ($candidate['rows'] ?? [] as $r) {
                if ((int) ($r['row'] ?? 0) === $targetRow) {
                    $val = trim((string) ($r['cells'][$targetCol]['value'] ?? $r['cells'][$targetCol]['raw'] ?? ''));

                    return $val === '0' ? '' : $val;
                }
            }
        }

        return '';
    }

    /** @return array{0: string, 1: string} */
    private function classifyColumn(string $label, string $schoolLevel): array
    {
        $lower = mb_strtolower($label);

        if (str_contains($lower, 'pt') || str_contains($lower, 'perf') || str_contains($lower, 'project') || str_contains($lower, 'lab') || str_contains($lower, 'demo')) {
            return ['Performance Task', 'performance_task'];
        }

        if (str_contains($lower, 'exam') || str_contains($lower, 'qa') || str_contains($lower, 'quarterly') || str_contains($lower, 'midterm') || str_contains($lower, 'prelim')) {
            return [
                $schoolLevel === Section::SCHOOL_LEVEL_SENIOR_HIGH ? 'Quarterly Assessment' : 'Major Exam',
                'quarterly_assessment',
            ];
        }

        return [
            $schoolLevel === Section::SCHOOL_LEVEL_SENIOR_HIGH ? 'Written Work' : 'Activity',
            'written_work',
        ];
    }

    private function inferMaxPointsFromHeader(string $label): float
    {
        if (preg_match('/\(\s*(\d+(?:\.\d+)?)\s*(?:pts?|points?)?\s*\)/i', $label, $matches)) {
            return (float) $matches[1];
        }

        if (preg_match('/\/\s*(\d+(?:\.\d+)?)/', $label, $matches)) {
            return (float) $matches[1];
        }

        return 100.0;
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @param  list<array<string, mixed>>  $columns
     * @return list<array{key: string, label: string, task_type: string, weight_percent: float}>
     */
    private function inferComponentsFromFormulas(array $rows, array $columns, bool $isShs): array
    {
        $groupsPresent = array_values(array_unique(array_column($columns, 'weight_group')));

        if ($isShs) {
            $defaults = [
                'written_work' => ['label' => 'Written Work', 'task_type' => 'Written Work', 'weight_percent' => 25.0],
                'performance_task' => ['label' => 'Performance Task', 'task_type' => 'Performance Task', 'weight_percent' => 50.0],
                'quarterly_assessment' => ['label' => 'Quarterly Assessment', 'task_type' => 'Quarterly Assessment', 'weight_percent' => 25.0],
            ];
        } else {
            $defaults = [
                'written_work' => ['label' => 'Activities & Quizzes', 'task_type' => 'Activity', 'weight_percent' => 30.0],
                'performance_task' => ['label' => 'Performance Tasks / Labs', 'task_type' => 'Performance Task', 'weight_percent' => 40.0],
                'quarterly_assessment' => ['label' => 'Major Exam', 'task_type' => 'Major Exam', 'weight_percent' => 30.0],
            ];
        }

        $components = [];
        foreach ($defaults as $key => $meta) {
            if ($groupsPresent === [] || in_array($key, $groupsPresent, true)) {
                $components[] = [
                    'key' => $key,
                    'label' => $meta['label'],
                    'task_type' => $meta['task_type'],
                    'weight_percent' => $meta['weight_percent'],
                ];
            }
        }

        return $components;
    }

    /** @param array<string, mixed> $formulaSpec */
    private function defaultSummary(array $formulaSpec): string
    {
        $parts = [];
        foreach ($formulaSpec['components'] ?? [] as $component) {
            $parts[] = ($component['label'] ?? $component['key']).' ('.($component['weight_percent'] ?? 0).'%)';
        }

        $transmutation = ($formulaSpec['transmutation'] ?? 'none') === 'deped_shs'
            ? ' with DepEd SHS transmutation'
            : '';

        return ($parts !== [] ? 'Weighted grading: '.implode(' + ', $parts) : 'Equal-weight percentage average')
            .$transmutation
            .', rounded half-up (.50 rounds up).';
    }
}
