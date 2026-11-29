<?php

declare(strict_types=1);

namespace App\Services\Documents;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Converts a rendered office file through a Gotenberg sidecar.
 *
 * Gotenberg owns LibreOffice in its own container, so a conversion cannot
 * starve the Octane workers of memory and the app image stays small. The
 * service is addressed over the internal compose network only.
 */
final class GotenbergPdfConverter implements PdfConverter
{
    /** @var list<string> */
    private const SOURCE_FORMATS = ['docx', 'pptx', 'xlsx'];

    public function __construct(
        private readonly string $baseUrl,
        private readonly int $timeout = 60,
        private readonly bool $enabled = true,
    ) {}

    /**
     * A configured sidecar is assumed reachable; if it is not, the approval
     * fails with a readable message instead of hiding the feature.
     */
    public function available(): bool
    {
        return $this->enabled && trim($this->baseUrl) !== '';
    }

    public function convert(string $bytes, string $sourceFormat, string $title): string
    {
        if (! $this->available()) {
            throw new PdfConversionException('PDF conversion is not configured on this server.');
        }

        if (! in_array($sourceFormat, self::SOURCE_FORMATS, true)) {
            throw new PdfConversionException('PDF export only supports Word, PowerPoint, and Excel files.');
        }

        $started = microtime(true);

        try {
            $response = Http::timeout(max(5, $this->timeout))
                ->connectTimeout(min(10, max(2, $this->timeout)))
                ->withHeaders(['Accept' => 'application/pdf'])
                ->attach('files', $bytes, 'source.'.$sourceFormat)
                ->post(rtrim($this->baseUrl, '/').'/forms/libreoffice/convert');
        } catch (ConnectionException $exception) {
            $timedOut = preg_match('/timed? ?out|timeout/i', $exception->getMessage()) === 1;

            Log::error('documents.pdf.failed', [
                'title' => $title,
                'driver' => 'gotenberg',
                'reason' => $timedOut ? 'timeout' : 'connection',
                'error' => mb_substr($exception->getMessage(), 0, 300),
            ]);

            throw new PdfConversionException($timedOut
                ? 'Echo could not build the PDF in time. Try again in a moment.'
                : 'The PDF service is not reachable right now. Try again in a moment.');
        }

        if (! $response->successful()) {
            Log::error('documents.pdf.failed', [
                'title' => $title,
                'driver' => 'gotenberg',
                'reason' => 'http_'.$response->status(),
                'body' => mb_substr($response->body(), 0, 300),
            ]);

            throw new PdfConversionException('The PDF service could not read the document. Try again in a moment.');
        }

        $pdf = $response->body();
        $pages = PdfValidator::pageCount($pdf);

        Log::info('documents.pdf.converted', [
            'title' => $title,
            'driver' => 'gotenberg',
            'source' => $sourceFormat,
            'pages' => $pages,
            'bytes' => strlen($pdf),
            'seconds' => round(microtime(true) - $started, 2),
        ]);

        return $pdf;
    }
}
