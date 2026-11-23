<?php

namespace App\Services\GradingSheets;

use App\Models\GradingSheet;
use App\Models\Section;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class GradingSheetExporter
{
    /** @var list<string> */
    private const DEPED_WW_COLUMNS = ['F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O'];

    /** @var list<string> */
    private const DEPED_PT_COLUMNS = ['S', 'T', 'U', 'V', 'W', 'X', 'Y', 'Z', 'AA', 'AB'];

    /** @var list<string> */
    private const DEPED_QA_COLUMNS = ['AF'];

    /**
     * Build a PhpSpreadsheet workbook populated with recorded scores and computed grades.
     * When the grading sheet originated from an uploaded file that is still stored on disk,
     * the original workbook tabs, layout, and formulas are preserved and filled in place.
     *
     * @param  array<string, mixed>  $formulaSpec
     * @param  list<array<string, mixed>>  $columns
     * @param  list<array<string, mixed>>  $rows
     */
    public function buildSpreadsheet(
        GradingSheet $sheet,
        string $title,
        array $formulaSpec,
        array $columns,
        array $rows,
    ): Spreadsheet {
        $sourcePath = $this->resolveSourceFilePath($sheet);

        if ($sourcePath !== null) {
            try {
                return $this->buildFromSourceTemplate($sourcePath, $sheet, $formulaSpec, $columns, $rows);
            } catch (\Throwable) {
                // Fall back to generating a clean workbook if the stored file cannot be loaded.
            }
        }

        return $this->buildFreshSpreadsheet($sheet, $title, $formulaSpec, $columns, $rows);
    }

    /**
     * Build a formatted workbook from scratch when no source template file is available.
     *
     * @param  array<string, mixed>  $formulaSpec
     * @param  list<array<string, mixed>>  $columns
     * @param  list<array<string, mixed>>  $rows
     */
    private function buildFreshSpreadsheet(
        GradingSheet $sheet,
        string $title,
        array $formulaSpec,
        array $columns,
        array $rows,
    ): Spreadsheet {
        $spreadsheet = new Spreadsheet;
        $worksheet = $spreadsheet->getActiveSheet();

        $tabName = preg_replace('/[:\\\\\/?*\[\]]/', '', $sheet->term ?: 'Grading Sheet') ?: 'Grading Sheet';
        $worksheet->setTitle(mb_substr($tabName, 0, 31));

        $sectionName = $sheet->section?->name ?? '—';
        $levelLabel = $sheet->school_level === 'senior_high' ? 'Senior High School' : 'College';
        $sourceLabel = $sheet->source_filename ?: 'Manual / Cloned';
        $statusLabel = ucfirst($sheet->status);

        // Title & Metadata
        $worksheet->setCellValue('A1', $title);
        $worksheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $worksheet->setCellValue(
            'A2',
            "Section: {$sectionName} | Level: {$levelLabel} | Term: {$sheet->term} | Status: {$statusLabel} | Source File: {$sourceLabel}"
        );
        $worksheet->getStyle('A2')->getFont()->setSize(10)->setItalic(true);

        $componentSummary = collect($formulaSpec['components'] ?? [])
            ->map(fn (array $comp): string => ($comp['label'] ?? $comp['key'] ?? 'Component').' ('.($comp['weight_percent'] ?? 0).'%)')
            ->implode(' + ');
        $transmutation = (string) ($formulaSpec['transmutation'] ?? 'none');
        $transmutationLabel = match ($transmutation) {
            'deped_shs' => 'DepEd SHS Transmutation',
            'dccp_college' => 'DCCP College Equivalent',
            default => 'Direct Weighted %',
        };
        $trackKey = (string) ($formulaSpec['shs_track'] ?? '');
        $trackSuffix = isset(GradingFormulaEngine::SHS_TRACKS[$trackKey])
            ? ' | Track: '.GradingFormulaEngine::SHS_TRACKS[$trackKey]['label']
            : '';
        $worksheet->setCellValue(
            'A3',
            'Formula: '.($componentSummary !== '' ? $componentSummary : 'Direct Total')." | Scale: {$transmutationLabel}{$trackSuffix}"
        );
        $worksheet->getStyle('A3')->getFont()->setSize(10);

        // Resolve matched user display labels in a single query
        $userIds = collect($rows)
            ->pluck('user_id')
            ->filter(fn (mixed $id): bool => is_numeric($id) && (int) $id > 0)
            ->map(fn (mixed $id): int => (int) $id)
            ->unique()
            ->values()
            ->all();

        $usersById = $userIds !== []
            ? User::query()
                ->whereIn('id', $userIds)
                ->get(['id', 'name', 'email'])
                ->keyBy('id')
            : collect();

        // Header Row (Row 5)
        $headerRow = 5;
        $hpsRow = 6;

        $worksheet->setCellValue("A{$headerRow}", '#');
        $worksheet->setCellValue("B{$headerRow}", 'Student (Excel)');
        $worksheet->setCellValue("C{$headerRow}", 'Matched Account');

        $colIdx = 4;
        foreach ($columns as $col) {
            $colLetter = Coordinate::stringFromColumnIndex($colIdx);
            $colTitle = (string) ($col['title'] ?? $col['key'] ?? 'Activity');
            $taskType = (string) ($col['task_type'] ?? 'Activity');
            $worksheet->setCellValue("{$colLetter}{$headerRow}", "{$colTitle}\n({$taskType})");
            $worksheet->getStyle("{$colLetter}{$headerRow}")->getAlignment()->setWrapText(true);
            $colIdx++;
        }

        $initialColLetter = Coordinate::stringFromColumnIndex($colIdx);
        $worksheet->setCellValue("{$initialColLetter}{$headerRow}", 'Initial Grade');
        $colIdx++;

        $finalColLetter = Coordinate::stringFromColumnIndex($colIdx);
        $worksheet->setCellValue("{$finalColLetter}{$headerRow}", 'Final Grade');

        $lastColLetter = $finalColLetter;

        // HPS Row (Row 6)
        $worksheet->setCellValue("B{$hpsRow}", 'Highest Possible Score (HPS)');
        $colIdx = 4;
        foreach ($columns as $col) {
            $colLetter = Coordinate::stringFromColumnIndex($colIdx);
            $worksheet->setCellValue("{$colLetter}{$hpsRow}", (float) ($col['max_points'] ?? 0));
            $colIdx++;
        }
        $worksheet->setCellValue("{$initialColLetter}{$hpsRow}", 100);
        $worksheet->setCellValue("{$finalColLetter}{$hpsRow}", 100);

        // Student Rows (Row 7+)
        $currentRow = 7;
        foreach ($rows as $idx => $row) {
            $worksheet->setCellValue("A{$currentRow}", $idx + 1);
            $worksheet->setCellValue("B{$currentRow}", (string) ($row['raw_name'] ?? ''));

            $matchedLabel = 'Unmatched';
            $uId = isset($row['user_id']) && is_numeric($row['user_id']) ? (int) $row['user_id'] : null;
            if ($uId !== null && $usersById->has($uId)) {
                /** @var User $matchedUser */
                $matchedUser = $usersById->get($uId);
                $matchedLabel = $matchedUser->email
                    ? "{$matchedUser->name} ({$matchedUser->email})"
                    : $matchedUser->name;
            } elseif (! empty($row['matched_name'])) {
                $matchedLabel = (string) $row['matched_name'];
            }
            $worksheet->setCellValue("C{$currentRow}", $matchedLabel);

            $scores = is_array($row['scores'] ?? null) ? $row['scores'] : [];
            $colIdx = 4;
            foreach ($columns as $col) {
                $colLetter = Coordinate::stringFromColumnIndex($colIdx);
                $colKey = (string) ($col['key'] ?? '');
                $val = $scores[$colKey] ?? null;
                if ($val !== null && $val !== '' && is_numeric($val)) {
                    $worksheet->setCellValue("{$colLetter}{$currentRow}", (float) $val);
                }
                $colIdx++;
            }

            if (isset($row['initial_grade']) && is_numeric($row['initial_grade'])) {
                $worksheet->setCellValue("{$initialColLetter}{$currentRow}", round((float) $row['initial_grade'], 2));
                $worksheet->getStyle("{$initialColLetter}{$currentRow}")->getNumberFormat()->setFormatCode('0.00');
            }

            if (isset($row['computed_grade']) && is_numeric($row['computed_grade'])) {
                $worksheet->setCellValue("{$finalColLetter}{$currentRow}", (float) $row['computed_grade']);
                $worksheet->getStyle("{$finalColLetter}{$currentRow}")->getFont()->setBold(true);
            }

            $currentRow++;
        }

        $lastDataRow = max($hpsRow, $currentRow - 1);

        // Styling
        $worksheet->getStyle("A{$headerRow}:{$lastColLetter}{$headerRow}")->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => '1F2937'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
        ]);
        $worksheet->getRowDimension($headerRow)->setRowHeight(30);

        $worksheet->getStyle("A{$hpsRow}:{$lastColLetter}{$hpsRow}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'FEF3C7'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
            ],
        ]);
        $worksheet->getStyle("B{$hpsRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        $worksheet->getStyle("A{$headerRow}:{$lastColLetter}{$lastDataRow}")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'D1D5DB'],
                ],
            ],
        ]);

        if ($lastDataRow >= 7) {
            $worksheet->getStyle("A7:A{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $worksheet->getStyle("D7:{$lastColLetter}{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        // Column widths
        $worksheet->getColumnDimension('A')->setWidth(6);
        $worksheet->getColumnDimension('B')->setWidth(28);
        $worksheet->getColumnDimension('C')->setWidth(32);
        for ($i = 4; $i <= Coordinate::columnIndexFromString($lastColLetter); $i++) {
            $colLetter = Coordinate::stringFromColumnIndex($i);
            $worksheet->getColumnDimension($colLetter)->setWidth(16);
        }

        $worksheet->freezePane('D7');

        return $spreadsheet;
    }

    /**
     * Load the original uploaded workbook and fill updated scores, HPS, columns, and grades in place.
     *
     * @param  array<string, mixed>  $formulaSpec
     * @param  list<array<string, mixed>>  $columns
     * @param  list<array<string, mixed>>  $rows
     */
    private function buildFromSourceTemplate(
        string $sourcePath,
        GradingSheet $sheet,
        array $formulaSpec,
        array $columns,
        array $rows,
    ): Spreadsheet {
        $spreadsheet = IOFactory::load($sourcePath);
        $worksheet = $this->resolveTargetWorksheet($spreadsheet, $sheet, $formulaSpec);
        $layout = $this->resolveLayoutMetadata($worksheet, $formulaSpec, $sheet);

        $layoutType = $layout['layout_type'];
        $headerRow = $layout['header_row'];
        $maxScoreRow = $layout['max_score_row'];
        $dataStartRow = $layout['data_start_row'];
        $studentNameCol = $layout['student_name_col'];
        $finalGradeCol = $layout['final_grade_col'];

        // Sync DepEd SHS track selection into 'INPUT DATA'!AE8 when applicable.
        if ($layoutType === 'deped_shs') {
            $trackKey = (string) ($formulaSpec['shs_track'] ?? '');
            if ($trackKey !== '' && isset(GradingFormulaEngine::SHS_TRACKS[$trackKey])) {
                $inputSheet = $spreadsheet->getSheetByName('INPUT DATA');
                if ($inputSheet) {
                    $inputSheet->setCellValue('AE8', GradingFormulaEngine::SHS_TRACKS[$trackKey]['excel_label']);
                }
            }
        }

        // Resolve Excel column letters for existing and newly added columns.
        $usedLetters = [];
        foreach ($columns as $col) {
            $letter = strtoupper(trim((string) ($col['col_letter'] ?? '')));
            if ($letter !== '') {
                $usedLetters[$letter] = true;
            }
        }
        foreach ([$studentNameCol, $layout['first_name_col'], $layout['last_name_col'], $finalGradeCol] as $reservedCol) {
            if (! empty($reservedCol)) {
                $usedLetters[strtoupper((string) $reservedCol)] = true;
            }
        }

        $nextFreeColIdx = Coordinate::columnIndexFromString($worksheet->getHighestDataColumn()) + 1;
        $resolvedColumns = [];

        foreach ($columns as $col) {
            $origLetter = strtoupper(trim((string) ($col['col_letter'] ?? '')));
            $wasNew = $origLetter === '';
            $colLetter = $origLetter;

            if ($wasNew) {
                if ($layoutType === 'deped_shs') {
                    $colLetter = $this->claimDepEdColumnLetter((string) ($col['weight_group'] ?? 'written_work'), $usedLetters);
                }

                if ($colLetter === null || $colLetter === '') {
                    while (true) {
                        $candidate = Coordinate::stringFromColumnIndex($nextFreeColIdx);
                        $nextFreeColIdx++;
                        if (! isset($usedLetters[$candidate])) {
                            $colLetter = $candidate;
                            break;
                        }
                    }
                }

                $usedLetters[$colLetter] = true;
            }

            if ($wasNew && $layoutType !== 'deped_shs' && $headerRow !== null) {
                $headerCell = $worksheet->getCell("{$colLetter}{$headerRow}");
                if (! $headerCell->isFormula()) {
                    $headerCell->setValue((string) ($col['title'] ?? $col['key'] ?? 'Activity'));
                }
            }

            if ($maxScoreRow !== null) {
                $hpsCell = $worksheet->getCell("{$colLetter}{$maxScoreRow}");
                if (! $hpsCell->isFormula()) {
                    $hpsCell->setValue((float) ($col['max_points'] ?? 0));
                }
            }

            $col['resolved_letter'] = $colLetter;
            $resolvedColumns[] = $col;
        }

        // Append a 'Final Grade' column on generic templates that had no grade column (e.g. names-only roster).
        $appendedFinalGradeCol = null;
        if ($layoutType === 'generic' && $finalGradeCol === null) {
            $hasAnyGrade = collect($rows)->contains(fn (array $r): bool => isset($r['computed_grade']) && is_numeric($r['computed_grade']));
            if ($hasAnyGrade && $headerRow !== null) {
                while (true) {
                    $candidate = Coordinate::stringFromColumnIndex($nextFreeColIdx);
                    $nextFreeColIdx++;
                    if (! isset($usedLetters[$candidate])) {
                        $appendedFinalGradeCol = $candidate;
                        $usedLetters[$candidate] = true;
                        break;
                    }
                }

                $finalHeaderCell = $worksheet->getCell("{$appendedFinalGradeCol}{$headerRow}");
                if (! $finalHeaderCell->isFormula()) {
                    $finalHeaderCell->setValue('Final Grade');
                }
                if ($maxScoreRow !== null) {
                    $finalHpsCell = $worksheet->getCell("{$appendedFinalGradeCol}{$maxScoreRow}");
                    if (! $finalHpsCell->isFormula()) {
                        $finalHpsCell->setValue(100);
                    }
                }
            }
        }

        $effectiveFinalCol = $finalGradeCol ?: $appendedFinalGradeCol;

        [$rowByName, $maxOccupiedRow] = $this->scanStudentRows($spreadsheet, $worksheet, $layout, $dataStartRow);
        foreach ($rows as $r) {
            if (! empty($r['source_row']) && is_numeric($r['source_row'])) {
                $maxOccupiedRow = max($maxOccupiedRow, (int) $r['source_row']);
            }
        }
        $nextAppendRow = max($maxOccupiedRow + 1, $dataStartRow);

        foreach ($rows as $row) {
            $excelRow = null;
            $isNewRow = false;

            if (! empty($row['source_row']) && is_numeric($row['source_row']) && (int) $row['source_row'] >= $dataStartRow) {
                $excelRow = (int) $row['source_row'];
            } else {
                $normalizedName = $this->normalizeRowName((string) ($row['raw_name'] ?? ''));
                if ($normalizedName !== '' && isset($rowByName[$normalizedName])) {
                    $excelRow = $rowByName[$normalizedName];
                } else {
                    $excelRow = $nextAppendRow;
                    $nextAppendRow++;
                    $isNewRow = true;
                }
            }

            if ($isNewRow && $studentNameCol !== '') {
                $nameCell = $worksheet->getCell("{$studentNameCol}{$excelRow}");
                if (! $nameCell->isFormula()) {
                    $nameCell->setValue((string) ($row['raw_name'] ?? ''));
                }
            }

            $scores = is_array($row['scores'] ?? null) ? $row['scores'] : [];
            foreach ($resolvedColumns as $col) {
                $colLetter = (string) ($col['resolved_letter'] ?? '');
                $colKey = (string) ($col['key'] ?? '');
                if ($colLetter === '' || $colKey === '') {
                    continue;
                }

                $scoreCell = $worksheet->getCell("{$colLetter}{$excelRow}");
                if ($scoreCell->isFormula()) {
                    continue;
                }

                $val = $scores[$colKey] ?? null;
                if ($val !== null && $val !== '' && is_numeric($val)) {
                    $scoreCell->setValue((float) $val);
                } else {
                    $scoreCell->setValue(null);
                }
            }

            if ($effectiveFinalCol !== null && $effectiveFinalCol !== '') {
                $finalCell = $worksheet->getCell("{$effectiveFinalCol}{$excelRow}");
                if (! $finalCell->isFormula() && isset($row['computed_grade']) && is_numeric($row['computed_grade'])) {
                    $finalCell->setValue((float) $row['computed_grade']);
                }
            }
        }

        $spreadsheet->setActiveSheetIndex($spreadsheet->getIndex($worksheet));

        return $spreadsheet;
    }

    private function resolveSourceFilePath(GradingSheet $sheet): ?string
    {
        $relative = trim((string) ($sheet->source_path ?? ''));
        if ($relative === '') {
            return null;
        }

        $relative = ltrim($relative, '/\\');
        foreach ([storage_path('app/private/'.$relative), storage_path('app/'.$relative)] as $candidate) {
            if (is_file($candidate)) {
                return $candidate;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $formulaSpec
     */
    private function resolveTargetWorksheet(Spreadsheet $spreadsheet, GradingSheet $sheet, array $formulaSpec): Worksheet
    {
        $sourceSheetName = trim((string) ($formulaSpec['source_layout']['sheet_name'] ?? ''));
        if ($sourceSheetName !== '') {
            $exact = $spreadsheet->getSheetByName($sourceSheetName);
            if ($exact) {
                return $exact;
            }

            foreach ($spreadsheet->getWorksheetIterator() as $ws) {
                if (strcasecmp($ws->getTitle(), $sourceSheetName) === 0) {
                    return $ws;
                }
            }
        }

        $term = mb_strtolower(trim((string) $sheet->term));
        $normalized = Section::normalizeTermKey((string) $sheet->term);
        $needles = match (true) {
            str_contains($term, 'prelim') => ['prelim'],
            str_contains($term, 'midterm') => ['midterm', 'mid'],
            str_contains($term, 'final') => ['final'],
            str_contains($normalized, 'first semester - 1st') => ['1st', 'q1', 'quarter 1'],
            str_contains($normalized, 'first semester - 2nd') => ['2nd', 'q2', 'quarter 2'],
            str_contains($normalized, 'second semester - 1st') => ['1st', 'q3', '3rd', 'quarter 3'],
            str_contains($normalized, 'second semester - 2nd') => ['2nd', 'q4', '4th', 'quarter 4'],
            default => [],
        };

        $nonHelperSheets = [];
        foreach ($spreadsheet->getWorksheetIterator() as $ws) {
            $lowerTitle = mb_strtolower($ws->getTitle());
            if (str_contains($lowerTitle, 'helper') || str_contains($lowerTitle, 'input data') || str_contains($lowerTitle, 'summary')) {
                continue;
            }
            $nonHelperSheets[] = $ws;

            foreach ($needles as $needle) {
                if (str_contains($lowerTitle, $needle)) {
                    return $ws;
                }
            }
        }

        return $nonHelperSheets[0] ?? $spreadsheet->getSheet(0);
    }

    /**
     * @param  array<string, mixed>  $formulaSpec
     * @return array{
     *     layout_type: string,
     *     header_row: int|null,
     *     max_score_row: int|null,
     *     data_start_row: int,
     *     student_name_col: string,
     *     first_name_col: string|null,
     *     last_name_col: string|null,
     *     final_grade_col: string|null,
     * }
     */
    private function resolveLayoutMetadata(Worksheet $worksheet, array $formulaSpec, GradingSheet $sheet): array
    {
        $saved = is_array($formulaSpec['source_layout'] ?? null) ? $formulaSpec['source_layout'] : null;

        if ($saved !== null && isset($saved['layout_type'], $saved['data_start_row'], $saved['student_name_col'])) {
            return [
                'layout_type' => (string) $saved['layout_type'],
                'header_row' => isset($saved['header_row']) ? (int) $saved['header_row'] : null,
                'max_score_row' => isset($saved['max_score_row']) ? (int) $saved['max_score_row'] : null,
                'data_start_row' => max(1, (int) $saved['data_start_row']),
                'student_name_col' => strtoupper(trim((string) $saved['student_name_col'])) ?: 'B',
                'first_name_col' => ! empty($saved['first_name_col']) ? strtoupper(trim((string) $saved['first_name_col'])) : null,
                'last_name_col' => ! empty($saved['last_name_col']) ? strtoupper(trim((string) $saved['last_name_col'])) : null,
                'final_grade_col' => ! empty($saved['final_grade_col']) ? strtoupper(trim((string) $saved['final_grade_col'])) : null,
            ];
        }

        return $this->inferLayoutFromWorksheet($worksheet, $sheet);
    }

    /**
     * @return array{
     *     layout_type: string,
     *     header_row: int|null,
     *     max_score_row: int|null,
     *     data_start_row: int,
     *     student_name_col: string,
     *     first_name_col: string|null,
     *     last_name_col: string|null,
     *     final_grade_col: string|null,
     * }
     */
    private function inferLayoutFromWorksheet(Worksheet $worksheet, GradingSheet $sheet): array
    {
        $maxScanRow = min(max(1, $worksheet->getHighestDataRow()), 25);
        $maxScanCol = min(max(1, Coordinate::columnIndexFromString($worksheet->getHighestDataColumn())), 50);

        $catRow = null;
        $hpsRow = null;
        $dccpHeaderRow = null;
        $genericHeaderRow = null;

        for ($r = 1; $r <= $maxScanRow; $r++) {
            $parts = [];
            for ($c = 1; $c <= $maxScanCol; $c++) {
                $colLetter = Coordinate::stringFromColumnIndex($c);
                $val = $this->readInferenceCellValue($worksheet, "{$colLetter}{$r}");
                if ($val !== '') {
                    $parts[$colLetter] = $val;
                }
            }

            $joined = mb_strtolower(implode(' ', $parts));
            if ($joined === '') {
                continue;
            }

            if ($catRow === null && str_contains($joined, 'written work') && str_contains($joined, 'performance task')) {
                $catRow = $r;
            }

            if ($hpsRow === null && (str_contains($joined, 'highest possible score') || str_contains($joined, 'hps'))) {
                $hpsRow = $r;
            }

            if ($dccpHeaderRow === null && str_contains($joined, 'name of students') && (str_contains($joined, 'cs') || str_contains($joined, '_grd'))) {
                $dccpHeaderRow = $r;
            }

            if ($genericHeaderRow === null && (
                str_contains($joined, 'learner')
                || str_contains($joined, 'student name')
                || str_contains($joined, 'full name')
                || preg_match('/\bnames?\b/', $joined)
            )) {
                $genericHeaderRow = $r;
            }
        }

        if (($catRow !== null && $hpsRow !== null) || ($sheet->school_level === Section::SCHOOL_LEVEL_SENIOR_HIGH && $hpsRow !== null)) {
            return [
                'layout_type' => 'deped_shs',
                'header_row' => $catRow ?? max(1, $hpsRow - 2),
                'max_score_row' => $hpsRow,
                'data_start_row' => $hpsRow + 1,
                'student_name_col' => 'B',
                'first_name_col' => null,
                'last_name_col' => null,
                'final_grade_col' => 'AJ',
            ];
        }

        if ($dccpHeaderRow !== null) {
            $nameCol = 'B';
            $finalCol = null;
            for ($c = 1; $c <= $maxScanCol; $c++) {
                $colLetter = Coordinate::stringFromColumnIndex($c);
                $lower = mb_strtolower($this->readInferenceCellValue($worksheet, "{$colLetter}{$dccpHeaderRow}"));
                if (str_contains($lower, 'name of students') || $lower === 'name') {
                    $nameCol = $colLetter;
                } elseif (str_contains($lower, '_grd') || str_contains($lower, 'final') || str_contains($lower, 'grade')) {
                    $finalCol = $colLetter;
                }
            }

            return [
                'layout_type' => 'dccp_college',
                'header_row' => $dccpHeaderRow,
                'max_score_row' => $dccpHeaderRow + 1,
                'data_start_row' => $dccpHeaderRow + 2,
                'student_name_col' => $nameCol,
                'first_name_col' => null,
                'last_name_col' => null,
                'final_grade_col' => $finalCol,
            ];
        }

        $headerRow = $genericHeaderRow ?? 1;
        $nameCol = 'A';
        $firstNameCol = null;
        $lastNameCol = null;
        $finalCol = null;

        for ($c = 1; $c <= $maxScanCol; $c++) {
            $colLetter = Coordinate::stringFromColumnIndex($c);
            $lower = mb_strtolower(trim((string) ($worksheet->getCell("{$colLetter}{$headerRow}")->getValue() ?? '')));
            if ($lower === '') {
                continue;
            }
            if ($lower === 'first name' || $lower === 'firstname' || $lower === 'given name') {
                $firstNameCol = $colLetter;
            } elseif ($lower === 'last name' || $lower === 'lastname' || $lower === 'surname') {
                $lastNameCol = $colLetter;
            } elseif (str_contains($lower, 'learner') || str_contains($lower, 'student name') || str_contains($lower, 'full name') || $lower === 'name' || $lower === 'names' || $lower === 'student') {
                $nameCol = $colLetter;
            } elseif (str_contains($lower, 'final') || str_contains($lower, 'grade') || str_contains($lower, 'average')) {
                $finalCol = $colLetter;
            }
        }

        $nextJoined = '';
        for ($c = 1; $c <= $maxScanCol; $c++) {
            $colLetter = Coordinate::stringFromColumnIndex($c);
            $nextJoined .= ' '.mb_strtolower(trim((string) ($worksheet->getCell("{$colLetter}".($headerRow + 1))->getValue() ?? '')));
        }
        $hasHps = str_contains($nextJoined, 'hps')
            || str_contains($nextJoined, 'max')
            || str_contains($nextJoined, 'highest')
            || str_contains($nextJoined, 'possible score');

        return [
            'layout_type' => $sheet->school_level === Section::SCHOOL_LEVEL_SENIOR_HIGH ? 'deped_shs' : 'generic',
            'header_row' => $headerRow,
            'max_score_row' => $hasHps ? ($headerRow + 1) : null,
            'data_start_row' => $hasHps ? ($headerRow + 2) : ($headerRow + 1),
            'student_name_col' => $nameCol,
            'first_name_col' => $firstNameCol,
            'last_name_col' => $lastNameCol,
            'final_grade_col' => $finalCol,
        ];
    }

    /**
     * @param  array<string, bool>  $usedLetters
     */
    private function claimDepEdColumnLetter(string $weightGroup, array $usedLetters): ?string
    {
        $pool = match ($weightGroup) {
            'performance_task' => self::DEPED_PT_COLUMNS,
            'quarterly_assessment' => self::DEPED_QA_COLUMNS,
            default => self::DEPED_WW_COLUMNS,
        };

        foreach ($pool as $letter) {
            if (! isset($usedLetters[$letter])) {
                return $letter;
            }
        }

        return null;
    }

    /**
     * Scan existing student rows in the template so rows without `source_row` can be matched in place.
     *
     * @param  array{
     *     student_name_col: string,
     *     first_name_col: string|null,
     *     last_name_col: string|null,
     * }  $layout
     * @return array{0: array<string, int>, 1: int}
     */
    private function scanStudentRows(
        Spreadsheet $spreadsheet,
        Worksheet $worksheet,
        array $layout,
        int $dataStartRow,
    ): array {
        $highestDataRow = min(max($dataStartRow, $worksheet->getHighestDataRow()), 400);
        $nameCol = $layout['student_name_col'];
        $firstCol = $layout['first_name_col'];
        $lastCol = $layout['last_name_col'];

        $rowByName = [];
        $maxStudentRow = $dataStartRow - 1;

        for ($r = $dataStartRow; $r <= $highestDataRow; $r++) {
            if ($firstCol || $lastCol) {
                $first = $firstCol ? $this->readCellDisplayText($spreadsheet, $worksheet, "{$firstCol}{$r}") : '';
                $last = $lastCol ? $this->readCellDisplayText($spreadsheet, $worksheet, "{$lastCol}{$r}") : '';
                $rawName = trim("{$first} {$last}");
            } else {
                $rawName = $this->readCellDisplayText($spreadsheet, $worksheet, "{$nameCol}{$r}");
            }

            $normalized = $this->normalizeRowName($rawName);
            if ($normalized === '' || $normalized === '0') {
                continue;
            }

            $maxStudentRow = $r;
            if (! isset($rowByName[$normalized])) {
                $rowByName[$normalized] = $r;
            }
        }

        return [$rowByName, $maxStudentRow];
    }

    private function readInferenceCellValue(Worksheet $worksheet, string $coord): string
    {
        $cell = $worksheet->getCell($coord);
        $raw = $cell->getValue();
        if (! $cell->isFormula()) {
            return trim((string) ($raw ?? ''));
        }

        $cached = $cell->getOldCalculatedValue();
        if ($cached !== null && $cached !== '') {
            return trim((string) $cached);
        }

        try {
            $calculated = $cell->getCalculatedValue();

            return is_scalar($calculated) ? trim((string) $calculated) : '';
        } catch (\Throwable) {
            return '';
        }
    }

    private function readCellDisplayText(Spreadsheet $spreadsheet, Worksheet $worksheet, string $coord): string
    {
        $cell = $worksheet->getCell($coord);
        $raw = $cell->getValue();
        if (! $cell->isFormula()) {
            return trim((string) ($raw ?? ''));
        }

        $cached = $cell->getOldCalculatedValue();
        if ($cached !== null && $cached !== '' && $cached !== '0' && $cached !== 0) {
            return trim((string) $cached);
        }

        if (is_string($raw) && preg_match("/^='?([^'!]+)'?!\\$?([A-Z]+)\\$?(\d+)$/i", trim($raw), $m)) {
            $targetSheet = $spreadsheet->getSheetByName($m[1]);
            if ($targetSheet) {
                $val = $targetSheet->getCell(strtoupper($m[2]).(int) $m[3])->getValue();
                if ($val !== null && $val !== '' && $val !== '0' && $val !== 0) {
                    return trim((string) $val);
                }
            }
        }

        return '';
    }

    private function normalizeRowName(string $name): string
    {
        return trim((string) preg_replace('/\s+/', ' ', mb_strtolower($name)));
    }

    /**
     * Render the spreadsheet directly to an .xlsx binary string or output stream.
     *
     * @param  array<string, mixed>  $formulaSpec
     * @param  list<array<string, mixed>>  $columns
     * @param  list<array<string, mixed>>  $rows
     */
    public function writeToOutput(
        GradingSheet $sheet,
        string $title,
        array $formulaSpec,
        array $columns,
        array $rows,
    ): void {
        $spreadsheet = $this->buildSpreadsheet($sheet, $title, $formulaSpec, $columns, $rows);
        $writer = new Xlsx($spreadsheet);
        $writer->setPreCalculateFormulas(false);
        $writer->save('php://output');
        $spreadsheet->disconnectWorksheets();
    }
}
