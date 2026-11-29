<?php

declare(strict_types=1);

namespace App\Services\Documents;

/**
 * Converts a rendered office file into PDF bytes.
 *
 * Implementations must be safe to call from a web request: they never touch
 * user-supplied paths and always clean up their own scratch files.
 */
interface PdfConverter
{
    /**
     * Whether this server can convert right now (binary installed and enabled).
     */
    public function available(): bool;

    /**
     * @param  string  $bytes  The rendered .docx/.pptx/.xlsx file.
     * @param  string  $sourceFormat  docx, pptx, or xlsx.
     * @param  string  $title  Used for the scratch file name only.
     * @return string PDF bytes.
     *
     * @throws PdfConversionException
     */
    public function convert(string $bytes, string $sourceFormat, string $title): string;
}
