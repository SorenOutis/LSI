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

    public const KEY_WORKSPACE_TRIAL_DAYS = 'payment_workspace_trial_days';

    public const KEY_WORKSPACE_TRIAL_MAX_STUDENTS = 'payment_workspace_trial_max_students';

    public const KEY_WORKSPACE_DISCOUNT_3M_PERCENT = 'payment_workspace_discount_3m_percent';

    public const KEY_WORKSPACE_DISCOUNT_6M_PERCENT = 'payment_workspace_discount_6m_percent';

    public const KEY_WORKSPACE_DISCOUNT_12M_PERCENT = 'payment_workspace_discount_12m_percent';

    public const KEY_SECTION_CERTIFICATE_PAID = 'payment_section_certificate_paid';

    public const KEY_CERTIFICATE_WATERMARK_TEXT = 'payment_certificate_watermark_text';

    public const DEFAULT_COURSE_ACCESS_PRICE_PHP = 499;

    public const DEFAULT_CERTIFICATE_RELEASE_PRICE_PHP = 199;

    public const DEFAULT_WORKSPACE_SEAT_MONTHLY_PRICE_PHP = 49;

    public const DEFAULT_WORKSPACE_SEAT_SEMESTER_PRICE_PHP = 199;

    public const DEFAULT_WORKSPACE_TRIAL_DAYS = 14;

    public const DEFAULT_WORKSPACE_TRIAL_MAX_STUDENTS = 35;

    public const DEFAULT_ECHO_AI_DAILY_TOKENS = 50_000;

    public const DEFAULT_ECHO_AI_MONTHLY_TOKENS = 500_000;

    public const DEFAULT_WORKSPACE_DISCOUNT_3M_PERCENT = 10;

    public const DEFAULT_WORKSPACE_DISCOUNT_6M_PERCENT = 18;

    public const DEFAULT_WORKSPACE_DISCOUNT_12M_PERCENT = 25;

    /**
     * Multi-month workspace seat tiers derived from the dynamic monthly base rate.
     *
     * @var array<int, array{discount: int, label: string, tag: ?string}>
     */
    public const WORKSPACE_DURATION_TIERS = [
        1 => ['discount' => 0, 'label' => '1 Month', 'tag' => null],
        3 => ['discount' => 10, 'label' => '3 Months', 'tag' => null],
        6 => ['discount' => 18, 'label' => '6 Months', 'tag' => null],
        12 => ['discount' => 25, 'label' => '12 Months', 'tag' => 'Best Value'],
    ];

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

    public static function workspaceDiscount3mPercent(): int
    {
        $stored = Setting::getGlobal(self::KEY_WORKSPACE_DISCOUNT_3M_PERCENT, self::DEFAULT_WORKSPACE_DISCOUNT_3M_PERCENT);

        if ($stored !== null && $stored !== '' && is_numeric($stored)) {
            return max(0, min(80, (int) $stored));
        }

        return self::DEFAULT_WORKSPACE_DISCOUNT_3M_PERCENT;
    }

    public static function workspaceDiscount6mPercent(): int
    {
        $stored = Setting::getGlobal(self::KEY_WORKSPACE_DISCOUNT_6M_PERCENT, self::DEFAULT_WORKSPACE_DISCOUNT_6M_PERCENT);

        if ($stored !== null && $stored !== '' && is_numeric($stored)) {
            return max(0, min(80, (int) $stored));
        }

        return self::DEFAULT_WORKSPACE_DISCOUNT_6M_PERCENT;
    }

    public static function workspaceDiscount12mPercent(): int
    {
        $stored = Setting::getGlobal(self::KEY_WORKSPACE_DISCOUNT_12M_PERCENT, self::DEFAULT_WORKSPACE_DISCOUNT_12M_PERCENT);

        if ($stored !== null && $stored !== '' && is_numeric($stored)) {
            return max(0, min(80, (int) $stored));
        }

        return self::DEFAULT_WORKSPACE_DISCOUNT_12M_PERCENT;
    }

    public static function normalizeWorkspaceMonths(int $months): int
    {
        return max(1, min(12, $months));
    }

    public static function workspaceDurationDiscountPercent(int $months): int
    {
        $normalized = self::normalizeWorkspaceMonths($months);

        return match (true) {
            $normalized >= 12 => self::workspaceDiscount12mPercent(),
            $normalized >= 6 => self::workspaceDiscount6mPercent(),
            $normalized >= 3 => self::workspaceDiscount3mPercent(),
            default => 0,
        };
    }

    /**
     * @return array{
     *     months: int,
     *     seats: int,
     *     baseMonthlyPhp: int,
     *     discountPercent: int,
     *     effectiveMonthlyPhp: int,
     *     originalTotalPhp: int,
     *     totalPhp: int,
     *     savingsPhp: int,
     *     label: string,
     *     badge: ?string,
     *     tag: ?string
     * }
     */
    public static function workspaceDurationSummary(int $seats, int $months): array
    {
        $normalizedMonths = self::normalizeWorkspaceMonths($months);
        $normalizedSeats = max(1, $seats);
        $baseMonthlyPhp = self::workspaceSeatMonthlyPricePhp();
        $discountPercent = self::workspaceDurationDiscountPercent($normalizedMonths);
        $originalTotalPhp = $normalizedSeats * $baseMonthlyPhp * $normalizedMonths;
        $totalPhp = $discountPercent > 0
            ? max(1, (int) round($originalTotalPhp * (1 - ($discountPercent / 100))))
            : $originalTotalPhp;
        $savingsPhp = max(0, $originalTotalPhp - $totalPhp);
        $effectiveMonthlyPhp = max(1, (int) round($totalPhp / ($normalizedSeats * $normalizedMonths)));
        $tag = match ($normalizedMonths) {
            12 => 'Best Value',
            default => null,
        };

        return [
            'months' => $normalizedMonths,
            'seats' => $normalizedSeats,
            'baseMonthlyPhp' => $baseMonthlyPhp,
            'discountPercent' => $discountPercent,
            'effectiveMonthlyPhp' => $effectiveMonthlyPhp,
            'originalTotalPhp' => $originalTotalPhp,
            'totalPhp' => $totalPhp,
            'savingsPhp' => $savingsPhp,
            'label' => $normalizedMonths === 1 ? '1 Month' : "{$normalizedMonths} Months",
            'badge' => $discountPercent > 0 ? "Save {$discountPercent}%" : null,
            'tag' => $tag,
        ];
    }

    /**
     * @return list<array{
     *     months: int,
     *     seats: int,
     *     baseMonthlyPhp: int,
     *     discountPercent: int,
     *     effectiveMonthlyPhp: int,
     *     originalTotalPhp: int,
     *     totalPhp: int,
     *     savingsPhp: int,
     *     label: string,
     *     badge: ?string,
     *     tag: ?string
     * }>
     */
    public static function workspaceDurationOptions(int $seats): array
    {
        $options = [];
        foreach (array_keys(self::WORKSPACE_DURATION_TIERS) as $months) {
            $options[] = self::workspaceDurationSummary($seats, $months);
        }

        return $options;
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

    public static function workspaceTrialDays(): int
    {
        $stored = Setting::getGlobal(self::KEY_WORKSPACE_TRIAL_DAYS, self::DEFAULT_WORKSPACE_TRIAL_DAYS);

        if ($stored !== null && $stored !== '' && is_numeric($stored)) {
            return max(1, min(90, (int) $stored));
        }

        return self::DEFAULT_WORKSPACE_TRIAL_DAYS;
    }

    public static function workspaceTrialMaxStudents(): int
    {
        $stored = Setting::getGlobal(self::KEY_WORKSPACE_TRIAL_MAX_STUDENTS, self::DEFAULT_WORKSPACE_TRIAL_MAX_STUDENTS);

        if ($stored !== null && $stored !== '' && is_numeric($stored)) {
            return max(5, min(500, (int) $stored));
        }

        return self::DEFAULT_WORKSPACE_TRIAL_MAX_STUDENTS;
    }

    public static function workspaceStudentsPerSeat(): int
    {
        return self::workspaceTrialMaxStudents();
    }

    public static function echoAiDailyTokens(): int
    {
        $stored = Setting::get('ai_budget_daily_tokens', self::DEFAULT_ECHO_AI_DAILY_TOKENS);

        if ($stored !== null && $stored !== '' && is_numeric($stored)) {
            return max(0, (int) $stored);
        }

        return self::DEFAULT_ECHO_AI_DAILY_TOKENS;
    }

    public static function echoAiMonthlyTokens(): int
    {
        $stored = Setting::get('ai_budget_monthly_tokens', self::DEFAULT_ECHO_AI_MONTHLY_TOKENS);

        if ($stored !== null && $stored !== '' && is_numeric($stored)) {
            return max(0, (int) $stored);
        }

        return self::DEFAULT_ECHO_AI_MONTHLY_TOKENS;
    }

    public static function echoAiUsageLimitLabel(): string
    {
        $format = static function (int $tokens): string {
            if ($tokens <= 0) {
                return 'Unlimited';
            }

            if ($tokens >= 1_000_000) {
                return rtrim(rtrim(number_format($tokens / 1_000_000, 1), '0'), '.').'M';
            }

            if ($tokens >= 1_000) {
                return rtrim(rtrim(number_format($tokens / 1_000, 1), '0'), '.').'K';
            }

            return number_format($tokens);
        };

        $daily = self::echoAiDailyTokens();
        $monthly = self::echoAiMonthlyTokens();

        if ($daily <= 0 && $monthly <= 0) {
            return 'Unlimited (configurable)';
        }

        return "{$format($daily)} tokens/day · {$format($monthly)} tokens/month";
    }

    /**
     * @return array<string, mixed>
     */
    public static function welcomeSummary(): array
    {
        return [
            'courseAccessPricePhp' => self::courseAccessPricePhp(),
            'courseAccessPriceLabel' => self::courseAccessPriceLabel(),
            'certificateReleasePricePhp' => self::certificateReleasePricePhp(),
            'certificateReleasePriceLabel' => self::certificateReleasePriceLabel(),
            'sectionCertificatePaymentRequired' => self::sectionCertificatePaymentRequired(),
            'workspaceSeatMonthlyPricePhp' => self::workspaceSeatMonthlyPricePhp(),
            'workspaceSeatMonthlyPriceLabel' => self::workspaceSeatMonthlyPriceLabel(),
            'workspaceSeatSemesterPricePhp' => self::workspaceSeatSemesterPricePhp(),
            'workspaceSeatSemesterPriceLabel' => self::workspaceSeatSemesterPriceLabel(),
            'workspaceSeatSemesterSavingsPercent' => self::workspaceSeatSemesterSavingsPercent(),
            'workspaceDiscount3mPercent' => self::workspaceDiscount3mPercent(),
            'workspaceDiscount6mPercent' => self::workspaceDiscount6mPercent(),
            'workspaceDiscount12mPercent' => self::workspaceDiscount12mPercent(),
            'workspaceDurationOptions' => self::workspaceDurationOptions(1),
            'workspaceTrialDays' => self::workspaceTrialDays(),
            'workspaceTrialMaxStudents' => self::workspaceTrialMaxStudents(),
            'workspaceStudentsPerSeat' => self::workspaceStudentsPerSeat(),
            'echoAiDailyTokens' => self::echoAiDailyTokens(),
            'echoAiMonthlyTokens' => self::echoAiMonthlyTokens(),
            'echoAiUsageLimitLabel' => self::echoAiUsageLimitLabel(),
        ];
    }
}
