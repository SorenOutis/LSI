<?php

namespace App\Services;

use App\Models\Course;
use App\Models\CourseCertificate;
use chillerlan\QRCode\Output\QROutputInterface;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * Renders a finalized, personalized course certificate PNG on the server so
 * blank templates and raw authorized signature images are never exposed to
 * student browsers.
 */
class CertificateImageRenderer
{
    public function renderPng(
        CourseCertificate $certificate,
        string $studentName,
        bool $watermarked = false,
        ?string $watermarkText = null,
    ): string {
        $course = $certificate->course;
        $config = $course !== null
            ? $course->normalizedCertificateConfig()
            : Course::defaultCertificateConfig();

        $templateBytes = $this->readStoredImage($course?->certificate_template_image);
        $canvas = $templateBytes !== null ? @imagecreatefromstring($templateBytes) : false;

        if ($canvas instanceof GdImage) {
            $canvas = $this->ensureTrueColor($canvas);
            $this->renderOverlaysOnTemplate($canvas, $certificate, $course, $studentName, $config);
        } else {
            $canvas = $this->renderBuiltInCertificate($certificate, $course, $studentName, $config);
        }

        if ($watermarked) {
            $this->applySlantedWatermark($canvas, trim((string) ($watermarkText ?? 'KOAMISHIN')) ?: 'KOAMISHIN');
        }

        ob_start();
        imagepng($canvas, null, 6);
        $png = (string) ob_get_clean();
        imagedestroy($canvas);

        return $png;
    }

    /**
     * Tile a semi-transparent slanted watermark across unpaid certificate previews
     * so screenshots and crops cannot substitute for a released certificate.
     */
    private function applySlantedWatermark(GdImage $canvas, string $text): void
    {
        $width = imagesx($canvas);
        $height = imagesy($canvas);
        $label = strtoupper($text);
        $angle = 28.0;

        imagealphablending($canvas, true);

        $dark = imagecolorallocatealpha($canvas, 37, 42, 46, 94);
        $light = imagecolorallocatealpha($canvas, 255, 255, 255, 108);
        $centerDark = imagecolorallocatealpha($canvas, 37, 42, 46, 84);
        $centerLight = imagecolorallocatealpha($canvas, 255, 255, 255, 102);

        $fontPath = $this->resolveFont('sans_bold');

        if ($fontPath !== null && function_exists('imagettftext')) {
            $fontSize = max(18.0, $width * 0.022);
            $stepX = (int) max(180, round($width * 0.24));
            $stepY = (int) max(130, round($height * 0.20));
            $row = 0;

            for ($y = (int) (-$height * 0.2); $y < (int) ($height * 1.25); $y += $stepY) {
                $offsetX = ($row % 2 === 1) ? (int) round($stepX / 2) : 0;

                for ($x = (int) (-$width * 0.2) + $offsetX; $x < (int) ($width * 1.2); $x += $stepX) {
                    imagettftext($canvas, $fontSize, $angle, $x + 2, $y + 2, $light, $fontPath, $label);
                    imagettftext($canvas, $fontSize, $angle, $x, $y, $dark, $fontPath, $label);
                }

                $row++;
            }

            // Prominent centered diagonal preview stamp
            $centerLabel = "{$label} · PREVIEW";
            $centerSize = max(28.0, $width * 0.052);
            $bbox = @imagettfbbox($centerSize, $angle, $fontPath, $centerLabel);

            if ($bbox !== false) {
                $minX = min($bbox[0], $bbox[2], $bbox[4], $bbox[6]);
                $maxX = max($bbox[0], $bbox[2], $bbox[4], $bbox[6]);
                $minY = min($bbox[1], $bbox[3], $bbox[5], $bbox[7]);
                $maxY = max($bbox[1], $bbox[3], $bbox[5], $bbox[7]);
                $centerX = (int) round(($width - ($maxX - $minX)) / 2 - $minX);
                $centerY = (int) round(($height - ($maxY - $minY)) / 2 - $minY);

                imagettftext($canvas, $centerSize, $angle, $centerX + 3, $centerY + 3, $centerLight, $fontPath, $centerLabel);
                imagettftext($canvas, $centerSize, $angle, $centerX, $centerY, $centerDark, $fontPath, $centerLabel);
            }

            return;
        }

        // Fallback when no TTF font is installed on the host.
        for ($y = 24; $y < $height; $y += 96) {
            for ($x = 16; $x < $width; $x += 220) {
                imagestring($canvas, 5, $x, $y, $label, $dark);
            }
        }
    }

    /**
     * Read an uploaded certificate asset from private storage first, falling
     * back to the public disk for any legacy uploads created before private
     * storage was enforced.
     */
    private function readStoredImage(?string $path): ?string
    {
        if (! is_string($path) || trim($path) === '') {
            return null;
        }

        $trimmed = ltrim(trim($path), '/');

        if (str_starts_with($trimmed, 'storage/')) {
            $trimmed = substr($trimmed, strlen('storage/'));
        }

        foreach (['local', 'public'] as $disk) {
            if (Storage::disk($disk)->exists($trimmed)) {
                $contents = Storage::disk($disk)->get($trimmed);

                if (is_string($contents) && $contents !== '') {
                    return $contents;
                }
            }
        }

        return null;
    }

    private function ensureTrueColor(GdImage $source): GdImage
    {
        $width = imagesx($source);
        $height = imagesy($source);

        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, true);
        imagesavealpha($canvas, true);
        imagecopy($canvas, $source, 0, 0, 0, 0, $width, $height);
        imagedestroy($source);

        return $canvas;
    }

    /**
     * @param  array<string, mixed>  $config
     */
    private function renderOverlaysOnTemplate(
        GdImage $canvas,
        CourseCertificate $certificate,
        ?Course $course,
        string $studentName,
        array $config,
    ): void {
        $width = imagesx($canvas);
        $height = imagesy($canvas);

        [$r, $g, $b] = $this->parseHexColor((string) ($config['name_color'] ?? '#FFFFFF'));
        $primaryColor = imagecolorallocate($canvas, $r, $g, $b);
        $mutedColor = imagecolorallocatealpha($canvas, $r, $g, $b, 48);

        $serifFont = $this->resolveFont('serif');
        $sansBold = $this->resolveFont('sans_bold');
        $sansRegular = $this->resolveFont('sans');

        // 1. Student Name
        $nameRatio = match ((string) ($config['name_size'] ?? 'md')) {
            'sm' => 0.032,
            'lg' => 0.050,
            'xl' => 0.060,
            default => 0.042,
        };
        $nameFontSize = max(16.0, $width * $nameRatio);
        $nameX = (int) round(($width * (int) ($config['name_x'] ?? 50)) / 100);
        $nameY = (int) round(($height * (int) ($config['name_y'] ?? 50)) / 100);

        $this->drawCenteredText(
            $canvas,
            $studentName,
            $nameX,
            $nameY,
            $nameFontSize,
            $serifFont,
            $primaryColor,
            (int) round($width * 0.82),
        );

        // 2. Course title (drawn here so one shared template serves every course)
        $courseName = trim((string) ($course?->name ?? ($certificate->meta['course_name'] ?? '')));

        if ($courseName !== '') {
            $titleRatio = match ((string) ($config['title_size'] ?? 'md')) {
                'sm' => 0.032,
                'lg' => 0.048,
                'xl' => 0.056,
                default => 0.040,
            };
            $titleFontSize = max(16.0, $width * $titleRatio);
            $titleX = (int) round(($width * (int) ($config['title_x'] ?? 50)) / 100);
            $titleY = (int) round(($height * (int) ($config['title_y'] ?? 66)) / 100);
            [$tr, $tg, $tb] = $this->parseHexColor((string) ($config['title_color'] ?? '#FFFFFF'));

            $this->drawCenteredText(
                $canvas,
                $courseName,
                $titleX,
                $titleY,
                $titleFontSize,
                $sansBold ?? $sansRegular,
                imagecolorallocate($canvas, $tr, $tg, $tb),
                (int) round($width * 0.72),
            );
        }

        // One size preset for the whole bottom line (date, Certificate ID, Verify ID).
        $bottomRatio = match ((string) ($config['code_size'] ?? 'md')) {
            'sm' => 0.0095,
            'lg' => 0.0130,
            'xl' => 0.0145,
            default => 0.0115,
        };
        $bottomFontSize = max(9.5, $width * $bottomRatio);

        // 3. Automatic Date of Completion
        if ((bool) ($config['show_date'] ?? true)) {
            $dateLabel = $certificate->issued_at->format('F j, Y');
            $dateX = (int) round(($width * (int) ($config['date_x'] ?? 35)) / 100);
            $dateY = (int) round(($height * (int) ($config['date_y'] ?? 79)) / 100);

            $this->drawCenteredText(
                $canvas,
                $dateLabel,
                $dateX,
                $dateY,
                $bottomFontSize,
                $sansRegular,
                $primaryColor,
                (int) round($width * 0.17),
            );
        }

        // 4. Authorized Signature image + Printed Name over signature
        $sigX = (int) round(($width * (int) ($config['signature_x'] ?? 74)) / 100);
        $sigY = (int) round(($height * (int) ($config['signature_y'] ?? 82)) / 100);
        $signatoryName = trim((string) ($course?->certificate_signatory_name ?? ''));
        $signatoryTitle = trim((string) ($course?->certificate_signatory_title ?? ''));
        $signatureBytes = $this->readStoredImage($course?->certificate_signature_image);

        if ($signatureBytes !== null) {
            $sigImg = @imagecreatefromstring($signatureBytes);

            if ($sigImg instanceof GdImage) {
                $srcW = imagesx($sigImg);
                $srcH = imagesy($sigImg);

                if ($srcW > 0 && $srcH > 0) {
                    $maxW = max(80, (int) round($width * 0.19));
                    $maxH = max(36, (int) round($height * 0.095));
                    $scale = min($maxW / $srcW, $maxH / $srcH);
                    $dstW = max(1, (int) round($srcW * $scale));
                    $dstH = max(1, (int) round($srcH * $scale));

                    $dstX = (int) round($sigX - ($dstW / 2));
                    // Place signature slightly above the printed name so it reads naturally as signed over printed name
                    $verticalOffset = $signatoryName !== '' ? (int) round($height * 0.042) : (int) round($height * 0.015);
                    $dstY = (int) round($sigY - $dstH - $verticalOffset + ($dstH * 0.35));

                    imagealphablending($canvas, true);
                    imagecopyresampled($canvas, $sigImg, $dstX, $dstY, 0, 0, $dstW, $dstH, $srcW, $srcH);
                }

                imagedestroy($sigImg);
            }
        }

        if ($signatoryName !== '') {
            $sigNameSize = max(11.0, $width * 0.015);
            $this->drawCenteredText(
                $canvas,
                mb_strtoupper($signatoryName),
                $sigX,
                $sigY,
                $sigNameSize,
                $sansBold ?? $sansRegular,
                $primaryColor,
                (int) round($width * 0.32),
            );

            if ($signatoryTitle !== '') {
                $sigTitleSize = max(9.5, $width * 0.0115);
                $this->drawCenteredText(
                    $canvas,
                    $signatoryTitle,
                    $sigX,
                    $sigY - (int) round($height * 0.043),
                    $sigTitleSize,
                    $sansRegular,
                    $mutedColor,
                    (int) round($width * 0.20),
                );
            }
        }

        // 5. Scannable QR Code (lower center by default — cleanly replaces template QR placeholder)
        if ((bool) ($config['show_qr'] ?? true)) {
            $qrCenterX = (int) round(($width * (int) ($config['qr_x'] ?? 50)) / 100);
            $qrCenterY = (int) round(($height * (int) ($config['qr_y'] ?? 83)) / 100);
            $qrPixelSize = max(64, (int) round(($height * (int) ($config['qr_size'] ?? 13)) / 100));

            $this->drawVerificationQrCode($canvas, $certificate, $qrCenterX, $qrCenterY, $qrPixelSize);
        }

        // 6. Certificate ID + optional Verify ID, printed over the template's own label lines
        if ((bool) ($config['show_code'] ?? true)) {
            $codeX = (int) round(($width * (int) ($config['code_x'] ?? 65)) / 100);
            $codeY = (int) round(($height * (int) ($config['code_y'] ?? 79)) / 100);
            $verifyX = (int) round(($width * (int) ($config['verify_x'] ?? 84)) / 100);
            $verifyY = (int) round(($height * (int) ($config['verify_y'] ?? 84)) / 100);

            $this->drawCenteredText(
                $canvas,
                (string) $certificate->certificate_code,
                $codeX,
                $codeY,
                $bottomFontSize,
                $sansRegular,
                $primaryColor,
                (int) round($width * 0.17),
            );

            if ((bool) ($config['show_verify'] ?? false) && filled($certificate->verification_code)) {
                $this->drawCenteredText(
                    $canvas,
                    (string) $certificate->verification_code,
                    $verifyX,
                    $verifyY,
                    $bottomFontSize,
                    $sansRegular,
                    $primaryColor,
                    (int) round($width * 0.20),
                );
            }
        }
    }

    /**
     * Built-in formal dark certificate rendered server-side when no custom
     * template image has been uploaded.
     *
     * @param  array<string, mixed>  $config
     */
    private function renderBuiltInCertificate(
        CourseCertificate $certificate,
        ?Course $course,
        string $studentName,
        array $config,
    ): GdImage {
        $width = 1600;
        $height = 1130;

        $canvas = imagecreatetruecolor($width, $height);
        imagealphablending($canvas, true);
        imagesavealpha($canvas, true);

        $bg = imagecolorallocate($canvas, 17, 24, 39);
        $panel = imagecolorallocate($canvas, 24, 34, 52);
        $borderOuter = imagecolorallocate($canvas, 16, 185, 129);
        $borderInner = imagecolorallocate($canvas, 71, 85, 105);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        $soft = imagecolorallocate($canvas, 203, 213, 225);
        $muted = imagecolorallocate($canvas, 148, 163, 184);

        imagefilledrectangle($canvas, 0, 0, $width, $height, $bg);
        imagefilledrectangle($canvas, 44, 44, $width - 44, $height - 44, $panel);

        imagesetthickness($canvas, 6);
        imagerectangle($canvas, 44, 44, $width - 44, $height - 44, $borderOuter);
        imagesetthickness($canvas, 2);
        imagerectangle($canvas, 66, 66, $width - 66, $height - 66, $borderInner);
        imagesetthickness($canvas, 1);

        $serifFont = $this->resolveFont('serif');
        $sansBold = $this->resolveFont('sans_bold');
        $sansRegular = $this->resolveFont('sans');

        [$r, $g, $b] = $this->parseHexColor((string) ($config['name_color'] ?? '#FFFFFF'));
        $nameColor = ($r + $g + $b) < 180
            ? $white
            : imagecolorallocate($canvas, $r, $g, $b);

        $courseName = (string) ($course?->name ?? ($certificate->meta['course_name'] ?? 'Course'));

        $this->drawCenteredText($canvas, 'CERTIFICATE OF COMPLETION', 800, 195, 24.0, $sansBold ?? $sansRegular, $borderOuter, 1200);
        $this->drawCenteredText($canvas, 'This is proudly presented to', 800, 315, 24.0, $sansRegular, $soft, 1200);
        $this->drawCenteredText($canvas, $studentName, 800, 445, 64.0, $serifFont, $nameColor, 1300);
        imageline($canvas, 380, 505, 1220, 505, $borderInner);
        $this->drawCenteredText($canvas, 'for successfully completing the course', 800, 570, 24.0, $sansRegular, $soft, 1200);
        $this->drawCenteredText($canvas, $courseName, 800, 650, 40.0, $sansBold ?? $sansRegular, $white, 1300);

        // Date of Completion (bottom left)
        imageline($canvas, 220, 915, 620, 915, $borderInner);
        $this->drawCenteredText($canvas, $certificate->issued_at->format('F j, Y'), 420, 888, 22.0, $sansBold ?? $sansRegular, $white, 380);
        $this->drawCenteredText($canvas, 'Date of Completion', 420, 945, 16.0, $sansRegular, $muted, 380);

        // Authorized Signature + Printed Name (bottom right)
        imageline($canvas, 980, 915, 1380, 915, $borderInner);
        $signatoryName = trim((string) ($course?->certificate_signatory_name ?? ''));
        $signatoryTitle = trim((string) ($course?->certificate_signatory_title ?? 'Authorized Signature'));
        $signatureBytes = $this->readStoredImage($course?->certificate_signature_image);

        if ($signatureBytes !== null) {
            $sigImg = @imagecreatefromstring($signatureBytes);

            if ($sigImg instanceof GdImage) {
                $srcW = imagesx($sigImg);
                $srcH = imagesy($sigImg);

                if ($srcW > 0 && $srcH > 0) {
                    $scale = min(300 / $srcW, 110 / $srcH);
                    $dstW = max(1, (int) round($srcW * $scale));
                    $dstH = max(1, (int) round($srcH * $scale));
                    imagecopyresampled($canvas, $sigImg, (int) round(1180 - ($dstW / 2)), (int) round(865 - $dstH), 0, 0, $dstW, $dstH, $srcW, $srcH);
                }

                imagedestroy($sigImg);
            }
        }

        if ($signatoryName !== '') {
            $this->drawCenteredText($canvas, mb_strtoupper($signatoryName), 1180, 888, 20.0, $sansBold ?? $sansRegular, $white, 380);
        }

        $this->drawCenteredText(
            $canvas,
            $signatoryTitle !== '' ? $signatoryTitle : 'Authorized Signature',
            1180,
            945,
            16.0,
            $sansRegular,
            $muted,
            380,
        );

        // Lower-center scannable QR code on built-in certificate
        if ((bool) ($config['show_qr'] ?? true)) {
            $this->drawVerificationQrCode($canvas, $certificate, 800, 885, 138);
        }

        // Footer IDs
        $idParts = ['Certificate ID: '.$certificate->certificate_code];

        if (filled($certificate->verification_code)) {
            $idParts[] = 'Verify ID: '.$certificate->verification_code;
        }

        $this->drawCenteredText($canvas, implode('   |   ', $idParts), 800, 1040, 15.0, $sansRegular, $muted, 1360);

        return $canvas;
    }

    private function drawVerificationQrCode(
        GdImage $canvas,
        CourseCertificate $certificate,
        int $centerX,
        int $centerY,
        int $size,
    ): void {
        $url = filled($certificate->uuid)
            ? route('certificate.public', ['uuid' => $certificate->uuid])
            : route('certificates.verify', ['code' => $certificate->verification_code ?: $certificate->certificate_code]);

        try {
            $options = new QROptions([
                'outputType' => QROutputInterface::GDIMAGE_PNG,
                'outputBase64' => false,
                'scale' => 6,
                'quietzoneSize' => 2,
                'imageTransparent' => false,
            ]);

            $qrPng = (new QRCode($options))->render($url);

            if (! is_string($qrPng) || $qrPng === '') {
                return;
            }

            $qrImg = @imagecreatefromstring($qrPng);

            if (! $qrImg instanceof GdImage) {
                return;
            }

            $pad = max(4, (int) round($size * 0.06));
            $boxSize = $size + ($pad * 2);
            $left = (int) round($centerX - ($boxSize / 2));
            $top = (int) round($centerY - ($boxSize / 2));

            $sampleX = max(0, min(imagesx($canvas) - 1, $centerX));
            $sampleY = max(0, min(imagesy($canvas) - 1, $top - 6));
            $sampleRgb = imagecolorat($canvas, $sampleX, $sampleY);
            $sr = ($sampleRgb >> 16) & 0xFF;
            $sg = ($sampleRgb >> 8) & 0xFF;
            $sb = $sampleRgb & 0xFF;
            $luminance = ($sr + $sg + $sb) / 3;

            if ($luminance > 200) {
                $paperColor = imagecolorallocate($canvas, $sr, $sg, $sb);
                imagefilledrectangle($canvas, $left, $top, $left + $boxSize, $top + $boxSize, $paperColor);

                $qrImg = $this->ensureTrueColor($qrImg);
                $qrW = imagesx($qrImg);
                $qrH = imagesy($qrImg);

                for ($y = 0; $y < $qrH; $y++) {
                    for ($x = 0; $x < $qrW; $x++) {
                        $rgb = imagecolorat($qrImg, $x, $y);
                        $qrR = ($rgb >> 16) & 0xFF;
                        $qrG = ($rgb >> 8) & 0xFF;
                        $qrB = $rgb & 0xFF;

                        if ($qrR > 235 && $qrG > 235 && $qrB > 235) {
                            imagesetpixel($qrImg, $x, $y, $paperColor);
                        }
                    }
                }
            } else {
                $white = imagecolorallocate($canvas, 255, 255, 255);
                imagefilledrectangle($canvas, $left, $top, $left + $boxSize, $top + $boxSize, $white);
            }

            imagecopyresampled(
                $canvas,
                $qrImg,
                $left + $pad,
                $top + $pad,
                0,
                0,
                $size,
                $size,
                imagesx($qrImg),
                imagesy($qrImg),
            );

            imagedestroy($qrImg);
        } catch (\Throwable) {
            // Never fail certificate rendering if QR generation encounters an unexpected error.
        }
    }

    private function drawCenteredText(
        GdImage $canvas,
        string $text,
        int $centerX,
        int $centerY,
        float $fontSize,
        ?string $fontPath,
        int $color,
        int $maxWidth,
    ): void {
        if ($fontPath !== null && function_exists('imagettftext')) {
            $size = $fontSize;

            while ($size > 10.0) {
                $bbox = @imagettfbbox($size, 0, $fontPath, $text);

                if ($bbox === false) {
                    break;
                }

                $textWidth = abs($bbox[4] - $bbox[0]);

                if ($textWidth <= $maxWidth) {
                    break;
                }

                $size -= 1.5;
            }

            $bbox = @imagettfbbox($size, 0, $fontPath, $text);

            if ($bbox !== false) {
                $textWidth = $bbox[4] - $bbox[0];
                $textHeight = $bbox[1] - $bbox[7];
                $x = (int) round($centerX - ($textWidth / 2) - $bbox[0]);
                $y = (int) round($centerY + ($textHeight / 2) - $bbox[1]);

                imagettftext($canvas, $size, 0, $x, $y, $color, $fontPath, $text);

                return;
            }
        }

        // Bitmap fallback if FreeType fonts are unavailable
        $font = 5;
        $textWidth = imagefontwidth($font) * strlen($text);
        $textHeight = imagefontheight($font);
        imagestring(
            $canvas,
            $font,
            max(4, (int) round($centerX - ($textWidth / 2))),
            max(4, (int) round($centerY - ($textHeight / 2))),
            $text,
            $color,
        );
    }

    private function drawRightAlignedText(
        GdImage $canvas,
        string $text,
        int $rightX,
        int $baselineY,
        float $fontSize,
        ?string $fontPath,
        int $color,
    ): void {
        if ($fontPath !== null && function_exists('imagettftext')) {
            $bbox = @imagettfbbox($fontSize, 0, $fontPath, $text);

            if ($bbox !== false) {
                $textWidth = $bbox[4] - $bbox[0];
                $x = max(8, (int) round($rightX - $textWidth - $bbox[0]));
                imagettftext($canvas, $fontSize, 0, $x, $baselineY, $color, $fontPath, $text);

                return;
            }
        }

        $font = 3;
        $textWidth = imagefontwidth($font) * strlen($text);
        imagestring($canvas, $font, max(4, $rightX - $textWidth), max(4, $baselineY - imagefontheight($font)), $text, $color);
    }

    private function resolveFont(string $style): ?string
    {
        $candidates = match ($style) {
            'serif' => [
                resource_path('fonts/certificate-serif-bold.ttf'),
                'C:\\Windows\\Fonts\\georgiab.ttf',
                'C:\\Windows\\Fonts\\timesbd.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSerif-Bold.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSerif-Bold.ttf',
                '/usr/share/fonts/truetype/freefont/FreeSerifBold.ttf',
                '/System/Library/Fonts/Supplemental/Georgia Bold.ttf',
            ],
            'sans_bold' => [
                resource_path('fonts/certificate-sans-bold.ttf'),
                'C:\\Windows\\Fonts\\segoeuib.ttf',
                'C:\\Windows\\Fonts\\arialbd.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSans-Bold.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSans-Bold.ttf',
                '/usr/share/fonts/truetype/freefont/FreeSansBold.ttf',
                '/System/Library/Fonts/Supplemental/Arial Bold.ttf',
            ],
            default => [
                resource_path('fonts/certificate-sans.ttf'),
                'C:\\Windows\\Fonts\\segoeui.ttf',
                'C:\\Windows\\Fonts\\arial.ttf',
                '/usr/share/fonts/truetype/dejavu/DejaVuSans.ttf',
                '/usr/share/fonts/truetype/liberation/LiberationSans-Regular.ttf',
                '/usr/share/fonts/truetype/freefont/FreeSans.ttf',
                '/System/Library/Fonts/Supplemental/Arial.ttf',
            ],
        };

        foreach ($candidates as $path) {
            if (is_file($path) && is_readable($path)) {
                return $path;
            }
        }

        return null;
    }

    /**
     * @return array{0: int, 1: int, 2: int}
     */
    private function parseHexColor(string $hex): array
    {
        $clean = ltrim(trim($hex), '#');

        if (strlen($clean) === 3) {
            $clean = $clean[0].$clean[0].$clean[1].$clean[1].$clean[2].$clean[2];
        }

        if (preg_match('/^[0-9a-fA-F]{6}/', $clean) !== 1) {
            return [255, 255, 255];
        }

        return [
            hexdec(substr($clean, 0, 2)),
            hexdec(substr($clean, 2, 2)),
            hexdec(substr($clean, 4, 2)),
        ];
    }
}
