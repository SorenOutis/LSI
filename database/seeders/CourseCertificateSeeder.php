<?php

namespace Database\Seeders;

use App\Models\Course;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Storage;

/**
 * Gives every catalog course the shared, text-free certificate design and the
 * overlay positions the renderer needs. After seeding, the server draws the
 * student name, course name, date, QR code, Certificate ID and Verify ID on
 * the template — no per-course artwork is required.
 */
class CourseCertificateSeeder extends Seeder
{
    /**
     * Printed name drawn above the Authorized Signature line.
     */
    public const SIGNATORY_NAME = 'Soren Outis';

    /**
     * Role that an earlier seed printed under the name. It is cleared on the
     * next seed so the certificate shows the name alone.
     */
    public const LEGACY_SIGNATORY_TITLE = 'Full Stack Developer & AI Engineer';

    /**
     * Private storage path of the shared certificate template.
     */
    public const TEMPLATE_PATH = 'course-certificates/lsi-certificate-blank.png';

    /**
     * Template shipped with the source code.
     */
    private const TEMPLATE_ASSET = 'seeders/assets/lsi-certificate-blank.png';

    /**
     * Seed the certificate template and overlay settings for every course.
     */
    public function run(): void
    {
        $this->ensureTemplate();

        Course::withoutGlobalScopes()->orderBy('id')->each(function (Course $course): void {
            $existing = is_array($course->certificate_config) ? $course->certificate_config : [];
            $template = trim((string) $course->certificate_template_image);
            $usesSharedTemplate = $template === '' || $template === self::TEMPLATE_PATH;

            $signatoryName = trim((string) $course->certificate_signatory_name);
            $signatoryTitle = trim((string) $course->certificate_signatory_title);
            $hasSignatureImage = trim((string) $course->certificate_signature_image) !== '';

            if ($signatoryTitle === self::LEGACY_SIGNATORY_TITLE) {
                $signatoryTitle = '';
            }

            if ($usesSharedTemplate) {
                if ($signatoryName === self::SIGNATORY_NAME && ! $hasSignatureImage) {
                    $signatoryName = '';
                    $signatoryTitle = '';
                }

                $course->forceFill([
                    'certificate_status' => Course::CERTIFICATE_ENABLED,
                    'certificate_signatory_name' => $signatoryName !== '' ? $signatoryName : null,
                    'certificate_signatory_title' => $signatoryTitle !== '' ? $signatoryTitle : null,
                    'certificate_template_image' => self::TEMPLATE_PATH,
                    'certificate_config' => Course::defaultCertificateConfig(),
                ])->save();

                return;
            }

            $course->forceFill([
                'certificate_status' => Course::CERTIFICATE_ENABLED,
                'certificate_signatory_name' => $signatoryName !== '' ? $signatoryName : null,
                'certificate_signatory_title' => $signatoryTitle !== '' ? $signatoryTitle : null,
                'certificate_template_image' => $template,
                'certificate_config' => array_replace(Course::defaultCertificateConfig(), $existing),
            ])->save();
        });
    }

    /**
     * Copy the shipped template into private storage whenever missing or updated.
     */
    private function ensureTemplate(): void
    {
        $source = database_path(self::TEMPLATE_ASSET);

        if (! is_file($source)) {
            $this->command?->warn('Certificate template asset is missing; skipping the template copy.');

            return;
        }

        $sourceBytes = (string) file_get_contents($source);
        $disk = Storage::disk('local');

        if ($disk->exists(self::TEMPLATE_PATH) && md5((string) $disk->get(self::TEMPLATE_PATH)) === md5($sourceBytes)) {
            return;
        }

        $disk->put(self::TEMPLATE_PATH, $sourceBytes);
    }
}
