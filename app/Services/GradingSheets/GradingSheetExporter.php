<?php

namespace App\Services\GradingSheets;

use App\Models\GradingSheet;
use App\Models\User;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class GradingSheetExporter
{
    /**
     * Build a formatted PhpSpreadsheet workbook containing the grading sheet metadata,
     * HPS row, every recorded activity/exam score, and computed grades.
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
        $writer->save('php://output');
    }
}
