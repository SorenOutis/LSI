<?php

declare(strict_types=1);

namespace App\Services\Documents;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Smalot\PdfParser\Parser;
use Throwable;

/**
 * Converts a rendered office file to PDF with a local LibreOffice install.
 *
 * LibreOffice is spawned out-of-process through an argv array (never a shell
 * string), with a throwaway profile directory per job so concurrent approvals
 * cannot fight over ~/.config. Every scratch file lives under the private
 * storage tmp folder and is deleted even when the conversion fails.
 */
final class LibreOfficePdfConverter implements PdfConverter
{
    /** @var array<string, string> */
    private const FILTERS = [
        'docx' => 'writer_pdf_Export',
        'pptx' => 'impress_pdf_Export',
        'xlsx' => 'calc_pdf_Export',
    ];

    private bool $probed = false;

    private ?string $resolvedBinary = null;

    public function __construct(
        private readonly string $binary = 'soffice',
        private readonly int $timeout = 120,
        private readonly int $lockWait = 20,
        private readonly ?string $workRoot = null,
        private readonly bool $enabled = true,
    ) {}

    public function available(): bool
    {
        return $this->enabled && $this->resolveBinary() !== null;
    }

    public function convert(string $bytes, string $sourceFormat, string $title): string
    {
        $filter = self::FILTERS[$sourceFormat] ?? null;
        if ($filter === null) {
            throw new PdfConversionException('PDF export only supports Word, PowerPoint, and Excel files.');
        }

        $binary = $this->resolveBinary();
        if ($binary === null) {
            throw new PdfConversionException('PDF conversion is not installed on this server.');
        }

        try {
            return Cache::lock('documents:pdf:convert', $this->timeout + 30)
                ->block($this->lockWait, fn (): string => $this->run($binary, $filter, $bytes, $sourceFormat, $title));
        } catch (LockTimeoutException) {
            throw new PdfConversionException('Echo is busy building other PDFs. Try again in a moment.');
        }
    }

    private function run(string $binary, string $filter, string $bytes, string $sourceFormat, string $title): string
    {
        $root = $this->workRoot ?? storage_path('app/private/tmp/documents');
        $directory = rtrim($root, '\\/').DIRECTORY_SEPARATOR.Str::uuid7()->toString();
        $input = $directory.DIRECTORY_SEPARATOR.'source.'.$sourceFormat;
        $outDir = $directory.DIRECTORY_SEPARATOR.'out';
        $profile = $directory.DIRECTORY_SEPARATOR.'profile';

        try {
            foreach ([$directory, $outDir, $profile] as $path) {
                File::ensureDirectoryExists($path, 0700);
            }

            File::put($input, $bytes);

            $command = [
                $binary,
                '--headless',
                '--norestore',
                '--nodefault',
                '--nofirststartwizard',
                '--nolockcheck',
                '--nologo',
                '-env:UserInstallation='.$this->fileUri($profile),
                '--convert-to', 'pdf:'.$filter,
                '--outdir', $outDir,
                $input,
            ];

            $started = microtime(true);
            $result = $this->execute($command, $directory);
            $elapsed = round(microtime(true) - $started, 2);

            if ($result['exit'] !== 0) {
                Log::error('documents.pdf.failed', [
                    'title' => $title,
                    'exit_code' => $result['exit'],
                    'stderr' => mb_substr($result['stderr'], 0, 500),
                ]);

                throw new PdfConversionException('The PDF converter failed. The Word file is still available.');
            }

            $output = $outDir.DIRECTORY_SEPARATOR.'source.pdf';
            if (! File::exists($output)) {
                Log::error('documents.pdf.failed', ['title' => $title, 'reason' => 'missing_output']);

                throw new PdfConversionException('The PDF converter produced no file. The Word file is still available.');
            }

            $pdf = (string) File::get($output);
            $pages = $this->pageCount($pdf);

            Log::info('documents.pdf.converted', [
                'title' => $title,
                'source' => $sourceFormat,
                'pages' => $pages,
                'bytes' => strlen($pdf),
                'seconds' => $elapsed,
            ]);

            return $pdf;
        } finally {
            File::deleteDirectory($directory);
        }
    }

    /**
     * @param  list<string>  $command
     * @return array{exit: int, stdout: string, stderr: string}
     */
    private function execute(array $command, string $cwd): array
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $process = proc_open($command, $descriptors, $pipes, $cwd, $this->environment($cwd));

        if (! is_resource($process)) {
            throw new PdfConversionException('The PDF converter could not start.');
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $exit = -1;
        $started = microtime(true);

        while (true) {
            $status = proc_get_status($process);
            $stdout .= (string) stream_get_contents($pipes[1]);
            $stderr .= (string) stream_get_contents($pipes[2]);

            if (! $status['running']) {
                $exit = (int) $status['exitcode'];
                break;
            }

            if (microtime(true) - $started > $this->timeout) {
                proc_terminate($process, 9);
                proc_close($process);
                fclose($pipes[1]);
                fclose($pipes[2]);

                throw new PdfConversionException('The PDF converter timed out.');
            }

            usleep(20000);
        }

        $stdout .= (string) stream_get_contents($pipes[1]);
        $stderr .= (string) stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        proc_close($process);

        return ['exit' => $exit, 'stdout' => $stdout, 'stderr' => $stderr];
    }

    /**
     * The child never inherits the web server's environment: LibreOffice only
     * needs a PATH and a throwaway HOME for its own config.
     *
     * @return array<string, string>
     */
    private function environment(string $home): array
    {
        return [
            'PATH' => (string) (getenv('PATH') ?: '/usr/local/bin:/usr/bin:/bin'),
            'HOME' => $home,
            'TMPDIR' => $home,
            'TMP' => $home,
            'TEMP' => $home,
            'LANG' => 'C.UTF-8',
            'SAL_USE_VCLPLUGIN' => 'svp',
        ];
    }

    private function pageCount(string $pdf): int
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

    private function fileUri(string $path): string
    {
        return 'file:///'.ltrim(str_replace('\\', '/', $path), '/');
    }

    private function resolveBinary(): ?string
    {
        if ($this->probed) {
            return $this->resolvedBinary;
        }

        $this->probed = true;

        foreach ($this->candidates() as $candidate) {
            if (is_file($candidate) && is_executable($candidate)) {
                $this->resolvedBinary = $candidate;

                break;
            }
        }

        return $this->resolvedBinary;
    }

    /**
     * @return list<string>
     */
    private function candidates(): array
    {
        $binary = trim($this->binary);
        $candidates = [];

        if ($binary !== '') {
            if (str_contains($binary, '/') || str_contains($binary, '\\')) {
                $candidates[] = $binary;
            } else {
                foreach (explode(PATH_SEPARATOR, (string) getenv('PATH')) as $directory) {
                    if ($directory !== '') {
                        $candidates[] = rtrim($directory, '\\/').DIRECTORY_SEPARATOR.$binary;
                    }
                }
            }
        }

        return array_values(array_unique([...$candidates, ...$this->wellKnownBinaries()]));
    }

    /**
     * @return list<string>
     */
    private function wellKnownBinaries(): array
    {
        return PHP_OS_FAMILY === 'Windows'
            ? [
                'C:\\Program Files\\LibreOffice\\program\\soffice.exe',
                'C:\\Program Files (x86)\\LibreOffice\\program\\soffice.exe',
            ]
            : [
                '/usr/bin/soffice',
                '/usr/local/bin/soffice',
                '/usr/lib/libreoffice/program/soffice',
                '/opt/libreoffice/program/soffice',
            ];
    }
}
