<?php

namespace App\Support;

use App\Models\Course;
use App\Models\Setting;

class PaymentPricing
{
    public const KEY_COURSE_ACCESS_PRICE_PHP = 'payment_course_access_price_php';

    public const KEY_CERTIFICATE_RELEASE_PRICE_PHP = 'payment_certificate_release_price_php';

    public const KEY_WORKSPACE_SEAT_MONTHLY_PRICE_PHP = 'payment_workspace_seat_monthly_price_php';

    public const KEY_WORKSPACE_SEAT_SEMESTER_PRICE_PHP = 'payment_workspace_seat_semester_price_php';

    public const KEY_SECTION_CERTIFICATE_PAID = 'payment_section_certificate_paid';

    public const KEY_CERTIFICATE_WATERMARK_TEXT = 'payment_certificate_watermark_text';

    public const DEFAULT_COURSE_ACCESS_PRICE_PHP = 499;

    public const DEFAULT_CERTIFICATE_RELEASE_PRICE_PHP = 199;

    public const DEFAULT_WORKSPACE_SEAT_MONTHLY_PRICE_PHP = 49;

    public const DEFAULT_WORKSPACE_SEAT_SEMESTER_PRICE_PHP = 199;

    public static function courseAccessPricePhp(): int
    {
        $fallback = max(1, (int) round(((int) config('services.stripe.course_access_amount', self::DEFAULT_COURSE_ACCESS_PRICE_PHP * 100)) / 100));
        $stored = Setting::getGlobal(self::KEY_COURSE_ACCESS_PRICE_PHP);

        if ($stored !== null && $stored !== '' && is_numeric($stored)) {
            return max(1, (int) $stored);
        }

        return $fallback;
    }

    public static function courseAccessAmountCentavos(): int
    {
        return self::courseAccessPricePhp() * 100;
    }

    public static function courseAccessPriceLabel(): string
    {
        return '₱'.number_format(self::courseAccessPricePhp());
    }

    public static function certificateReleasePricePhp(?Course $course = null): int
    {
        $courseConfig = is_array($course?->certificate_config) ? $course->certificate_config : [];
        $override = $courseConfig['release_price_php'] ?? null;

        if ($override !== null && $override !== '' && is_numeric($override)) {
            return max(0, (int) $override);
        }

        $stored = Setting::getGlobal(self::KEY_CERTIFICATE_RELEASE_PRICE_PHP, self::DEFAULT_CERTIFICATE_RELEASE_PRICE_PHP);

        if ($stored !== null && $stored !== '' && is_numeric($stored)) {
            return max(0, (int) $stored);
        }

        return self::DEFAULT_CERTIFICATE_RELEASE_PRICE_PHP;
    }

    public static function certificateReleaseAmountCentavos(?Course $course = null): int
    {
        return self::certificateReleasePricePhp($course) * 100;
    }

    public static function certificateReleasePriceLabel(?Course $course = null): string
    {
        return '₱'.number_format(self::certificateReleasePricePhp($course));
    }

    public static function workspaceSeatMonthlyPricePhp(): int
    {
        $stored = Setting::getGlobal(self::KEY_WORKSPACE_SEAT_MONTHLY_PRICE_PHP, self::DEFAULT_WORKSPACE_SEAT_MONTHLY_PRICE_PHP);

        if ($stored !== null && $stored !== '' && is_numeric($stored)) {
            return max(1, (int) $stored);
        }

        return self::DEFAULT_WORKSPACE_SEAT_MONTHLY_PRICE_PHP;
    }

    public static function workspaceSeatMonthlyAmountCentavos(): int
    {
        return self::workspaceSeatMonthlyPricePhp() * 100;
    }

    public static function workspaceSeatMonthlyPriceLabel(): string
    {
        return '₱'.number_format(self::workspaceSeatMonthlyPricePhp());
    }

    public static function workspaceSeatSemesterPricePhp(): int
    {
        $stored = Setting::getGlobal(self::KEY_WORKSPACE_SEAT_SEMESTER_PRICE_PHP, self::DEFAULT_WORKSPACE_SEAT_SEMESTER_PRICE_PHP);

        if ($stored !== null && $stored !== '' && is_numeric($stored)) {
            return max(1, (int) $stored);
        }

        return self::DEFAULT_WORKSPACE_SEAT_SEMESTER_PRICE_PHP;
    }

    public static function workspaceSeatSemesterAmountCentavos(): int
    {
        return self::workspaceSeatSemesterPricePhp() * 100;
    }

    public static function workspaceSeatSemesterPriceLabel(): string
    {
        return '₱'.number_format(self::workspaceSeatSemesterPricePhp());
    }

    public static function workspaceSeatTotalPhp(int $seats, string $cycle = 'monthly'): int
    {
        $unitPrice = $cycle === 'semester'
            ? self::workspaceSeatSemesterPricePhp()
            : self::workspaceSeatMonthlyPricePhp();

        return max(1, $seats) * $unitPrice;
    }

    public static function workspaceSeatSemesterSavingsPercent(): int
    {
        $fiveMonths = self::workspaceSeatMonthlyPricePhp() * 5;

        if ($fiveMonths <= 0) {
            return 0;
        }

        return max(0, (int) round((1 - (self::workspaceSeatSemesterPricePhp() / $fiveMonths)) * 100));
    }

    public static function sectionCertificatePaymentRequired(): bool
    {
        $value = Setting::getGlobal(self::KEY_SECTION_CERTIFICATE_PAID, '1');

        return ! in_array($value, ['0', 0, false, 'false'], true);
    }

    public static function watermarkText(): string
    {
        $text = trim((string) Setting::getGlobal(self::KEY_CERTIFICATE_WATERMARK_TEXT, 'KOAMISHIN'));

        return $text !== '' ? $text : 'KOAMISHIN';
    }
}
