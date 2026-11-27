<?php

namespace App\Services\GradingSheets;

use App\Models\GradingSheet;
use App\Models\Section;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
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

        $this->populateWorksheetFromSheet($spreadsheet, $worksheet, $sheet, $formulaSpec, $columns, $rows);

        $spreadsheet->setActiveSheetIndex($spreadsheet->getIndex($worksheet));

        return $spreadsheet;
    }

    /**
     * Write updated scores, HPS, new columns, and fallback grades into one target worksheet in place.
     *
     * @param  array<string, mixed>  $formulaSpec
     * @param  list<array<string, mixed>>  $columns
     * @param  list<array<string, mixed>>  $rows
     */
    private function populateWorksheetFromSheet(
        Spreadsheet $spreadsheet,
        Worksheet $worksheet,
        GradingSheet $sheet,
        array $formulaSpec,
        array $columns,
        array $rows,
    ): void {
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

        [$rowByName, $blocks, $maxOccupiedRow] = $this->scanTemplateStudentSlots(
            $spreadsheet,
            $worksheet,
            $layout,
            $dataStartRow,
            $resolvedColumns,
        );
        foreach ($rows as $r) {
            if (! empty($r['source_row']) && is_numeric($r['source_row'])) {
                $maxOccupiedRow = max($maxOccupiedRow, (int) $r['source_row']);
            }
        }
        $nextAppendRow = max($maxOccupiedRow + 1, $dataStartRow);

        $slotToBlockIdx = [];
        foreach ($blocks as $bIdx => $blockSlots) {
            foreach ($blockSlots as $slotRow) {
                $slotToBlockIdx[$slotRow] = $bIdx;
            }
        }

        $rowsByBlock = [];
        $appendedRows = [];
        foreach ($rows as $row) {
            $origSlot = null;
            if (! empty($row['source_row']) && is_numeric($row['source_row']) && (int) $row['source_row'] >= $dataStartRow) {
                $origSlot = (int) $row['source_row'];
            } else {
                $normalizedName = $this->normalizeRowName((string) ($row['raw_name'] ?? ''));
                if ($normalizedName !== '' && isset($rowByName[$normalizedName])) {
                    $origSlot = $rowByName[$normalizedName];
                }
            }

            if ($origSlot !== null && isset($slotToBlockIdx[$origSlot])) {
                $rowsByBlock[$slotToBlockIdx[$origSlot]][] = [$row, $origSlot];
            } else {
                $appendedRows[] = [$row, $origSlot];
            }
        }

        $resolvedColLetters = array_values(array_filter(array_map(
            fn (array $col): string => (string) ($col['resolved_letter'] ?? ''),
            $resolvedColumns,
        )));

        $lastBlockIdx = count($blocks) - 1;
        foreach ($blocks as $bIdx => $blockSlots) {
            $assigned = $rowsByBlock[$bIdx] ?? [];
            if ($bIdx === $lastBlockIdx && count($assigned) < count($blockSlots) && $appendedRows !== []) {
                $take = min(count($blockSlots) - count($assigned), count($appendedRows));
                $assigned = array_merge($assigned, array_splice($appendedRows, 0, $take));
            }

            foreach ($blockSlots as $slotIdx => $excelRow) {
                if (isset($assigned[$slotIdx])) {
                    [$row, $origSlot] = $assigned[$slotIdx];
                    $this->writeStudentRowToWorksheet(
                        $spreadsheet,
                        $worksheet,
                        $layout,
                        $layoutType,
                        $resolvedColumns,
                        $resolvedColLetters,
                        $effectiveFinalCol,
                        $excelRow,
                        $row,
                        $origSlot === null || $origSlot !== $excelRow,
                    );
                } else {
                    $this->clearStudentSlotOnWorksheet(
                        $spreadsheet,
                        $worksheet,
                        $layout,
                        $layoutType,
                        $resolvedColLetters,
                        $effectiveFinalCol,
                        $excelRow,
                    );
                }
            }
        }

        foreach ($appendedRows as [$row, $origSlot]) {
            $excelRow = $nextAppendRow;
            $nextAppendRow++;
            $this->writeStudentRowToWorksheet(
                $spreadsheet,
                $worksheet,
                $layout,
                $layoutType,
                $resolvedColumns,
                $resolvedColLetters,
                $effectiveFinalCol,
                $excelRow,
                $row,
                true,
            );
        }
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
            str_contains($term, 'final') => ['final', 'tfg'],
            str_contains($normalized, 'first semester - 1st') => ['1st', 'q1', 'quarter 1'],
            str_contains($normalized, 'first semester - 2nd') => ['2nd', 'q2', 'quarter 2'],
            str_contains($normalized, 'second semester - 1st') => ['1st', 'q3', '3rd', 'quarter 3'],
            str_contains($normalized, 'second semester - 2nd') => ['2nd', 'q4', '4th', 'quarter 4'],
            default => [],
        };

        $nonHelperSheets = [];
        foreach ($spreadsheet->getWorksheetIterator() as $ws) {
            $lowerTitle = mb_strtolower(trim($ws->getTitle()));
            if (
                $this->isSummaryFfgTitle($lowerTitle)
                || str_contains($lowerTitle, 'final semestral')
                || str_contains($lowerTitle, 'helper')
                || str_contains($lowerTitle, 'input data')
                || str_contains($lowerTitle, 'summary')
            ) {
                continue;
            }
            $nonHelperSheets[] = $ws;
        }

        foreach ($needles as $needle) {
            foreach ($nonHelperSheets as $ws) {
                if (mb_strtolower(trim($ws->getTitle())) === $needle) {
                    return $ws;
                }
            }
        }

        foreach ($needles as $needle) {
            foreach ($nonHelperSheets as $ws) {
                if (str_contains(mb_strtolower(trim($ws->getTitle())), $needle)) {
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
                } elseif ($this->isSummaryGradeCellHeader($lower)) {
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
            } elseif ($this->isSummaryGradeCellHeader($lower)) {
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
     * Scan existing student rows and contiguous template slot blocks so deleted rows compact upward
     * and vacated tail slots are cleared cleanly.
     *
     * @param  array{
     *     student_name_col: string,
     *     first_name_col: string|null,
     *     last_name_col: string|null,
     * }  $layout
     * @param  list<array<string, mixed>>  $resolvedColumns
     * @return array{0: array<string, int>, 1: list<list<int>>, 2: int}
     */
    private function scanTemplateStudentSlots(
        Spreadsheet $spreadsheet,
        Worksheet $worksheet,
        array $layout,
        int $dataStartRow,
        array $resolvedColumns,
    ): array {
        $highestDataRow = min(max($dataStartRow, $worksheet->getHighestDataRow()), 400);
        $nameCol = $layout['student_name_col'];
        $firstCol = $layout['first_name_col'];
        $lastCol = $layout['last_name_col'];

        $colLetters = array_values(array_filter(array_map(
            fn (array $col): string => (string) ($col['resolved_letter'] ?? ''),
            $resolvedColumns,
        )));

        $rowByName = [];
        $blocks = [];
        $currentBlock = [];
        $lastSlotRow = null;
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

            $hasAnyScore = false;
            foreach ($colLetters as $colLetter) {
                $val = $worksheet->getCell("{$colLetter}{$r}")->getValue();
                if (is_numeric($val)) {
                    $hasAnyScore = true;
                    break;
                }
            }

            if (
                str_contains($normalized, 'total no. of students')
                || str_contains($normalized, 'nothing follows')
                || str_contains($normalized, 'i hereby certify')
                || (! $hasAnyScore && (
                    str_starts_with($normalized, 'prepared')
                    || str_starts_with($normalized, 'noted')
                    || str_starts_with($normalized, 'approved')
                    || str_starts_with($normalized, 'submitted')
                ))
            ) {
                break;
            }

            if (in_array($normalized, [
                'average', 'mean', 'total', 'class average', 'hps', 'highest possible score',
                'male', 'female', 'boys', 'girls', 'summary', 'alphabetically', 'family name',
            ], true)) {
                continue;
            }

            if (($normalized === '' || $normalized === '0') && ! $hasAnyScore) {
                continue;
            }

            $maxStudentRow = $r;
            if ($normalized !== '' && $normalized !== '0' && ! isset($rowByName[$normalized])) {
                $rowByName[$normalized] = $r;
            }

            if ($lastSlotRow === null || $r === $lastSlotRow + 1) {
                $currentBlock[] = $r;
            } else {
                if ($currentBlock !== []) {
                    $blocks[] = $currentBlock;
                }
                $currentBlock = [$r];
            }
            $lastSlotRow = $r;
        }

        if ($currentBlock !== []) {
            $blocks[] = $currentBlock;
        }

        return [$rowByName, $blocks, $maxStudentRow];
    }

    /**
     * @param  array{
     *     student_name_col: string,
     *     first_name_col: string|null,
     *     last_name_col: string|null,
     * }  $layout
     * @param  list<array<string, mixed>>  $resolvedColumns
     * @param  list<string>  $resolvedColLetters
     * @param  array<string, mixed>  $row
     */
    private function writeStudentRowToWorksheet(
        Spreadsheet $spreadsheet,
        Worksheet $worksheet,
        array $layout,
        string $layoutType,
        array $resolvedColumns,
        array $resolvedColLetters,
        ?string $effectiveFinalCol,
        int $excelRow,
        array $row,
        bool $writeName,
    ): void {
        if ($writeName) {
            $this->writeStudentNameToSlot($spreadsheet, $worksheet, $layout, $excelRow, (string) ($row['raw_name'] ?? ''));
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

        if ($writeName && $layoutType === 'deped_shs') {
            foreach (array_merge(self::DEPED_WW_COLUMNS, self::DEPED_PT_COLUMNS, self::DEPED_QA_COLUMNS) as $depedCol) {
                if (in_array($depedCol, $resolvedColLetters, true)) {
                    continue;
                }
                $extraCell = $worksheet->getCell("{$depedCol}{$excelRow}");
                if (! $extraCell->isFormula()) {
                    $extraCell->setValue(null);
                }
            }
        }

        if ($effectiveFinalCol !== null && $effectiveFinalCol !== '') {
            $finalCell = $worksheet->getCell("{$effectiveFinalCol}{$excelRow}");
            if (! $finalCell->isFormula()) {
                if (isset($row['computed_grade']) && is_numeric($row['computed_grade'])) {
                    $finalCell->setValue((float) $row['computed_grade']);
                } elseif ($writeName) {
                    $finalCell->setValue(null);
                }
            }
        }
    }

    /**
     * @param  array{
     *     student_name_col: string,
     *     first_name_col: string|null,
     *     last_name_col: string|null,
     * }  $layout
     * @param  list<string>  $resolvedColLetters
     */
    private function clearStudentSlotOnWorksheet(
        Spreadsheet $spreadsheet,
        Worksheet $worksheet,
        array $layout,
        string $layoutType,
        array $resolvedColLetters,
        ?string $effectiveFinalCol,
        int $excelRow,
    ): void {
        $this->writeStudentNameToSlot($spreadsheet, $worksheet, $layout, $excelRow, null);

        $studentNameCol = $layout['student_name_col'];
        if ($studentNameCol !== 'A' && $layout['first_name_col'] !== 'A' && $layout['last_name_col'] !== 'A') {
            $numCell = $worksheet->getCell("A{$excelRow}");
            if (! $numCell->isFormula() && is_numeric($numCell->getValue())) {
                $numCell->setValue(null);
            }
        }

        $colsToClear = $resolvedColLetters;
        if ($layoutType === 'deped_shs') {
            $colsToClear = array_values(array_unique(array_merge(
                $colsToClear,
                self::DEPED_WW_COLUMNS,
                self::DEPED_PT_COLUMNS,
                self::DEPED_QA_COLUMNS,
            )));
        }

        foreach ($colsToClear as $colLetter) {
            if ($colLetter === '') {
                continue;
            }
            $scoreCell = $worksheet->getCell("{$colLetter}{$excelRow}");
            if (! $scoreCell->isFormula()) {
                $scoreCell->setValue(null);
            }
        }

        if ($effectiveFinalCol !== null && $effectiveFinalCol !== '') {
            $finalCell = $worksheet->getCell("{$effectiveFinalCol}{$excelRow}");
            if (! $finalCell->isFormula()) {
                $finalCell->setValue(null);
            }
        }
    }

    /**
     * @param  array{
     *     student_name_col: string,
     *     first_name_col: string|null,
     *     last_name_col: string|null,
     * }  $layout
     */
    private function writeStudentNameToSlot(
        Spreadsheet $spreadsheet,
        Worksheet $worksheet,
        array $layout,
        int $excelRow,
        ?string $name,
    ): void {
        $firstCol = $layout['first_name_col'];
        $lastCol = $layout['last_name_col'];
        $studentNameCol = $layout['student_name_col'];

        if ($firstCol || $lastCol) {
            if ($firstCol) {
                $c = $worksheet->getCell("{$firstCol}{$excelRow}");
                if (! $c->isFormula()) {
                    $c->setValue($name);
                }
            }
            if ($lastCol) {
                $c = $worksheet->getCell("{$lastCol}{$excelRow}");
                if (! $c->isFormula()) {
                    $c->setValue(null);
                }
            }

            return;
        }

        if ($studentNameCol === '') {
            return;
        }

        $nameCell = $worksheet->getCell("{$studentNameCol}{$excelRow}");
        if (! $nameCell->isFormula()) {
            $nameCell->setValue($name);

            return;
        }

        $rawFormula = trim((string) $nameCell->getValue());
        if (preg_match("/^='?([^'!]+)'?!\\$?([A-Z]+)\\$?(\d+)$/i", $rawFormula, $m)) {
            $targetSheet = $spreadsheet->getSheetByName($m[1]);
            if (! $targetSheet) {
                foreach ($spreadsheet->getWorksheetIterator() as $ws) {
                    if (strcasecmp($ws->getTitle(), $m[1]) === 0) {
                        $targetSheet = $ws;
                        break;
                    }
                }
            }
            if ($targetSheet) {
                $targetCell = $targetSheet->getCell(strtoupper($m[2]).(int) $m[3]);
                if (! $targetCell->isFormula()) {
                    $targetCell->setValue($name);
                }
            }
            $nameCell->setCalculatedValue(null);
        }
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

    private function isSummaryFfgTitle(string $lowerTitle): bool
    {
        return $lowerTitle === 'ffg'
            || str_contains($lowerTitle, 'final grade report')
            || str_contains($lowerTitle, 'final final grade');
    }

    private function isSummaryGradeCellHeader(string $lowerHeader): bool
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

    /**
     * Build a College FFG Excel workbook. When `$termSheets` references the original uploaded workbook,
     * populate every term tab (PRELIM, MIDTERM, FINAL) in place and preserve its existing FFG worksheet & formulas;
     * otherwise generate a standalone formatted FFG worksheet.
     *
     * @param  list<array<string, mixed>>  $ffgRows
     * @param  list<GradingSheet>  $termSheets
     * @param  array<string, mixed>  $signatories
     */
    public function buildFfgSpreadsheet(
        Section $section,
        array $ffgRows,
        array $termSheets = [],
        array $signatories = [],
    ): Spreadsheet {
        if ($signatories === []) {
            $signatories = app(FfgReportConfigService::class)->resolveForSection($section);
        }

        $sourcePath = null;
        foreach ($termSheets as $termSheet) {
            $candidate = $this->resolveSourceFilePath($termSheet);
            if ($candidate !== null) {
                $sourcePath = $candidate;
                break;
            }
        }

        if ($sourcePath !== null) {
            try {
                $spreadsheet = IOFactory::load($sourcePath);

                foreach ($termSheets as $termSheet) {
                    $termFormulaSpec = is_array($termSheet->formula_spec) ? $termSheet->formula_spec : [];
                    $termColumns = is_array($termSheet->columns) ? array_values($termSheet->columns) : [];
                    $termRows = is_array($termSheet->rows) ? array_values($termSheet->rows) : [];
                    $worksheet = $this->resolveTargetWorksheet($spreadsheet, $termSheet, $termFormulaSpec);

                    $this->populateWorksheetFromSheet(
                        $spreadsheet,
                        $worksheet,
                        $termSheet,
                        $termFormulaSpec,
                        $termColumns,
                        $termRows,
                    );
                }

                $existingFfgSheet = null;
                foreach ($spreadsheet->getWorksheetIterator() as $ws) {
                    if ($this->isSummaryFfgTitle(mb_strtolower(trim($ws->getTitle())))) {
                        $existingFfgSheet = $ws;
                        break;
                    }
                }

                if ($existingFfgSheet !== null) {
                    $this->populateExistingFfgWorksheet($existingFfgSheet, $ffgRows, $signatories);
                    $spreadsheet->setActiveSheetIndex($spreadsheet->getIndex($existingFfgSheet));
                } else {
                    $ffgSheet = $spreadsheet->createSheet();
                    $this->writeFfgWorksheet($ffgSheet, $section, $ffgRows, $signatories);
                    $spreadsheet->setActiveSheetIndex($spreadsheet->getIndex($ffgSheet));
                }

                return $spreadsheet;
            } catch (\Throwable) {
                // Fall back to generating a clean standalone FFG workbook if template loading fails.
            }
        }

        return $this->buildFreshFfgSpreadsheet($section, $ffgRows, $signatories);
    }

    /**
     * Build a standalone College FFG (Final Grade Report) Excel workbook combining Prelim (30%),
     * Midterm (30%), and Final / TFG (40%) without attendance columns.
     *
     * @param  list<array<string, mixed>>  $ffgRows
     * @param  array<string, mixed>  $signatories
     */
    private function buildFreshFfgSpreadsheet(Section $section, array $ffgRows, array $signatories = []): Spreadsheet
    {
        $spreadsheet = new Spreadsheet;
        $worksheet = $spreadsheet->getActiveSheet();
        $this->writeFfgWorksheet($worksheet, $section, $ffgRows, $signatories);

        return $spreadsheet;
    }

    /**
     * Populate an FFG worksheet with rounded whole-number formulas, 3-tier OUTSTANDING/PASSED/FAILED remarks,
     * summary counts, certification statement, and configurable signatories.
     *
     * @param  list<array<string, mixed>>  $ffgRows
     * @param  array<string, mixed>  $signatories
     */
    private function writeFfgWorksheet(
        Worksheet $worksheet,
        Section $section,
        array $ffgRows,
        array $signatories = [],
    ): void {
        if ($signatories === []) {
            $signatories = app(FfgReportConfigService::class)->resolveForSection($section);
        }

        $worksheet->setTitle('FFG');

        $worksheet->setCellValue('A1', "{$section->name} — FINAL GRADE REPORT (FFG)");
        $worksheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $worksheet->setCellValue(
            'A2',
            'Level: College | Formula: 30% Prelim + 30% Midterm + 40% TFG (Rounded Whole Number • Outstanding >= '.Section::COLLEGE_FFG_OUTSTANDING_GRADE.' • Passing >= '.Section::COLLEGE_FFG_PASSING_GRADE.')'
        );
        $worksheet->getStyle('A2')->getFont()->setSize(10)->setItalic(true);

        $headerRow = 4;
        $weightRow = 5;

        $worksheet->setCellValue("A{$headerRow}", '#');
        $worksheet->setCellValue("B{$headerRow}", 'Student');
        $worksheet->setCellValue("C{$headerRow}", 'Matched Account');
        $worksheet->setCellValue("D{$headerRow}", 'Prelim');
        $worksheet->setCellValue("E{$headerRow}", 'Midterm');
        $worksheet->setCellValue("F{$headerRow}", 'TFG (Final)');
        $worksheet->setCellValue("G{$headerRow}", 'FFG');
        $worksheet->setCellValue("H{$headerRow}", 'Remarks');

        $worksheet->setCellValue("B{$weightRow}", 'Component Weight');
        $worksheet->setCellValue("D{$weightRow}", 0.30);
        $worksheet->setCellValue("E{$weightRow}", 0.30);
        $worksheet->setCellValue("F{$weightRow}", 0.40);
        $worksheet->setCellValue("G{$weightRow}", 1.00);
        $worksheet->getStyle("D{$weightRow}:G{$weightRow}")->getNumberFormat()->setFormatCode('0%');

        $firstDataRow = 6;
        $currentRow = $firstDataRow;
        foreach ($ffgRows as $idx => $row) {
            $worksheet->setCellValue("A{$currentRow}", $idx + 1);
            $worksheet->setCellValue("B{$currentRow}", (string) ($row['raw_name'] ?? ''));
            $worksheet->setCellValue("C{$currentRow}", (string) ($row['matched_label'] ?? 'Unmatched'));

            if (isset($row['prelim']) && is_numeric($row['prelim'])) {
                $worksheet->setCellValue("D{$currentRow}", (float) $row['prelim']);
            }
            if (isset($row['midterm']) && is_numeric($row['midterm'])) {
                $worksheet->setCellValue("E{$currentRow}", (float) $row['midterm']);
            }
            if (isset($row['final']) && is_numeric($row['final'])) {
                $worksheet->setCellValue("F{$currentRow}", (float) $row['final']);
            }

            $worksheet->setCellValue(
                "G{$currentRow}",
                "=IF(COUNT(D{$currentRow}:F{$currentRow})=3,ROUND((D{$currentRow}*0.3+E{$currentRow}*0.3+F{$currentRow}*0.4),0),\"\")"
            );

            $override = strtoupper(trim((string) ($row['remark_override'] ?? '')));
            if ($override !== '' && in_array($override, Section::COLLEGE_FFG_SPECIAL_REMARKS, true)) {
                $worksheet->setCellValue("H{$currentRow}", $override);
            } else {
                $worksheet->setCellValue(
                    "H{$currentRow}",
                    "=IF(G{$currentRow}=\"\",\"Incomplete\",IF(G{$currentRow}>=".Section::COLLEGE_FFG_OUTSTANDING_GRADE.',"OUTSTANDING",IF(G'.$currentRow.'>='.Section::COLLEGE_FFG_PASSING_GRADE.',"PASSED","FAILED")))'
                );
            }
            $worksheet->getStyle("G{$currentRow}:H{$currentRow}")->getFont()->setBold(true);

            $currentRow++;
        }

        $lastDataRow = max($weightRow, $currentRow - 1);

        $worksheet->getStyle("A{$headerRow}:H{$headerRow}")->applyFromArray([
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
        $worksheet->getRowDimension($headerRow)->setRowHeight(26);

        $worksheet->getStyle("A{$weightRow}:H{$weightRow}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'FEF3C7'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
            ],
        ]);
        $worksheet->getStyle("B{$weightRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        $worksheet->getStyle("A{$headerRow}:H{$lastDataRow}")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'D1D5DB'],
                ],
            ],
        ]);

        if ($lastDataRow >= $firstDataRow) {
            $worksheet->getStyle("A{$firstDataRow}:A{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $worksheet->getStyle("D{$firstDataRow}:H{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        // Official Summary, Certification & Signatories Footer
        $footerRow = $lastDataRow + 2;
        $worksheet->setCellValue("A{$footerRow}", '***nothing follows or continued next page***');
        $worksheet->mergeCells("A{$footerRow}:H{$footerRow}");
        $worksheet->getStyle("A{$footerRow}")->getFont()->setItalic(true)->setSize(9);
        $worksheet->getStyle("A{$footerRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

        $summaryRangeStart = $firstDataRow;
        $summaryRangeEnd = max($firstDataRow, $lastDataRow);
        $hasRows = $lastDataRow >= $firstDataRow;

        $summaryLines = [
            $hasRows ? "=\"Total no. of Students enrolled: \"&COUNTA(B{$summaryRangeStart}:B{$summaryRangeEnd})" : 'Total no. of Students enrolled: 0',
            $hasRows ? "=\"Total no. of Students with Outstanding Remarks : \"&COUNTIF(H{$summaryRangeStart}:H{$summaryRangeEnd},\"OUTSTANDING\")" : 'Total no. of Students with Outstanding Remarks : 0',
            $hasRows ? "=\"Total no. of Students with Passed Remarks: \"&COUNTIF(H{$summaryRangeStart}:H{$summaryRangeEnd},\"PASSED\")" : 'Total no. of Students with Passed Remarks: 0',
            $hasRows ? "=\"Total No. of Students Failed : \"&COUNTIF(H{$summaryRangeStart}:H{$summaryRangeEnd},\"FAILED\")" : 'Total No. of Students Failed : 0',
            $hasRows ? "=\"Total no. of Students DROPPED : \"&COUNTIF(H{$summaryRangeStart}:H{$summaryRangeEnd},\"DROPPED\")" : 'Total no. of Students DROPPED : 0',
            $hasRows ? "=\"Total no. of Students INC : \"&COUNTIF(H{$summaryRangeStart}:H{$summaryRangeEnd},\"INC\")" : 'Total no. of Students INC : 0',
            $hasRows ? "=\"Total no. of Students NFE : \"&COUNTIF(H{$summaryRangeStart}:H{$summaryRangeEnd},\"NFE\")" : 'Total no. of Students NFE : 0',
        ];

        $rowCursor = $footerRow + 2;
        foreach ($summaryLines as $idx => $lineFormula) {
            $worksheet->setCellValue("B{$rowCursor}", $lineFormula);
            $worksheet->mergeCells("B{$rowCursor}:H{$rowCursor}");
            $font = $worksheet->getStyle("B{$rowCursor}")->getFont()->setBold(true)->setSize(10);
            if ($idx === 0) {
                $font->setItalic(true)->setUnderline(true);
            }
            $rowCursor++;
        }

        $certRow = $rowCursor + 1;
        $certText = trim((string) ($signatories['certification_text'] ?? Section::DEFAULT_FFG_CERTIFICATION))
            ?: Section::DEFAULT_FFG_CERTIFICATION;
        $worksheet->setCellValue("A{$certRow}", $certText);
        $worksheet->mergeCells("A{$certRow}:H{$certRow}");
        $worksheet->getStyle("A{$certRow}")->getFont()->setItalic(true)->setSize(10);
        $worksheet->getStyle("A{$certRow}")->getAlignment()
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)
            ->setVertical(Alignment::VERTICAL_CENTER)
            ->setWrapText(true);
        $worksheet->getRowDimension($certRow)->setRowHeight(32);

        $sigLabelRow = $certRow + 2;
        $sigNameRow = $sigLabelRow + 2;
        $sigTitleRow = $sigLabelRow + 3;

        $worksheet->setCellValue("B{$sigLabelRow}", 'Prepared by:');
        $worksheet->setCellValue("D{$sigLabelRow}", 'Noted by:');
        $worksheet->setCellValue("G{$sigLabelRow}", 'Submitted to:');

        $worksheet->setCellValue("B{$sigNameRow}", (string) ($signatories['prepared_by_name'] ?? ''));
        $worksheet->setCellValue("D{$sigNameRow}", (string) ($signatories['noted_by_name'] ?? ''));
        $worksheet->setCellValue("G{$sigNameRow}", (string) ($signatories['submitted_to_name'] ?? ''));
        $worksheet->getStyle("B{$sigNameRow}:H{$sigNameRow}")->getFont()->setBold(true);

        $worksheet->setCellValue("B{$sigTitleRow}", (string) ($signatories['prepared_by_title'] ?? 'Instructor'));
        $worksheet->setCellValue("D{$sigTitleRow}", (string) ($signatories['noted_by_title'] ?? 'VP for Academic Affairs'));
        $worksheet->setCellValue("G{$sigTitleRow}", (string) ($signatories['submitted_to_title'] ?? 'School Registrar'));

        $worksheet->getColumnDimension('A')->setWidth(6);
        $worksheet->getColumnDimension('B')->setWidth(28);
        $worksheet->getColumnDimension('C')->setWidth(32);
        foreach (['D', 'E', 'F', 'G', 'H'] as $colLetter) {
            $worksheet->getColumnDimension($colLetter)->setWidth(15);
        }

        $worksheet->freezePane('D6');
    }

    /**
     * Update an existing uploaded FFG template worksheet in place:
     * - Upgrade 2-tier PASSED/FAILED Remarks formulas to 3-tier OUTSTANDING/PASSED/FAILED
     * - Apply manual DROPPED/INC/NFE remark overrides for matched students
     * - Refresh summary counts and inject configured Prepared by / Noted by / Submitted to signatories
     *
     * @param  list<array<string, mixed>>  $ffgRows
     * @param  array<string, mixed>  $signatories
     */
    private function populateExistingFfgWorksheet(Worksheet $worksheet, array $ffgRows, array $signatories): void
    {
        $maxRow = $worksheet->getHighestRow();
        $maxColIdx = Coordinate::columnIndexFromString($worksheet->getHighestColumn());

        $nameColLetter = null;
        $remarksColLetter = null;
        $headerRow = null;

        for ($r = 1; $r <= min(15, $maxRow); $r++) {
            for ($c = 1; $c <= $maxColIdx; $c++) {
                $colLetter = Coordinate::stringFromColumnIndex($c);
                $val = mb_strtolower(trim((string) ($worksheet->getCell("{$colLetter}{$r}")->getValue() ?? '')));
                if ($val === '') {
                    continue;
                }
                if ($nameColLetter === null && (str_contains($val, 'name of student') || $val === 'student')) {
                    $nameColLetter = $colLetter;
                    $headerRow = $r;
                }
                if ($remarksColLetter === null && str_contains($val, 'remark')) {
                    $remarksColLetter = $colLetter;
                    $headerRow ??= $r;
                }
            }
        }

        $overridesByName = [];
        foreach ($ffgRows as $row) {
            $override = strtoupper(trim((string) ($row['remark_override'] ?? '')));
            if ($override !== '' && in_array($override, Section::COLLEGE_FFG_SPECIAL_REMARKS, true)) {
                $norm = $this->normalizeRowName((string) ($row['raw_name'] ?? ''));
                if ($norm !== '') {
                    $overridesByName[$norm] = $override;
                }
            }
        }

        $firstStudentRow = null;
        $lastStudentRow = null;

        if ($remarksColLetter !== null && $headerRow !== null) {
            for ($r = $headerRow + 1; $r <= $maxRow; $r++) {
                $rawName = '';
                if ($nameColLetter !== null) {
                    $nameCell = $worksheet->getCell("{$nameColLetter}{$r}");
                    $rawName = $nameCell->isFormula()
                        ? trim((string) ($nameCell->getOldCalculatedValue() ?? ''))
                        : trim((string) ($nameCell->getValue() ?? ''));
                }

                $lowerName = mb_strtolower($rawName);
                if (
                    str_contains($lowerName, 'total no. of students')
                    || str_contains($lowerName, 'nothing follows')
                    || str_contains($lowerName, 'prepared by:')
                    || str_contains($lowerName, 'i hereby certify')
                ) {
                    break;
                }

                if (
                    str_contains($lowerName, 'alphabetically')
                    || str_contains($lowerName, 'family name')
                ) {
                    continue;
                }

                $remarkCell = $worksheet->getCell("{$remarksColLetter}{$r}");
                $remarkVal = $remarkCell->getValue();

                if (is_string($remarkVal) && str_starts_with(trim($remarkVal), '=')) {
                    $firstStudentRow ??= $r;
                    $lastStudentRow = $r;

                    $normName = $this->normalizeRowName($rawName);
                    if ($normName !== '' && isset($overridesByName[$normName])) {
                        $worksheet->setCellValue("{$remarksColLetter}{$r}", $overridesByName[$normName]);

                        continue;
                    }

                    // Upgrade 2-tier =IF(X>=75,"PASSED","FAILED") to 3-tier with OUTSTANDING >= 85
                    if (
                        ! str_contains(strtoupper($remarkVal), 'OUTSTANDING')
                        && preg_match('/^=IF\(\s*([A-Z]+\d+)\s*>=\s*75\s*,\s*"PASSED"\s*,\s*"FAILED"\s*\)$/i', trim($remarkVal), $m)
                    ) {
                        $ref = strtoupper($m[1]);
                        $worksheet->setCellValue(
                            "{$remarksColLetter}{$r}",
                            "=IF({$ref}>=".Section::COLLEGE_FFG_OUTSTANDING_GRADE.',"OUTSTANDING",IF('.$ref.'>='.Section::COLLEGE_FFG_PASSING_GRADE.',"PASSED","FAILED"))'
                        );
                    }
                } elseif (
                    $rawName !== ''
                    && $remarkVal !== null
                    && trim((string) $remarkVal) !== ''
                ) {
                    $firstStudentRow ??= $r;
                    $lastStudentRow = $r;

                    $normName = $this->normalizeRowName($rawName);
                    if ($normName !== '' && isset($overridesByName[$normName])) {
                        $worksheet->setCellValue("{$remarksColLetter}{$r}", $overridesByName[$normName]);
                    }
                }
            }
        }

        // Refresh summary counters and signatory cells in the footer
        $rangeStart = $firstStudentRow ?? 1;
        $rangeEnd = $lastStudentRow ?? $rangeStart;
        $hasStudentRange = $firstStudentRow !== null && $lastStudentRow !== null && $remarksColLetter !== null;

        for ($r = 1; $r <= $maxRow; $r++) {
            for ($c = 1; $c <= $maxColIdx; $c++) {
                $colLetter = Coordinate::stringFromColumnIndex($c);
                $cellVal = $worksheet->getCell("{$colLetter}{$r}")->getValue();
                $plain = $cellVal instanceof RichText
                    ? $cellVal->getPlainText()
                    : (string) ($cellVal ?? '');
                $lower = mb_strtolower(trim($plain));

                if ($lower === '') {
                    continue;
                }

                if ($hasStudentRange) {
                    if (str_contains($lower, 'total no. of students') && str_contains($lower, 'enrolled')) {
                        $enrolledFormula = $nameColLetter !== null
                            ? "=\"Total no. of Students enrolled: \"&COUNTA({$nameColLetter}{$rangeStart}:{$nameColLetter}{$rangeEnd})"
                            : "=\"Total no. of Students enrolled: \"&COUNTA({$remarksColLetter}{$rangeStart}:{$remarksColLetter}{$rangeEnd})";
                        $worksheet->setCellValue("{$colLetter}{$r}", $enrolledFormula);

                        continue;
                    }
                    if (str_contains($lower, 'outstanding remarks')) {
                        $worksheet->setCellValue("{$colLetter}{$r}", "=\"Total no. of Students with Outstanding Remarks : \"&COUNTIF({$remarksColLetter}{$rangeStart}:{$remarksColLetter}{$rangeEnd},\"OUTSTANDING\")");

                        continue;
                    }
                    if (str_contains($lower, 'passed remarks')) {
                        $worksheet->setCellValue("{$colLetter}{$r}", "=\"Total no. of Students with Passed Remarks: \"&COUNTIF({$remarksColLetter}{$rangeStart}:{$remarksColLetter}{$rangeEnd},\"PASSED\")");

                        continue;
                    }
                    if (str_contains($lower, 'students failed')) {
                        $worksheet->setCellValue("{$colLetter}{$r}", "=\"Total No. of Students Failed : \"&COUNTIF({$remarksColLetter}{$rangeStart}:{$remarksColLetter}{$rangeEnd},\"FAILED\")");

                        continue;
                    }
                    if (str_contains($lower, 'students dropped')) {
                        $worksheet->setCellValue("{$colLetter}{$r}", "=\"Total no. of Students DROPPED : \"&COUNTIF({$remarksColLetter}{$rangeStart}:{$remarksColLetter}{$rangeEnd},\"DROPPED\")");

                        continue;
                    }
                    if (str_contains($lower, 'students inc')) {
                        $worksheet->setCellValue("{$colLetter}{$r}", "=\"Total no. of Students INC : \"&COUNTIF({$remarksColLetter}{$rangeStart}:{$remarksColLetter}{$rangeEnd},\"INC\")");

                        continue;
                    }
                    if (str_contains($lower, 'students nfe')) {
                        $worksheet->setCellValue("{$colLetter}{$r}", "=\"Total no. of Students NFE : \"&COUNTIF({$remarksColLetter}{$rangeStart}:{$remarksColLetter}{$rangeEnd},\"NFE\")");

                        continue;
                    }
                }

                if (str_contains($lower, 'prepared by:')) {
                    $this->writeTemplateSignatory($worksheet, $colLetter, $r, (string) ($signatories['prepared_by_name'] ?? ''), (string) ($signatories['prepared_by_title'] ?? ''));
                } elseif (str_contains($lower, 'noted by:')) {
                    $this->writeTemplateSignatory($worksheet, $colLetter, $r, (string) ($signatories['noted_by_name'] ?? ''), (string) ($signatories['noted_by_title'] ?? ''));
                } elseif (str_contains($lower, 'submitted to:')) {
                    $this->writeTemplateSignatory($worksheet, $colLetter, $r, (string) ($signatories['submitted_to_name'] ?? ''), (string) ($signatories['submitted_to_title'] ?? ''));
                }
            }
        }
    }

    private function writeTemplateSignatory(Worksheet $worksheet, string $colLetter, int $labelRow, string $name, string $title): void
    {
        if (trim($name) !== '') {
            $worksheet->setCellValue("{$colLetter}".($labelRow + 2), $name);
            $worksheet->getStyle("{$colLetter}".($labelRow + 2))->getFont()->setBold(true);
        }

        if (trim($title) !== '') {
            $worksheet->setCellValue("{$colLetter}".($labelRow + 3), $title);

            // Clear shifted title in adjacent left column if template placed title one column left (e.g. I66 vs J66)
            $colIdx = Coordinate::columnIndexFromString($colLetter);
            if ($colIdx > 1) {
                $prevCol = Coordinate::stringFromColumnIndex($colIdx - 1);
                $prevVal = mb_strtolower(trim((string) ($worksheet->getCell("{$prevCol}".($labelRow + 3))->getValue() ?? '')));
                if ($prevVal !== '' && str_contains($prevVal, 'registrar')) {
                    $worksheet->setCellValue("{$prevCol}".($labelRow + 3), '');
                }
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $ffgRows
     * @param  list<GradingSheet>  $termSheets
     * @param  array<string, mixed>  $signatories
     */
    public function writeFfgToOutput(
        Section $section,
        array $ffgRows,
        array $termSheets = [],
        array $signatories = [],
    ): void {
        $spreadsheet = $this->buildFfgSpreadsheet($section, $ffgRows, $termSheets, $signatories);
        $writer = new Xlsx($spreadsheet);
        $writer->setPreCalculateFormulas(false);
        $writer->save('php://output');
        $spreadsheet->disconnectWorksheets();
    }

    /**
     * Build a Senior High School Final Semestral Grade workbook. When `$quarterSheets` references
     * the uploaded DepEd SHS E-Class Record template, populate both quarter tabs in place and preserve
     * the existing `Final Semestral Grade` worksheet and formulas; otherwise generate a clean standalone sheet.
     *
     * @param  list<array<string, mixed>>  $semestralRows
     * @param  list<GradingSheet>  $quarterSheets
     */
    public function buildShsSemestralSpreadsheet(
        Section $section,
        string $semesterKey,
        array $semestralRows,
        array $quarterSheets = [],
    ): Spreadsheet {
        $sourcePath = null;
        foreach ($quarterSheets as $quarterSheet) {
            $candidate = $this->resolveSourceFilePath($quarterSheet);
            if ($candidate !== null) {
                $sourcePath = $candidate;
                break;
            }
        }

        if ($sourcePath !== null) {
            try {
                $spreadsheet = IOFactory::load($sourcePath);

                $inputSheet = $spreadsheet->getSheetByName('INPUT DATA');
                if ($inputSheet && ! $inputSheet->getCell('S8')->isFormula()) {
                    $inputSheet->setCellValue('S8', $semesterKey === 'second_semester' ? '2ND' : '1ST');
                }

                foreach ($quarterSheets as $quarterSheet) {
                    $qFormulaSpec = is_array($quarterSheet->formula_spec) ? $quarterSheet->formula_spec : [];
                    $qColumns = is_array($quarterSheet->columns) ? array_values($quarterSheet->columns) : [];
                    $qRows = is_array($quarterSheet->rows) ? array_values($quarterSheet->rows) : [];
                    $worksheet = $this->resolveTargetWorksheet($spreadsheet, $quarterSheet, $qFormulaSpec);

                    $this->populateWorksheetFromSheet(
                        $spreadsheet,
                        $worksheet,
                        $quarterSheet,
                        $qFormulaSpec,
                        $qColumns,
                        $qRows,
                    );
                }

                $existingFinalSheet = null;
                foreach ($spreadsheet->getWorksheetIterator() as $ws) {
                    if (str_contains(mb_strtolower(trim($ws->getTitle())), 'final semestral')) {
                        $existingFinalSheet = $ws;
                        break;
                    }
                }

                if ($existingFinalSheet !== null) {
                    $spreadsheet->setActiveSheetIndex($spreadsheet->getIndex($existingFinalSheet));
                } else {
                    $semestralSheet = $spreadsheet->createSheet();
                    $this->writeShsSemestralWorksheet($semestralSheet, $section, $semesterKey, $semestralRows);
                    $spreadsheet->setActiveSheetIndex($spreadsheet->getIndex($semestralSheet));
                }

                return $spreadsheet;
            } catch (\Throwable) {
                // Fall back to generating a standalone Final Semestral Grade workbook if template loading fails.
            }
        }

        $spreadsheet = new Spreadsheet;
        $this->writeShsSemestralWorksheet($spreadsheet->getActiveSheet(), $section, $semesterKey, $semestralRows);

        return $spreadsheet;
    }

    /**
     * Populate a standalone SHS Final Semestral Grade worksheet with ROUND(AVERAGE(Q1, Q2), 0)
     * and PASSED/FAILED remarks formulas.
     *
     * @param  list<array<string, mixed>>  $semestralRows
     */
    private function writeShsSemestralWorksheet(
        Worksheet $worksheet,
        Section $section,
        string $semesterKey,
        array $semestralRows,
    ): void {
        $worksheet->setTitle('Final Semestral Grade');

        $semesterLabel = $semesterKey === 'second_semester' ? 'Second Semester' : 'First Semester';
        $q1Label = $semesterKey === 'second_semester' ? '3rd Quarter' : '1st Quarter';
        $q2Label = $semesterKey === 'second_semester' ? '4th Quarter' : '2nd Quarter';

        $worksheet->setCellValue('A1', "{$section->name} — FINAL SEMESTRAL GRADE ({$semesterLabel})");
        $worksheet->getStyle('A1')->getFont()->setBold(true)->setSize(14);

        $worksheet->setCellValue(
            'A2',
            "Level: Senior High School | Formula: ROUND(AVERAGE({$q1Label}, {$q2Label}), 0) • Passing >= ".Section::SHS_PASSING_GRADE
        );
        $worksheet->getStyle('A2')->getFont()->setSize(10)->setItalic(true);

        $headerRow = 4;
        $weightRow = 5;

        $worksheet->setCellValue("A{$headerRow}", '#');
        $worksheet->setCellValue("B{$headerRow}", 'Student');
        $worksheet->setCellValue("C{$headerRow}", 'Matched Account');
        $worksheet->setCellValue("D{$headerRow}", $q1Label);
        $worksheet->setCellValue("E{$headerRow}", $q2Label);
        $worksheet->setCellValue("F{$headerRow}", 'Final Semestral Grade');
        $worksheet->setCellValue("G{$headerRow}", 'Remarks');

        $worksheet->setCellValue("B{$weightRow}", 'Quarter Weight');
        $worksheet->setCellValue("D{$weightRow}", 0.50);
        $worksheet->setCellValue("E{$weightRow}", 0.50);
        $worksheet->setCellValue("F{$weightRow}", 1.00);
        $worksheet->getStyle("D{$weightRow}:F{$weightRow}")->getNumberFormat()->setFormatCode('0%');

        $currentRow = 6;
        foreach ($semestralRows as $idx => $row) {
            $worksheet->setCellValue("A{$currentRow}", $idx + 1);
            $worksheet->setCellValue("B{$currentRow}", (string) ($row['raw_name'] ?? ''));
            $worksheet->setCellValue("C{$currentRow}", (string) ($row['matched_label'] ?? 'Unmatched'));

            if (isset($row['q1']) && is_numeric($row['q1'])) {
                $worksheet->setCellValue("D{$currentRow}", (float) $row['q1']);
            }
            if (isset($row['q2']) && is_numeric($row['q2'])) {
                $worksheet->setCellValue("E{$currentRow}", (float) $row['q2']);
            }

            $worksheet->setCellValue(
                "F{$currentRow}",
                "=IF(COUNT(D{$currentRow}:E{$currentRow})=2,ROUND(AVERAGE(D{$currentRow},E{$currentRow}),0),\"\")"
            );
            $worksheet->setCellValue(
                "G{$currentRow}",
                "=IF(F{$currentRow}=\"\",\"Incomplete\",IF(F{$currentRow}>=".Section::SHS_PASSING_GRADE.',"PASSED","FAILED"))'
            );
            $worksheet->getStyle("F{$currentRow}:G{$currentRow}")->getFont()->setBold(true);

            $currentRow++;
        }

        $lastDataRow = max($weightRow, $currentRow - 1);

        $worksheet->getStyle("A{$headerRow}:G{$headerRow}")->applyFromArray([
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
        $worksheet->getRowDimension($headerRow)->setRowHeight(26);

        $worksheet->getStyle("A{$weightRow}:G{$weightRow}")->applyFromArray([
            'font' => ['bold' => true],
            'fill' => [
                'fillType' => Fill::FILL_SOLID,
                'startColor' => ['rgb' => 'FEF3C7'],
            ],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
            ],
        ]);
        $worksheet->getStyle("B{$weightRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);

        $worksheet->getStyle("A{$headerRow}:G{$lastDataRow}")->applyFromArray([
            'borders' => [
                'allBorders' => [
                    'borderStyle' => Border::BORDER_THIN,
                    'color' => ['rgb' => 'D1D5DB'],
                ],
            ],
        ]);

        if ($lastDataRow >= 6) {
            $worksheet->getStyle("A6:A{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $worksheet->getStyle("D6:G{$lastDataRow}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        }

        $worksheet->getColumnDimension('A')->setWidth(6);
        $worksheet->getColumnDimension('B')->setWidth(28);
        $worksheet->getColumnDimension('C')->setWidth(32);
        foreach (['D', 'E', 'F', 'G'] as $colLetter) {
            $worksheet->getColumnDimension($colLetter)->setWidth(18);
        }

        $worksheet->freezePane('D6');
    }

    /**
     * @param  list<array<string, mixed>>  $semestralRows
     * @param  list<GradingSheet>  $quarterSheets
     */
    public function writeShsSemestralToOutput(
        Section $section,
        string $semesterKey,
        array $semestralRows,
        array $quarterSheets = [],
    ): void {
        $spreadsheet = $this->buildShsSemestralSpreadsheet($section, $semesterKey, $semestralRows, $quarterSheets);
        $writer = new Xlsx($spreadsheet);
        $writer->setPreCalculateFormulas(false);
        $writer->save('php://output');
        $spreadsheet->disconnectWorksheets();
    }
}
