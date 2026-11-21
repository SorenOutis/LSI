<?php

namespace App\Services\GradingSheets;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

class ExcelWorkbookReader
{
    private const MAX_ROWS = 400;

    private const MAX_COLS = 60;

    /**
     * Read an Excel/CSV workbook and return structured tabs with raw formulas and calculated values.
     *
     * @return array{
     *     sheets: list<array{
     *         name: string,
     *         highest_row: int,
     *         highest_col: int,
     *         rows: list<array{row: int, cells: array<string, array{raw: mixed, value: mixed, is_formula: bool}>}>
     *     }>
     * }
     */
    public function read(string $absolutePath): array
    {
        $spreadsheet = IOFactory::load($absolutePath);
        $sheets = [];

        foreach ($spreadsheet->getWorksheetIterator() as $worksheet) {
            $sheets[] = $this->readWorksheet($worksheet);
        }

        $spreadsheet->disconnectWorksheets();

        return ['sheets' => $sheets];
    }

    /**
     * @return array{
     *     name: string,
     *     highest_row: int,
     *     highest_col: int,
     *     rows: list<array{row: int, cells: array<string, array{raw: mixed, value: mixed, is_formula: bool}>}>
     * }
     */
    private function readWorksheet(Worksheet $worksheet): array
    {
        $highestRow = min($worksheet->getHighestDataRow(), self::MAX_ROWS);
        $highestColIndex = min(
            Coordinate::columnIndexFromString($worksheet->getHighestDataColumn()),
            self::MAX_COLS,
        );

        $rows = [];

        for ($rowIndex = 1; $rowIndex <= $highestRow; $rowIndex++) {
            $cells = [];
            $hasData = false;

            for ($colIndex = 1; $colIndex <= $highestColIndex; $colIndex++) {
                $colLetter = Coordinate::stringFromColumnIndex($colIndex);
                $cell = $worksheet->getCell("{$colLetter}{$rowIndex}");
                $raw = $cell->getValue();

                if ($raw === null || $raw === '') {
                    continue;
                }

                $hasData = true;
                $isFormula = is_string($raw) && str_starts_with($raw, '=');
                $value = $raw;

                if ($isFormula) {
                    $cached = $cell->getOldCalculatedValue();
                    if ($cached !== null && $cached !== '') {
                        $value = $cached;
                    } else {
                        try {
                            $value = $cell->getCalculatedValue();
                        } catch (\Throwable) {
                            $value = null;
                        }
                    }
                }

                $cells[$colLetter] = [
                    'raw' => is_scalar($raw) ? $raw : (string) $raw,
                    'value' => is_scalar($value) ? $value : null,
                    'is_formula' => $isFormula,
                ];
            }

            if ($hasData) {
                $rows[] = [
                    'row' => $rowIndex,
                    'cells' => $cells,
                ];
            }
        }

        return [
            'name' => $worksheet->getTitle(),
            'highest_row' => $highestRow,
            'highest_col' => $highestColIndex,
            'rows' => $rows,
        ];
    }
}
