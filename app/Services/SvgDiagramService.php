<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMNode;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Sanitizes, stores, and embeds self-contained SVG diagrams for lessons.
 *
 * Diagrams are saved on the public disk as `.svg` files and rendered via
 * `<figure><img src="…" alt="…"><figcaption>…</figcaption></figure>` so they
 * remain compatible with the student-facing HTML-only DOMPurify sanitizer.
 */
class SvgDiagramService
{
    public const MAX_BYTES = 65536;

    /**
     * Safe SVG presentation elements permitted inside stored diagrams.
     *
     * @var list<string>
     */
    private const ALLOWED_TAGS = [
        'svg',
        'g',
        'defs',
        'style',
        'title',
        'desc',
        'rect',
        'circle',
        'ellipse',
        'line',
        'polyline',
        'polygon',
        'path',
        'text',
        'tspan',
        'clippath',
        'lineargradient',
        'radialgradient',
        'stop',
        'marker',
        'use',
        'pattern',
        'mask',
    ];

    /**
     * Sanitize raw SVG markup into a safe, self-contained `<svg>` document.
     * Returns null when the input is empty, oversized, malformed, or lacks a valid `<svg>` root.
     */
    public function sanitize(string $rawSvg): ?string
    {
        $trimmed = trim($rawSvg);

        if ($trimmed === '' || strlen($trimmed) > self::MAX_BYTES) {
            return null;
        }

        // Reject DOCTYPE / ENTITY declarations (XXE / billion laughs defense).
        if (preg_match('/<!\s*(DOCTYPE|ENTITY)/i', $trimmed) === 1) {
            return null;
        }

        // Strip XML processing instructions before parsing.
        $trimmed = preg_replace('/<\?.*?\?>/s', '', $trimmed) ?? $trimmed;

        $dom = new DOMDocument('1.0', 'UTF-8');
        $previousErrors = libxml_use_internal_errors(true);

        try {
            $loaded = $dom->loadXML($trimmed, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previousErrors);
        }

        if (! $loaded || ! $dom->documentElement instanceof DOMElement) {
            return null;
        }

        $root = $dom->documentElement;

        if (strtolower($root->localName) !== 'svg') {
            return null;
        }

        if (! $root->hasAttribute('xmlns')) {
            $root->setAttribute('xmlns', 'http://www.w3.org/2000/svg');
        }

        $this->sanitizeNode($root);

        $clean = $dom->saveXML($root);

        if (! is_string($clean) || trim($clean) === '') {
            return null;
        }

        return trim($clean);
    }

    /**
     * Sanitize and store an SVG diagram on the public disk.
     *
     * @return array{path: string, url: string}|null
     */
    public function store(string $rawSvg, string $slugHint = 'diagram', string $directory = 'lesson-diagrams'): ?array
    {
        $clean = $this->sanitize($rawSvg);

        if ($clean === null) {
            return null;
        }

        $slug = Str::slug(Str::limit($slugHint, 48, '')) ?: 'diagram';
        $dir = trim($directory, '/') ?: 'lesson-diagrams';
        $filename = $slug.'-'.Str::lower(Str::random(8)).'.svg';
        $path = $dir.'/'.$filename;

        Storage::disk('public')->put($path, $clean, 'public');

        return [
            'path' => $path,
            'url' => '/storage/'.$path,
        ];
    }

    /**
     * Build canonical `<figure>` HTML matching `LessonProse.vue`.
     */
    public function buildFigureHtml(string $src, string $alt, ?string $caption = null): string
    {
        $safeSrc = e(trim($src));
        $safeAlt = e(trim($alt) !== '' ? trim($alt) : 'Lesson diagram');
        $captionText = trim((string) $caption);

        $figcaption = $captionText !== ''
            ? "\n<figcaption>".e($captionText).'</figcaption>'
            : '';

        return "<figure>\n<img src=\"{$safeSrc}\" alt=\"{$safeAlt}\" loading=\"lazy\">{$figcaption}\n</figure>";
    }

    /**
     * Insert one or more `<figure>` blocks into lesson HTML.
     *
     * @param  array<int, array{figure_html: string, after_heading?: ?string}>  $figures
     */
    public function injectIntoHtml(string $html, array $figures): string
    {
        $result = $html;

        foreach ($figures as $figure) {
            $figureHtml = trim((string) ($figure['figure_html'] ?? ''));

            if ($figureHtml === '') {
                continue;
            }

            $afterHeading = trim((string) ($figure['after_heading'] ?? ''));
            $inserted = false;

            if ($afterHeading !== '') {
                $needle = mb_strtolower($afterHeading);
                if (preg_match_all('/<h([2-4])[^>]*>(.*?)<\/h\1>/is', $result, $matches, PREG_OFFSET_CAPTURE)) {
                    foreach ($matches[0] as $idx => $fullMatch) {
                        $headingText = mb_strtolower(trim(html_entity_decode(strip_tags($matches[2][$idx][0]), ENT_QUOTES | ENT_HTML5, 'UTF-8')));

                        if ($headingText === $needle || str_contains($headingText, $needle)) {
                            $afterHeadingPos = $fullMatch[1] + strlen($fullMatch[0]);
                            $insertPos = $this->insertionOffsetAfterHeading($result, $afterHeadingPos);
                            $result = substr($result, 0, $insertPos)."\n".$figureHtml."\n".substr($result, $insertPos);
                            $inserted = true;

                            break;
                        }
                    }
                }
            }

            if (! $inserted) {
                // Default: place after the first paragraph of the first H2 section, or append.
                if (preg_match('/<h2[^>]*>.*?<\/h2>/is', $result, $h2Match, PREG_OFFSET_CAPTURE) === 1) {
                    $afterH2Pos = $h2Match[0][1] + strlen($h2Match[0][0]);
                    $insertPos = $this->insertionOffsetAfterHeading($result, $afterH2Pos);
                    $result = substr($result, 0, $insertPos)."\n".$figureHtml."\n".substr($result, $insertPos);
                } else {
                    $result = trim($result) === ''
                        ? $figureHtml
                        : rtrim($result)."\n\n".$figureHtml;
                }
            }
        }

        return trim($result);
    }

    /**
     * Prefer inserting right after the first `</p>` following a heading (before the next heading).
     */
    private function insertionOffsetAfterHeading(string $html, int $afterHeadingPos): int
    {
        $remainder = substr($html, $afterHeadingPos);

        $nextHeadingOffset = null;
        if (preg_match('/<h[2-4][\s>]/i', $remainder, $nextHeading, PREG_OFFSET_CAPTURE) === 1) {
            $nextHeadingOffset = $nextHeading[0][1];
        }

        if (preg_match('/<\/p>/i', $remainder, $pEnd, PREG_OFFSET_CAPTURE) === 1) {
            $afterP = $pEnd[0][1] + strlen($pEnd[0][0]);
            if ($nextHeadingOffset === null || $afterP <= $nextHeadingOffset) {
                return $afterHeadingPos + $afterP;
            }
        }

        return $afterHeadingPos;
    }

    private function sanitizeNode(DOMElement $element): void
    {
        // Clean attributes on the current element.
        $attributesToRemove = [];

        foreach ($element->attributes as $attr) {
            $name = strtolower($attr->name);
            $value = trim($attr->value);

            // Block all event handlers (onload, onclick, onerror, etc.).
            if (str_starts_with($name, 'on')) {
                $attributesToRemove[] = $attr->name;

                continue;
            }

            // Block dangerous URIs or external references in href/xlink:href/src.
            if (in_array($name, ['href', 'xlink:href', 'src'], true)) {
                if (! str_starts_with($value, '#')) {
                    $attributesToRemove[] = $attr->name;
                }

                continue;
            }

            // Block javascript:, data:, or external url(...) in any attribute (e.g. style, fill, filter).
            if (preg_match('/javascript\s*:|vbscript\s*:|data\s*:|url\s*\(\s*[\'"]?\s*(?!#)/i', $value) === 1) {
                $attributesToRemove[] = $attr->name;
            }
        }

        foreach ($attributesToRemove as $attrName) {
            $element->removeAttribute($attrName);
        }

        // Sanitize <style> text content to block @import and external url(...).
        if (strtolower($element->localName) === 'style') {
            $css = $element->textContent;
            $css = preg_replace('/@import\b[^;]*;?/i', '', $css) ?? $css;
            $css = preg_replace('/expression\s*\([^)]*\)/i', '', $css) ?? $css;
            $css = preg_replace('/url\s*\(\s*[\'"]?\s*(?!#)[^)]*\)/i', 'none', $css) ?? $css;
            $element->textContent = $css;

            return;
        }

        // Recursively sanitize child nodes (collect first so removals don't mutate live list).
        $children = [];
        foreach ($element->childNodes as $child) {
            $children[] = $child;
        }

        foreach ($children as $child) {
            if ($child->nodeType === XML_COMMENT_NODE || $child->nodeType === XML_PI_NODE) {
                $element->removeChild($child);

                continue;
            }

            if ($child instanceof DOMElement) {
                $tag = strtolower($child->localName);

                if (! in_array($tag, self::ALLOWED_TAGS, true)) {
                    $element->removeChild($child);

                    continue;
                }

                $this->sanitizeNode($child);
            } elseif (! in_array($child->nodeType, [XML_TEXT_NODE, XML_CDATA_SECTION_NODE], true)) {
                /** @var DOMNode $child */
                $element->removeChild($child);
            }
        }
    }
}
