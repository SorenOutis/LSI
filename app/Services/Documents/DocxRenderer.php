<?php

declare(strict_types=1);

namespace App\Services\Documents;

use PhpOffice\PhpWord\Element\Section;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\SimpleType\Jc;
use PhpOffice\PhpWord\Style\ListItem;

/**
 * Renders the document model as a print-ready A4 .docx:
 * brand header, serif body, ruled tables, and page numbers in the footer.
 */
final class DocxRenderer implements DocumentRenderer
{
    private const INK = '15181C';

    private const BODY = '33383F';

    private const MUTED = '6B7280';

    private const ACCENT = 'B45309';

    private const RULE = 'E7E3D9';

    private const HAIRLINE = 'EFECE5';

    private const TEXT_WIDTH = 9638;

    public function render(array $document, string $workspaceName): string
    {
        $word = new PhpWord;
        $word->setDefaultFontName('Georgia');
        $word->setDefaultFontSize(10.5);
        $word->getDocInfo()
            ->setTitle((string) $document['title'])
            ->setCreator('Echo AI')
            ->setCompany($workspaceName);

        $section = $word->addSection([
            'paperSize' => 'A4',
            'marginTop' => 1134,
            'marginBottom' => 1134,
            'marginLeft' => 1134,
            'marginRight' => 1134,
            'headerHeight' => 567,
            'footerHeight' => 567,
        ]);

        $this->writeHeader($section, $workspaceName, (string) $document['template_label']);
        $this->writeFooter($section);
        $this->writeTitle($section, $document);

        foreach ($document['content'] as $block) {
            match ($block['type']) {
                'heading' => $this->writeHeading($section, $block),
                'paragraph' => $this->writeParagraph($section, (string) $block['text']),
                'bullets' => $this->writeBullets($section, $block['items']),
                'table' => $this->writeTable($section, $block),
                'callout' => $this->writeCallout($section, (string) $block['text']),
                default => null,
            };
        }

        return $this->toBytes($word);
    }

    private function writeHeader(Section $section, string $workspaceName, string $label): void
    {
        $header = $section->addHeader();
        $table = $header->addTable(['borderSize' => 0, 'cellMargin' => 0, 'width' => 5000, 'unit' => 'pct']);
        $row = $table->addRow();

        $brand = ['name' => 'Calibri', 'size' => 7, 'bold' => true, 'color' => self::INK, 'allCaps' => true, 'spacing' => 18];
        $meta = ['name' => 'Calibri', 'size' => 7, 'bold' => true, 'color' => self::MUTED, 'allCaps' => true, 'spacing' => 18];
        $cellStyle = ['valign' => 'bottom', 'borderBottomSize' => 4, 'borderBottomColor' => 'DCD8CE'];

        $row->addCell(5600, $cellStyle)->addText($workspaceName, $brand, ['spaceAfter' => 0]);
        $row->addCell(4038, $cellStyle)->addText($label, $meta, ['spaceAfter' => 0, 'alignment' => Jc::END]);
    }

    private function writeFooter(Section $section): void
    {
        $footer = $section->addFooter();
        $footer->addPreserveText(
            'Echo AI  ·  Page {PAGE} of {NUMPAGES}',
            ['name' => 'Calibri', 'size' => 7, 'color' => self::MUTED, 'spacing' => 14],
            ['alignment' => Jc::END, 'borderTopSize' => 4, 'borderTopColor' => 'DCD8CE', 'spaceBefore' => 60],
        );
    }

    /**
     * @param  array<string, mixed>  $document
     */
    private function writeTitle(Section $section, array $document): void
    {
        $section->addText(
            (string) $document['title'],
            ['name' => 'Georgia', 'size' => 22, 'bold' => true, 'color' => self::INK],
            ['spaceBefore' => 120, 'spaceAfter' => 80, 'lineHeight' => 1.15],
        );

        $subtitle = (string) ($document['subtitle'] ?? '');

        if ($subtitle !== '') {
            $section->addText(
                $subtitle,
                ['name' => 'Calibri', 'size' => 9, 'color' => self::MUTED, 'spacing' => 10],
                ['spaceAfter' => 160, 'borderBottomSize' => 6, 'borderBottomColor' => self::RULE, 'borderBottomSpace' => 8],
            );

            return;
        }

        $section->addText('', [], ['spaceAfter' => 0, 'borderBottomSize' => 6, 'borderBottomColor' => self::RULE]);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function writeHeading(Section $section, array $block): void
    {
        $level = (int) $block['level'];
        $text = $level === 1 ? mb_strtoupper((string) $block['text']) : (string) $block['text'];

        $section->addText(
            $text,
            $level === 1
                ? ['name' => 'Calibri', 'size' => 8.5, 'bold' => true, 'color' => self::ACCENT, 'spacing' => 26]
                : ['name' => 'Georgia', 'size' => 12, 'bold' => true, 'color' => self::INK],
            $level === 1
                ? ['spaceBefore' => 260, 'spaceAfter' => 90, 'keepNext' => true]
                : ['spaceBefore' => 200, 'spaceAfter' => 70, 'keepNext' => true],
        );
    }

    private function writeParagraph(Section $section, string $text): void
    {
        $lines = array_values(array_filter(
            preg_split('/\R/u', $text) ?: [$text],
            fn (string $line): bool => trim($line) !== '',
        ));

        $lastIndex = count($lines) - 1;

        foreach ($lines as $index => $line) {
            $section->addText(
                trim($line),
                ['name' => 'Georgia', 'size' => 10.5, 'color' => self::BODY],
                ['spaceAfter' => $index === $lastIndex ? 120 : 60, 'lineHeight' => 1.45, 'alignment' => Jc::BOTH],
            );
        }
    }

    /**
     * @param  list<string>  $items
     */
    private function writeBullets(Section $section, array $items): void
    {
        foreach ($items as $item) {
            $section->addListItem(
                $item,
                0,
                ['name' => 'Georgia', 'size' => 10.5, 'color' => self::BODY],
                ['listType' => ListItem::TYPE_BULLET_FILLED],
                ['spaceAfter' => 60, 'lineHeight' => 1.4, 'indentation' => ['left' => 360, 'hanging' => 200]],
            );
        }

        $section->addText('', [], ['spaceAfter' => 0, 'spaceBefore' => 0, 'lineHeight' => 0.6]);
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function writeTable(Section $section, array $block): void
    {
        $headers = $block['headers'];
        $width = intdiv(self::TEXT_WIDTH, count($headers));

        $table = $section->addTable([
            'borderSize' => 0,
            'borderColor' => self::HAIRLINE,
            'cellMargin' => 80,
            'width' => 5000,
            'unit' => 'pct',
            'alignment' => Jc::START,
        ]);

        $headerRow = $table->addRow();
        foreach ($headers as $header) {
            $headerRow->addCell($width, ['borderBottomSize' => 8, 'borderBottomColor' => 'CFCABD', 'valign' => 'bottom'])
                ->addText(
                    mb_strtoupper((string) $header),
                    ['name' => 'Calibri', 'size' => 7.5, 'bold' => true, 'color' => '6B6459', 'spacing' => 16],
                    ['spaceAfter' => 40],
                );
        }

        foreach ($block['rows'] as $cells) {
            $row = $table->addRow();
            foreach ($cells as $cell) {
                $row->addCell($width, ['borderBottomSize' => 4, 'borderBottomColor' => self::HAIRLINE, 'valign' => 'top'])
                    ->addText(
                        (string) $cell,
                        ['name' => 'Georgia', 'size' => 9.5, 'color' => self::BODY],
                        ['spaceAfter' => 40, 'lineHeight' => 1.25],
                    );
            }
        }

        $section->addText('', [], ['spaceAfter' => 0, 'spaceBefore' => 0, 'lineHeight' => 0.8]);
    }

    private function writeCallout(Section $section, string $text): void
    {
        $table = $section->addTable([
            'borderSize' => 0,
            'cellMargin' => 140,
            'width' => 5000,
            'unit' => 'pct',
            'alignment' => Jc::START,
        ]);

        $table->addRow()
            ->addCell(self::TEXT_WIDTH, [
                'bgColor' => 'FAF7F1',
                'borderLeftSize' => 18,
                'borderLeftColor' => self::ACCENT,
                'valign' => 'center',
            ])
            ->addText(
                $text,
                ['name' => 'Georgia', 'size' => 9.5, 'italic' => true, 'color' => '4B4237'],
                ['spaceAfter' => 0, 'lineHeight' => 1.35],
            );

        $section->addText('', [], ['spaceAfter' => 0, 'spaceBefore' => 0, 'lineHeight' => 0.8]);
    }

    private function toBytes(PhpWord $word): string
    {
        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'echo-docx-'.bin2hex(random_bytes(8)).'.docx';

        try {
            IOFactory::createWriter($word, 'Word2007')->save($path);
            $bytes = file_get_contents($path);
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        if ($bytes === false || $bytes === '') {
            throw new \RuntimeException('The DOCX writer produced no output.');
        }

        return $bytes;
    }
}
