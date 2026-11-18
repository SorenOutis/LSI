<?php

namespace App\Support;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

class SeasonalTheme
{
    public const DEFAULT_GREETING = 'Happy Holidays';

    private const KEY_ENABLED = 'christmas_theme_enabled';

    private const KEY_SNOW = 'christmas_snow_enabled';

    private const KEY_GREETING = 'christmas_greeting';

    private const KEY_START_DATE = 'christmas_start_date';

    private const KEY_END_DATE = 'christmas_end_date';

    public static function isEnabled(): bool
    {
        return filter_var(Setting::get(self::KEY_ENABLED, false), FILTER_VALIDATE_BOOLEAN);
    }

    public static function isSnowEnabled(): bool
    {
        return filter_var(Setting::get(self::KEY_SNOW, true), FILTER_VALIDATE_BOOLEAN);
    }

    public static function greeting(): string
    {
        $value = trim((string) Setting::get(self::KEY_GREETING, self::DEFAULT_GREETING));

        return $value !== '' ? $value : self::DEFAULT_GREETING;
    }

    public static function startDate(): ?string
    {
        return self::normalizeDate(Setting::get(self::KEY_START_DATE));
    }

    public static function endDate(): ?string
    {
        return self::normalizeDate(Setting::get(self::KEY_END_DATE));
    }

    /**
     * Determine whether the seasonal theme is currently active,
     * respecting both the master toggle and optional inclusive date window.
     */
    public static function isActive(?CarbonInterface $now = null): bool
    {
        if (! self::isEnabled()) {
            return false;
        }

        $today = ($now ?? now())->toDateString();
        $start = self::startDate();
        $end = self::endDate();

        if ($start !== null && $today < $start) {
            return false;
        }

        if ($end !== null && $today > $end) {
            return false;
        }

        return true;
    }

    /**
     * @return array{
     *     christmas_theme_enabled: bool,
     *     christmas_snow_enabled: bool,
     *     christmas_greeting: string,
     *     christmas_start_date: ?string,
     *     christmas_end_date: ?string,
     * }
     */
    public static function formState(): array
    {
        return [
            self::KEY_ENABLED => self::isEnabled(),
            self::KEY_SNOW => self::isSnowEnabled(),
            self::KEY_GREETING => self::greeting(),
            self::KEY_START_DATE => self::startDate(),
            self::KEY_END_DATE => self::endDate(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function save(array $data): void
    {
        Setting::setGlobal(self::KEY_ENABLED, ! empty($data[self::KEY_ENABLED]) ? '1' : '0');
        Setting::setGlobal(self::KEY_SNOW, ($data[self::KEY_SNOW] ?? true) ? '1' : '0');

        $greeting = trim((string) ($data[self::KEY_GREETING] ?? ''));
        Setting::setGlobal(self::KEY_GREETING, $greeting !== '' ? $greeting : self::DEFAULT_GREETING);

        Setting::setGlobal(self::KEY_START_DATE, self::normalizeDate($data[self::KEY_START_DATE] ?? null));
        Setting::setGlobal(self::KEY_END_DATE, self::normalizeDate($data[self::KEY_END_DATE] ?? null));
    }

    /**
     * @return array{
     *     active: bool,
     *     theme: ?string,
     *     snow: bool,
     *     greeting: ?string,
     * }
     */
    public static function sharedProps(?CarbonInterface $now = null): array
    {
        if (! self::isActive($now)) {
            return [
                'active' => false,
                'theme' => null,
                'snow' => false,
                'greeting' => null,
            ];
        }

        return [
            'active' => true,
            'theme' => 'christmas',
            'snow' => self::isSnowEnabled(),
            'greeting' => self::greeting(),
        ];
    }

    private static function normalizeDate(mixed $value): ?string
    {
        if (! is_string($value) && ! $value instanceof CarbonInterface) {
            return null;
        }

        $raw = $value instanceof CarbonInterface ? $value->toDateString() : trim($value);
        if ($raw === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($raw)->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }
}
