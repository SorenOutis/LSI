<?php

declare(strict_types=1);

namespace App\Services\Documents;

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

/**
 * Renders the spreadsheet model as a formatted .xlsx: frozen banded tables,
 * real number formats, SUM/AVERAGE formulas, and a print-ready page setup.
 */
final class XlsxRenderer implements DocumentRenderer
{
    private const HEADER_FILL = 'FF1F2328';

    private const BAND_FILL = 'FFFAF9F6';

    private const RULE = 'FFE7E3D9';

    private const MUTED = 'FF6B7280';

    private const NUMBER_FORMAT = '#,##0.##';

    public function render(array $document, string $workspaceName): string
    {
        $spreadsheet = new Spreadsheet;
        $spreadsheet->getProperties()
            ->setTitle((string) $document['title'])
            ->setCreator('Echo AI')
            ->setCompany($workspaceName);

        $sheets = $document['content'];
        $first = true;

        foreach ($sheets as $model) {
            $sheet = $first ? $spreadsheet->getActiveSheet() : $spreadsheet->createSheet();
            $first = false;

            $this->writeSheet($sheet, $model, (string) $document['title'], $workspaceName);
        }

        $spreadsheet->setActiveSheetIndex(0);

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'echo-xlsx-'.bin2hex(random_bytes(8)).'.xlsx';
        $bytes = null;

        try {
            $writer = new Xlsx($spreadsheet);
            $writer->setPreCalculateFormulas(true);
            $writer->save($path);
            $bytes = file_get_contents($path);
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }

            $spreadsheet->disconnectWorksheets();
        }

        if ($bytes === false || $bytes === '') {
            throw new \RuntimeException('The XLSX writer produced no output.');
        }

        return $bytes;
    }

    /**
     * @param  array<string, mixed>  $model
     */
    private function writeSheet(Worksheet $sheet, array $model, string $title, string $workspaceName): void
    {
        $sheet->setTitle((string) $model['name']);

        $columns = $model['columns'];
        $columnCount = count($columns);
        $lastColumn = $this->columnLetter($columnCount);

        foreach ($columns as $index => $column) {
            $sheet->getColumnDimensionByColumn($index + 1)
                ->setWidth((float) ($column['width'] > 0 ? $column['width'] : $this->widthFor($column, $model['rows'], $index)));
        }

        $sheet->getRowDimension(1)->setRowHeight(30);

        foreach ($columns as $index => $column) {
            $sheet->setCellValueExplicit(
                $this->columnLetter($index + 1).'1',
                mb_strtoupper((string) $column['label']),
                DataType::TYPE_STRING,
            );
        }

        $sheet->getStyle('A1:'.$lastColumn.'1')->applyFromArray([
            'font' => ['name' => 'Calibri', 'size' => 9, 'bold' => true, 'color' => ['argb' => 'FFFFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['argb' => self::HEADER_FILL]],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_LEFT,
                'vertical' => Alignment::VERTICAL_CENTER,
                'indent' => 1,
            ],
        ]);

        $rows = $model['rows'];
        $rowNumber = 2;

        foreach ($rows as $rowIndex => $cells) {
            $sheet->getRowDimension($rowNumber)->setRowHeight(22);

            foreach ($columns as $columnIndex => $column) {
                $coordinate = $this->columnLetter($columnIndex + 1).$rowNumber;
                $value = $cells[$columnIndex] ?? null;

                if ($column['type'] === 'number') {
                    if ($value !== null) {
                        $sheet->setCellValueExplicit($coordinate, (float) $value, DataType::TYPE_NUMERIC);
                        $sheet->getStyle($coordinate)->getNumberFormat()->setFormatCode(self::NUMBER_FORMAT);
                    }
                } else {
                    $sheet->setCellValueExplicit($coordinate, (string) $value, DataType::TYPE_STRING);
                }
            }

            $range = 'A'.$rowNumber.':'.$lastColumn.$rowNumber;

            $sheet->getStyle($range)->getAlignment()
                ->setVertical(Alignment::VERTICAL_CENTER)
                ->setHorizontal(Alignment::HORIZONTAL_LEFT)
                ->setWrapText(false);

            $sheet->getStyle($range)->getBorders()->getBottom()
                ->setBorderStyle(Border::BORDER_THIN)
                ->getColor()->setARGB(self::RULE);

            if ($rowIndex % 2 === 1) {
                $sheet->getStyle($range)->getFill()
                    ->setFillType(Fill::FILL_SOLID)
                    ->getStartColor()->setARGB(self::BAND_FILL);
            }

            foreach ($columns as $columnIndex => $column) {
                if ($column['type'] === 'number') {
                    $sheet->getStyle($this->columnLetter($columnIndex + 1).$rowNumber)
                        ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                }
            }

            $rowNumber++;
        }

        $dataEnd = max(1, $rowNumber - 1);

        $sheet->freezePane('A2');
        $sheet->setAutoFilter('A1:'.$lastColumn.$dataEnd);
        $sheet->setShowGridlines(false);

        $totals = $model['totals'];
        if ($totals !== []) {
            $this->writeTotals($sheet, $totals, $columns, $rowNumber + 1, $lastColumn);
        }

        $sheet->getTabColor()->setARGB('FFB45309');
        $sheet->getPageSetup()
            ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(1, 1);
        $sheet->getPageMargins()->setTop(0.7)->setBottom(0.7)->setLeft(0.45)->setRight(0.45);
        $sheet->getHeaderFooter()->setOddHeader(
            '&L&"Calibri,Bold"&9'.$this->headerText($title).'&R&"Calibri"&9'.$this->headerText($workspaceName)
        );
        $sheet->getHeaderFooter()->setOddFooter('&L&"Calibri"&8Echo AI&R&"Calibri"&8Page &P of &N');
    }

    /**
     * @param  list<array{label: string, aggregate: string, indexes: list<int>}>  $totals
     * @param  list<array{label: string, type: string, width: int}>  $columns
     */
    private function writeTotals(Worksheet $sheet, array $totals, array $columns, int $startRow, string $lastColumn): void
    {
        $row = $startRow;
        $dataEnd = max(2, $startRow - 2);

        foreach ($totals as $total) {
            $sheet->setCellValueExplicit('A'.$row, mb_strtoupper($total['label']), DataType::TYPE_STRING);

            foreach ($total['indexes'] as $index) {
                $letter = $this->columnLetter($index + 1);
                $range = $letter.'2:'.$letter.$dataEnd;
                $function = $total['aggregate'] === 'average' ? 'AVERAGE' : 'SUM';
                $sheet->setCellValueExplicit($letter.$row, '='.$function.'('.$range.')', DataType::TYPE_FORMULA);
            }

            $sheet->getRowDimension($row)->setRowHeight(24);
            $sheet->getStyle('A'.$row.':'.$lastColumn.$row)->getFont()
                ->setName('Calibri')->setSize(9)->setBold(true);
            $sheet->getStyle('A'.$row.':'.$lastColumn.$row)->getBorders()->getTop()
                ->setBorderStyle(Border::BORDER_DOUBLE)
                ->getColor()->setARGB('FFCFCABD');
            $sheet->getStyle('A'.$row)->getFont()->getColor()->setARGB(self::MUTED);

            $row++;
        }
    }

    /**
     * @param  array{label: string, type: string, width: int}  $column
     * @param  list<list<mixed>>  $rows
     */
    private function widthFor(array $column, array $rows, int $index): float
    {
        $longest = mb_strlen((string) $column['label']);

        foreach ($rows as $row) {
            $longest = max($longest, mb_strlen((string) ($row[$index] ?? '')));
        }

        $width = $longest * 1.05 + 3;

        return (float) max(10, min(42, $width));
    }

    private function columnLetter(int $index): string
    {
        return Coordinate::stringFromColumnIndex($index);
    }

    private function headerText(string $value): string
    {
        return str_replace(['&', "\n", "\r"], ['&&', ' ', ' '], $value);
    }
}
