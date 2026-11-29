<?php

use App\Services\Documents\GotenbergPdfConverter;
use App\Services\Documents\LibreOfficePdfConverter;
use App\Services\Documents\PdfConversionException;
use App\Services\Documents\PdfConverter;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * A hand-built one-page PDF, so the converter test never needs LibreOffice or
 * a gotenberg container to prove that a valid response is accepted.
 */
function minimalGotenbergPdf(): string
{
    $content = "BT /F1 12 Tf 20 100 Td (Hello Gotenberg) Tj ET\n";
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 200 200] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
        '<< /Length '.strlen($content)." >>\nstream\n".$content.'endstream',
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];

    $pdf = "%PDF-1.4\n";
    $offsets = [];

    foreach ($objects as $index => $object) {
        $offsets[] = strlen($pdf);
        $pdf .= ($index + 1)." 0 obj\n".$object."\nendobj\n";
    }

    $xref = strlen($pdf);
    $pdf .= 'xref'."\n".'0 '.(count($objects) + 1)."\n"."0000000000 65535 f \n";

    foreach ($offsets as $offset) {
        $pdf .= str_pad((string) $offset, 10, '0', STR_PAD_LEFT)." 00000 n \n";
    }

    $pdf .= 'trailer'."\n".'<< /Size '.(count($objects) + 1).' /Root 1 0 R >>'."\n".
        'startxref'."\n".$xref."\n".'%%EOF'."\n";

    return $pdf;
}

function gotenbergConverter(string $url = 'http://gotenberg:3000', bool $enabled = true): GotenbergPdfConverter
{
    return new GotenbergPdfConverter(baseUrl: $url, timeout: 30, enabled: $enabled);
}

it('posts the rendered file to gotenberg and returns the pdf bytes', function () {
    $pdf = minimalGotenbergPdf();

    Http::fake([
        'gotenberg:3000/forms/libreoffice/convert' => Http::response($pdf, 200, ['Content-Type' => 'application/pdf']),
    ]);

    $converted = gotenbergConverter()->convert('docx-bytes', 'docx', 'Lesson plan');

    expect($converted)->toBe($pdf)
        ->and(gotenbergConverter()->available())->toBeTrue();

    Http::assertSent(function (Request $request) {
        return $request->url() === 'http://gotenberg:3000/forms/libreoffice/convert'
            && $request->hasHeader('Accept', 'application/pdf')
            && str_contains($request->body(), 'source.docx')
            && str_contains($request->body(), 'docx-bytes');
    });
});

it('reports itself unavailable without a url or when the feature is off', function () {
    expect(gotenbergConverter('')->available())->toBeFalse()
        ->and(gotenbergConverter('   ')->available())->toBeFalse()
        ->and(gotenbergConverter('http://gotenberg:3000', false)->available())->toBeFalse();
});

it('rejects unsupported source formats before calling out', function () {
    Http::fake();

    expect(fn () => gotenbergConverter()->convert('csv', 'csv', 'Grades'))
        ->toThrow(PdfConversionException::class, 'PDF export only supports Word, PowerPoint, and Excel files.');

    Http::assertNothingSent();
});

it('surfaces a readable error when gotenberg rejects the document', function () {
    Http::fake([
        'gotenberg:3000/forms/libreoffice/convert' => Http::response('LibreOffice crashed', 500),
    ]);

    expect(fn () => gotenbergConverter()->convert('docx-bytes', 'docx', 'Lesson plan'))
        ->toThrow(PdfConversionException::class, 'The PDF service could not read the document. Try again in a moment.');
});

it('surfaces a readable error when the service is unreachable', function () {
    Http::fake(fn () => throw new ConnectionException('Connection refused'));

    expect(fn () => gotenbergConverter()->convert('docx-bytes', 'docx', 'Lesson plan'))
        ->toThrow(PdfConversionException::class, 'The PDF service is not reachable right now. Try again in a moment.');
});

it('reports a timeout separately from an unreachable service', function () {
    Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out after 60001 milliseconds'));

    expect(fn () => gotenbergConverter()->convert('docx-bytes', 'docx', 'Lesson plan'))
        ->toThrow(PdfConversionException::class, 'Echo could not build the PDF in time. Try again in a moment.');
});

it('rejects a response that is not a pdf', function () {
    Http::fake([
        'gotenberg:3000/forms/libreoffice/convert' => Http::response('<html>oops</html>', 200),
    ]);

    expect(fn () => gotenbergConverter()->convert('docx-bytes', 'docx', 'Lesson plan'))
        ->toThrow(PdfConversionException::class, 'The PDF converter returned an unreadable file.');
});

it('binds the gotenberg converter when a sidecar is configured', function () {
    config(['documents.pdf.gotenberg_url' => 'http://gotenberg:3000']);
    app()->forgetInstance(PdfConverter::class);

    expect(app(PdfConverter::class))->toBeInstanceOf(GotenbergPdfConverter::class);

    config(['documents.pdf.gotenberg_url' => '']);
    app()->forgetInstance(PdfConverter::class);

    expect(app(PdfConverter::class))->toBeInstanceOf(LibreOfficePdfConverter::class);
});
