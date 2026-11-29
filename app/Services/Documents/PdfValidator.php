<?php

declare(strict_types=1);

namespace App\Services\Documents;

use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Checks that a converter really returned a PDF before the file is stored and
 * offered for download. Both converters share this so the accepted output is
 * identical no matter which backend built it.
 */
final class PdfValidator
{
    /**
     * @throws PdfConversionException
     */
    public static function pageCount(string $pdf): int
    {
        if (! str_starts_with($pdf, '%PDF-')) {
            throw new PdfConversionException('The PDF converter returned an unreadable file.');
        }

        try {
            $pages = count((new Parser)->parseContent($pdf)->getPages());
        } catch (Throwable) {
            $pages = 0;
        }

        if ($pages < 1) {
            throw new PdfConversionException('The PDF converter returned an empty document.');
        }

        return $pages;
    }
}
