<?php

declare(strict_types=1);

namespace App\Services\Documents;

use RuntimeException;
use ZipArchive;

/**
 * Renders the deck model as a 16:9 .pptx.
 *
 * The package is assembled directly as PresentationML rather than through a
 * third-party writer: the project only needs a narrow, deterministic subset of
 * OOXML, and the parts below are the minimum PowerPoint accepts.
 */
final class PptxRenderer implements DocumentRenderer
{
    private const NS_A = 'http://schemas.openxmlformats.org/drawingml/2006/main';

    private const NS_R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const NS_P = 'http://schemas.openxmlformats.org/presentationml/2006/main';

    private const SLIDE_WIDTH = 12192000;

    private const SLIDE_HEIGHT = 6858000;

    private const MARGIN = 838200;

    private const CONTENT_WIDTH = 10515600;

    private const INK = '1F2328';

    private const BODY = '33383F';

    private const MUTED = '6B7280';

    private const ACCENT = 'B45309';

    public function render(array $document, string $workspaceName): string
    {
        $slides = $document['content'];
        $total = count($slides);
        $slideParts = [];

        foreach ($slides as $index => $slide) {
            $slideParts[] = $this->slideXml($slide, $document, $index + 1, $total, $workspaceName);
        }

        return $this->package($slideParts, $document, $workspaceName);
    }

    /**
     * @param  array<string, mixed>  $slide
     * @param  array<string, mixed>  $document
     */
    private function slideXml(array $slide, array $document, int $number, int $total, string $workspaceName): string
    {
        $shapes = $this->rect(2, 'Accent rail', 0, 0, 91440, self::SLIDE_HEIGHT, self::INK)
            .$this->rect(3, 'Accent cap', 0, 0, 91440, 1097280, self::ACCENT);

        $shapes .= match ($slide['layout']) {
            'title' => $this->titleLayout($slide, $document, $workspaceName),
            'section' => $this->sectionLayout($slide),
            'quote' => $this->quoteLayout($slide),
            default => $this->contentLayout($slide, $document),
        };

        $shapes .= $this->footer($number, $total, $workspaceName);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<p:sld xmlns:a="'.self::NS_A.'" xmlns:r="'.self::NS_R.'" xmlns:p="'.self::NS_P.'">'
            .'<p:cSld><p:spTree>'.$this->emptyTree().$shapes.'</p:spTree></p:cSld>'
            .'<p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>';
    }

    /**
     * @param  array<string, mixed>  $slide
     * @param  array<string, mixed>  $document
     */
    private function titleLayout(array $slide, array $document, string $workspaceName): string
    {
        $xml = $this->shapeBox(4, 'Eyebrow', self::MARGIN, 1554480, self::CONTENT_WIDTH, 274320, $this->paragraph(
            mb_strtoupper((string) $document['template_label']),
            ['size' => 1000, 'color' => self::ACCENT, 'bold' => true, 'spacing' => 240],
        ));

        $xml .= $this->rect(6, 'Rule', self::MARGIN, 1920240, 1097280, 36576, self::ACCENT);
        $xml .= $this->shapeBox(5, 'Title', self::MARGIN, 2103120, self::CONTENT_WIDTH, 2011680, $this->paragraph(
            (string) $slide['title'],
            ['size' => 4000, 'color' => self::INK, 'bold' => true, 'font' => 'Georgia', 'line' => 92000],
        ));

        $subtitle = (string) $slide['subtitle'];

        if ($subtitle !== '') {
            $xml .= $this->shapeBox(7, 'Subtitle', self::MARGIN, 4206240, self::CONTENT_WIDTH, 1188720, $this->paragraph(
                $subtitle,
                ['size' => 1600, 'color' => self::MUTED, 'line' => 130000],
            ));
        }

        return $xml;
    }

    /**
     * @param  array<string, mixed>  $slide
     */
    private function sectionLayout(array $slide): string
    {
        $xml = $this->shapeBox(4, 'Eyebrow', self::MARGIN, 1737360, self::CONTENT_WIDTH, 274320, $this->paragraph(
            'SECTION',
            ['size' => 1000, 'color' => self::ACCENT, 'bold' => true, 'spacing' => 240],
        ));

        $xml .= $this->rect(6, 'Rule', self::MARGIN, 2103120, 1097280, 36576, self::ACCENT);
        $xml .= $this->shapeBox(5, 'Title', self::MARGIN, 2286000, self::CONTENT_WIDTH, 1234440, $this->paragraph(
            (string) $slide['title'],
            ['size' => 3400, 'color' => self::INK, 'bold' => true, 'font' => 'Georgia', 'line' => 92000],
        ));

        $bullets = $this->bullets($slide['bullets'], 1600, 10);

        if ($bullets !== '') {
            $xml .= $this->shapeBox(7, 'Body', self::MARGIN, 3794760, self::CONTENT_WIDTH, 1965960, $bullets);
        }

        return $xml;
    }

    /**
     * @param  array<string, mixed>  $slide
     */
    private function contentLayout(array $slide, array $document): string
    {
        $xml = $this->shapeBox(4, 'Eyebrow', self::MARGIN, 685800, self::CONTENT_WIDTH, 228600, $this->paragraph(
            mb_strtoupper((string) $document['template_label']),
            ['size' => 900, 'color' => self::ACCENT, 'bold' => true, 'spacing' => 240],
        ));

        $xml .= $this->rect(6, 'Rule', self::MARGIN, 1005840, 731520, 27432, self::ACCENT);

        $xml .= $this->shapeBox(5, 'Title', self::MARGIN, 1188720, self::CONTENT_WIDTH, 1371600, $this->paragraph(
            (string) $slide['title'],
            ['size' => 2800, 'color' => self::INK, 'bold' => true, 'font' => 'Georgia', 'line' => 94000],
        ));

        $bullets = $this->bullets($slide['bullets'], 1600, 12);

        if ($bullets !== '') {
            $xml .= $this->shapeBox(7, 'Body', self::MARGIN, 2514600, self::CONTENT_WIDTH, 3429000, $bullets);
        }

        return $xml;
    }

    /**
     * @param  array<string, mixed>  $slide
     */
    private function quoteLayout(array $slide): string
    {
        $text = (string) ($slide['text'] !== '' ? $slide['text'] : $slide['title']);

        $xml = $this->shapeBox(4, 'Mark', self::MARGIN, 1371600, 914400, 914400, $this->paragraph(
            '“',
            ['size' => 7200, 'color' => self::ACCENT, 'bold' => true, 'font' => 'Georgia'],
        ));

        $xml .= $this->rect(6, 'Rule', self::MARGIN, 2286000, 36576, 2743200, self::ACCENT);
        $xml .= $this->shapeBox(5, 'Quote', self::MARGIN + 457200, 2286000, self::CONTENT_WIDTH - 457200, 2743200, $this->paragraph(
            $text,
            ['size' => 2400, 'color' => self::INK, 'italic' => true, 'font' => 'Georgia', 'line' => 120000],
        ), 'ctr');

        $attribution = (string) $slide['subtitle'];

        if ($attribution !== '') {
            $xml .= $this->shapeBox(7, 'Attribution', self::MARGIN + 457200, 5166360, self::CONTENT_WIDTH - 457200, 274320, $this->paragraph(
                mb_strtoupper($attribution),
                ['size' => 1000, 'color' => self::MUTED, 'bold' => true, 'spacing' => 200],
            ));
        }

        return $xml;
    }

    /**
     * @param  list<string>  $items
     */
    private function bullets(array $items, int $size, int $spaceBefore): string
    {
        $xml = '';

        foreach ($items as $index => $item) {
            $xml .= $this->paragraph($item, [
                'size' => $size,
                'color' => self::BODY,
                'bullet' => true,
                'space_before' => $index === 0 ? 0 : $spaceBefore * 100,
                'line' => 130000,
            ]);
        }

        return $xml;
    }

    private function footer(int $number, int $total, string $workspaceName): string
    {
        return $this->shapeBox(8, 'Footer brand', self::MARGIN, 6217920, 6583680, 228600, $this->paragraph(
            'ECHO AI  ·  '.mb_strtoupper($workspaceName),
            ['size' => 900, 'color' => self::MUTED, 'spacing' => 160],
        ))
            .$this->shapeBox(9, 'Footer page', self::MARGIN + 6583680, 6217920, 3931920, 228600, $this->paragraph(
                $number.' / '.$total,
                ['size' => 900, 'color' => self::MUTED, 'align' => 'r'],
            ));
    }

    /**
     * @param  array{size?: int, color?: string, bold?: bool, italic?: bool, align?: string, bullet?: bool, space_before?: int, line?: int, font?: string, spacing?: int}  $style
     */
    private function paragraph(string $text, array $style = []): string
    {
        $size = $style['size'] ?? 1600;
        $color = $style['color'] ?? self::BODY;
        $align = $style['align'] ?? 'l';
        $bullet = $style['bullet'] ?? false;
        $spaceBefore = $style['space_before'] ?? 0;
        $line = $style['line'] ?? 100000;
        $font = $style['font'] ?? 'Calibri';
        $spacing = $style['spacing'] ?? 0;

        $pPr = '<a:pPr algn="'.$align.'"'
            .($bullet ? ' marL="342900" indent="-342900"' : ' marL="0" indent="0"')
            .'><a:lnSpc><a:spcPct val="'.$line.'"/></a:lnSpc>';

        if ($spaceBefore > 0) {
            $pPr .= '<a:spcBef><a:spcPts val="'.$spaceBefore.'"/></a:spcBef>';
        }

        $pPr .= $bullet
            ? '<a:buClr><a:srgbClr val="'.self::ACCENT.'"/></a:buClr><a:buFont typeface="Arial" pitchFamily="34" charset="0"/><a:buChar char="•"/>'
            : '<a:buNone/>';

        $pPr .= '</a:pPr>';

        $rPr = '<a:rPr lang="en-US" sz="'.$size.'"'
            .(($style['bold'] ?? false) ? ' b="1"' : '')
            .(($style['italic'] ?? false) ? ' i="1"' : '')
            .($spacing > 0 ? ' spc="'.$spacing.'"' : '')
            .' dirty="0"><a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill>'
            .'<a:latin typeface="'.$font.'"/></a:rPr>';

        return '<a:p>'.$pPr.'<a:r>'.$rPr.'<a:t>'.$this->escape($text).'</a:t></a:r></a:p>';
    }

    private function shapeBox(int $id, string $name, int $x, int $y, int $width, int $height, string $paragraphs, string $anchor = 't'): string
    {
        return '<p:sp><p:nvSpPr><p:cNvPr id="'.$id.'" name="'.$name.'"/><p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr>'
            .'<p:spPr><a:xfrm><a:off x="'.$x.'" y="'.$y.'"/><a:ext cx="'.$width.'" cy="'.$height.'"/></a:xfrm>'
            .'<a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/></p:spPr>'
            .'<p:txBody><a:bodyPr wrap="square" lIns="0" tIns="0" rIns="0" bIns="0" anchor="'.$anchor.'"><a:normAutofit/></a:bodyPr>'
            .'<a:lstStyle/>'.$paragraphs.'</p:txBody></p:sp>';
    }

    private function rect(int $id, string $name, int $x, int $y, int $width, int $height, string $fill): string
    {
        return '<p:sp><p:nvSpPr><p:cNvPr id="'.$id.'" name="'.$name.'"/><p:cNvSpPr/><p:nvPr/></p:nvSpPr>'
            .'<p:spPr><a:xfrm><a:off x="'.$x.'" y="'.$y.'"/><a:ext cx="'.$width.'" cy="'.$height.'"/></a:xfrm>'
            .'<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>'
            .'<a:solidFill><a:srgbClr val="'.$fill.'"/></a:solidFill><a:ln><a:noFill/></a:ln></p:spPr></p:sp>';
    }

    private function emptyTree(): string
    {
        return '<p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            .'<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>';
    }

    /**
     * @param  list<string>  $slides
     * @param  array<string, mixed>  $document
     */
    private function package(array $slides, array $document, string $workspaceName): string
    {
        $total = count($slides);
        $title = $this->escape((string) $document['title']);
        $company = $this->escape($workspaceName);
        $created = gmdate('Y-m-d\TH:i:s\Z');

        $parts = [];
        $parts['[Content_Types].xml'] = $this->contentTypesXml($total);
        $parts['_rels/.rels'] = $this->packageRelsXml();
        $parts['docProps/core.xml'] = $this->coreXml($title, $company, $created);
        $parts['docProps/app.xml'] = $this->appXml($total, $company);
        $parts['ppt/presentation.xml'] = $this->presentationXml($total);
        $parts['ppt/_rels/presentation.xml.rels'] = $this->presentationRelsXml($total);
        $parts['ppt/theme/theme1.xml'] = $this->themeXml();
        $parts['ppt/slideMasters/slideMaster1.xml'] = $this->slideMasterXml();
        $parts['ppt/slideMasters/_rels/slideMaster1.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/slideLayout1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="../theme/theme1.xml"/>'
            .'</Relationships>';
        $parts['ppt/slideLayouts/slideLayout1.xml'] = $this->slideLayoutXml();
        $parts['ppt/slideLayouts/_rels/slideLayout1.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideMaster" Target="../slideMasters/slideMaster1.xml"/>'
            .'</Relationships>';

        foreach ($slides as $index => $xml) {
            $number = $index + 1;
            $parts['ppt/slides/slide'.$number.'.xml'] = $xml;
            $parts['ppt/slides/_rels/slide'.$number.'.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
                .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
                .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/slideLayout1.xml"/>'
                .'</Relationships>';
        }

        $parts['ppt/presProps.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<p:presentationPr xmlns:a="'.self::NS_A.'" xmlns:r="'.self::NS_R.'" xmlns:p="'.self::NS_P.'"/>';
        $parts['ppt/viewProps.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<p:viewPr xmlns:a="'.self::NS_A.'" xmlns:r="'.self::NS_R.'" xmlns:p="'.self::NS_P.'">'
            .'<p:normalViewPr><p:restoredLeft sz="15620"/><p:restoredTop sz="94660"/></p:normalViewPr>'
            .'<p:gridSpacing cx="72008" cy="72008"/></p:viewPr>';
        $parts['ppt/tableStyles.xml'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<a:tblStyleLst xmlns:a="'.self::NS_A.'" def="{5C22544A-7EE6-4342-B048-85BDC9FD1C3A}"/>';

        $path = sys_get_temp_dir().DIRECTORY_SEPARATOR.'echo-pptx-'.bin2hex(random_bytes(8)).'.pptx';

        try {
            $zip = new ZipArchive;

            if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to open a temporary package for the presentation.');
            }

            foreach ($parts as $name => $contents) {
                $zip->addFromString($name, $contents);
            }

            $zip->close();

            $bytes = file_get_contents($path);
        } finally {
            if (is_file($path)) {
                @unlink($path);
            }
        }

        if ($bytes === false || $bytes === '') {
            throw new RuntimeException('The PPTX writer produced no output.');
        }

        return $bytes;
    }

    private function contentTypesXml(int $total): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/ppt/presentation.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.presentation.main+xml"/>'
            .'<Override PartName="/ppt/slideMasters/slideMaster1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideMaster+xml"/>'
            .'<Override PartName="/ppt/slideLayouts/slideLayout1.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slideLayout+xml"/>';

        for ($index = 1; $index <= $total; $index++) {
            $xml .= '<Override PartName="/ppt/slides/slide'.$index.'.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slide+xml"/>';
        }

        return $xml
            .'<Override PartName="/ppt/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>'
            .'<Override PartName="/ppt/presProps.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.presProps+xml"/>'
            .'<Override PartName="/ppt/viewProps.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.viewProps+xml"/>'
            .'<Override PartName="/ppt/tableStyles.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.tableStyles+xml"/>'
            .'<Override PartName="/docProps/core.xml" ContentType="application/vnd.openxmlformats-package.core-properties+xml"/>'
            .'<Override PartName="/docProps/app.xml" ContentType="application/vnd.openxmlformats-officedocument.extended-properties+xml"/>'
            .'</Types>';
    }

    private function packageRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="ppt/presentation.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/package/2006/relationships/metadata/core-properties" Target="docProps/core.xml"/>'
            .'<Relationship Id="rId3" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/extended-properties" Target="docProps/app.xml"/>'
            .'</Relationships>';
    }

    private function coreXml(string $title, string $company, string $created): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<cp:coreProperties xmlns:cp="http://schemas.openxmlformats.org/package/2006/metadata/core-properties" xmlns:dc="http://purl.org/dc/elements/1.1/" xmlns:dcterms="http://purl.org/dc/terms/" xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance">'
            .'<dc:title>'.$title.'</dc:title>'
            .'<dc:creator>Echo AI</dc:creator>'
            .'<cp:lastModifiedBy>Echo AI</cp:lastModifiedBy>'
            .'<dcterms:created xsi:type="dcterms:W3CDTF">'.$created.'</dcterms:created>'
            .'<dcterms:modified xsi:type="dcterms:W3CDTF">'.$created.'</dcterms:modified>'
            .'</cp:coreProperties>';
    }

    private function appXml(int $total, string $company): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Properties xmlns="http://schemas.openxmlformats.org/officeDocument/2006/extended-properties" xmlns:vt="http://schemas.openxmlformats.org/officeDocument/2006/docPropsVTypes">'
            .'<Application>Echo AI</Application>'
            .'<PresentationFormat>Widescreen</PresentationFormat>'
            .'<Slides>'.$total.'</Slides>'
            .'<Notes>0</Notes>'
            .'<HiddenSlides>0</HiddenSlides>'
            .'<Company>'.$company.'</Company>'
            .'<AppVersion>16.0000</AppVersion>'
            .'</Properties>';
    }

    private function presentationXml(int $total): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<p:presentation xmlns:a="'.self::NS_A.'" xmlns:r="'.self::NS_R.'" xmlns:p="'.self::NS_P.'">'
            .'<p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rId1"/></p:sldMasterIdLst>'
            .'<p:sldIdLst>';

        for ($index = 1; $index <= $total; $index++) {
            $xml .= '<p:sldId id="'.(255 + $index).'" r:id="rId'.($index + 1).'"/>';
        }

        return $xml
            .'</p:sldIdLst>'
            .'<p:sldSz cx="'.self::SLIDE_WIDTH.'" cy="'.self::SLIDE_HEIGHT.'"/>'
            .'<p:notesSz cx="6858000" cy="9144000"/>'
            .'</p:presentation>';
    }

    private function presentationRelsXml(int $total): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideMaster" Target="slideMasters/slideMaster1.xml"/>';

        for ($index = 1; $index <= $total; $index++) {
            $xml .= '<Relationship Id="rId'.($index + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slide" Target="slides/slide'.$index.'.xml"/>';
        }

        $next = $total + 2;

        return $xml
            .'<Relationship Id="rId'.$next.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/presProps" Target="presProps.xml"/>'
            .'<Relationship Id="rId'.($next + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/viewProps" Target="viewProps.xml"/>'
            .'<Relationship Id="rId'.($next + 2).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/theme" Target="theme/theme1.xml"/>'
            .'<Relationship Id="rId'.($next + 3).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/tableStyles" Target="tableStyles.xml"/>'
            .'</Relationships>';
    }

    private function slideMasterXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<p:sldMaster xmlns:a="'.self::NS_A.'" xmlns:r="'.self::NS_R.'" xmlns:p="'.self::NS_P.'">'
            .'<p:cSld>'
            .'<p:bg><p:bgPr><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill><a:effectLst/></p:bgPr></p:bg>'
            .'<p:spTree>'.$this->emptyTree().'</p:spTree>'
            .'</p:cSld>'
            .'<p:clrMap bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2" accent1="accent1" accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6" hlink="hlink" folHlink="folHlink"/>'
            .'<p:sldLayoutIdLst><p:sldLayoutId id="2147483649" r:id="rId1"/></p:sldLayoutIdLst>'
            .'<p:txStyles>'
            .'<p:titleStyle><a:lvl1pPr algn="l"><a:defRPr sz="3200" b="1"/></a:lvl1pPr></p:titleStyle>'
            .'<p:bodyStyle><a:lvl1pPr marL="0" indent="0"><a:defRPr sz="1600"/></a:lvl1pPr></p:bodyStyle>'
            .'<p:otherStyle><a:lvl1pPr><a:defRPr sz="1200"/></a:lvl1pPr></p:otherStyle>'
            .'</p:txStyles>'
            .'</p:sldMaster>';
    }

    private function slideLayoutXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<p:sldLayout xmlns:a="'.self::NS_A.'" xmlns:r="'.self::NS_R.'" xmlns:p="'.self::NS_P.'" type="blank" preserve="1">'
            .'<p:cSld name="Blank"><p:spTree>'.$this->emptyTree().'</p:spTree></p:cSld>'
            .'<p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr>'
            .'</p:sldLayout>';
    }

    private function themeXml(): string
    {
        $line = '<a:ln w="6350" cap="flat" cmpd="sng" algn="ctr"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill><a:prstDash val="solid"/><a:miter lim="800000"/></a:ln>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<a:theme xmlns:a="'.self::NS_A.'" name="Echo"><a:themeElements>'
            .'<a:clrScheme name="Echo">'
            .'<a:dk1><a:srgbClr val="1F2328"/></a:dk1>'
            .'<a:lt1><a:srgbClr val="FFFFFF"/></a:lt1>'
            .'<a:dk2><a:srgbClr val="3F444B"/></a:dk2>'
            .'<a:lt2><a:srgbClr val="F4F2EC"/></a:lt2>'
            .'<a:accent1><a:srgbClr val="B45309"/></a:accent1>'
            .'<a:accent2><a:srgbClr val="1F6F5C"/></a:accent2>'
            .'<a:accent3><a:srgbClr val="3B6EA5"/></a:accent3>'
            .'<a:accent4><a:srgbClr val="8C5A3B"/></a:accent4>'
            .'<a:accent5><a:srgbClr val="6B7280"/></a:accent5>'
            .'<a:accent6><a:srgbClr val="9A9487"/></a:accent6>'
            .'<a:hlink><a:srgbClr val="1F6EA5"/></a:hlink>'
            .'<a:folHlink><a:srgbClr val="6B7280"/></a:folHlink>'
            .'</a:clrScheme>'
            .'<a:fontScheme name="Echo">'
            .'<a:majorFont><a:latin typeface="Georgia"/><a:ea typeface=""/><a:cs typeface=""/></a:majorFont>'
            .'<a:minorFont><a:latin typeface="Calibri"/><a:ea typeface=""/><a:cs typeface=""/></a:minorFont>'
            .'</a:fontScheme>'
            .'<a:fmtScheme name="Echo">'
            .'<a:fillStyleLst>'
            .'<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>'
            .'<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>'
            .'<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>'
            .'</a:fillStyleLst>'
            .'<a:lnStyleLst>'.$line.$line.$line.'</a:lnStyleLst>'
            .'<a:effectStyleLst>'
            .'<a:effectStyle><a:effectLst/></a:effectStyle>'
            .'<a:effectStyle><a:effectLst/></a:effectStyle>'
            .'<a:effectStyle><a:effectLst/></a:effectStyle>'
            .'</a:effectStyleLst>'
            .'<a:bgFillStyleLst>'
            .'<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>'
            .'<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>'
            .'<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>'
            .'</a:bgFillStyleLst>'
            .'</a:fmtScheme>'
            .'</a:themeElements><a:objectDefaults/><a:extraClrSchemeLst/></a:theme>';
    }

    private function escape(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_XML1, 'UTF-8');
    }
}
