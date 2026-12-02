<?php

namespace App\Support;

/**
 * Which requests may carry Google AdSense units.
 *
 * Ads are limited to the public pages a signed-out visitor can reach. Every
 * authenticated student surface is excluded — the exam runner, study sessions,
 * lesson and course viewers, assignment submission, the PDF library, and the
 * AI chat — because an ad unit there competes with the work in progress, and a
 * mid-exam refresh costs a student time they cannot get back.
 *
 * This class is the real gate: resources/views/app.blade.php only emits the
 * adsbygoogle loader when forPath() returns a value, and SecurityHeaders only
 * whitelists the AdSense origins for those same requests. The AdSense
 * dashboard's page exclusions are a weaker second copy of this list (they only
 * steer Auto ads), so a page missing here gets no ads even if the dashboard is
 * misconfigured — which is the safe direction to fail.
 */
final class AdPolicy
{
    /**
     * Paths that may render ads.
     *
     * A trailing "/*" also matches every descendant (so `/blog/*` covers each
     * article); every other entry matches that exact path only.
     *
     * @var list<string>
     */
    public const ALLOWED_PATHS = [
        '/',
        '/about',
        '/how-it-works',
        '/shop',
        '/blog/*',
        '/privacy',
        '/terms',
        '/cookies',
    ];

    /**
     * Whether ads are switched on and given a publisher id for this deployment.
     */
    public static function enabled(): bool
    {
        return (bool) config('adsense.enabled', false) && self::client() !== '';
    }

    /**
     * The publisher id (ca-pub-…) the loader script needs.
     */
    public static function client(): string
    {
        return trim((string) config('adsense.client', ''));
    }

    /**
     * Whether this request path may show ads.
     *
     * Anything unrecognised — including every authenticated page — is denied,
     * so a new student surface is ad-free the moment it is routed.
     */
    public static function allows(?string $path): bool
    {
        $path = self::normalize($path);

        foreach (self::ALLOWED_PATHS as $pattern) {
            if (str_ends_with($pattern, '/*')) {
                $prefix = substr($pattern, 0, -2);

                if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                    return true;
                }

                continue;
            }

            if ($path === $pattern) {
                return true;
            }
        }

        return false;
    }

    /**
     * The payload resources/views/app.blade.php needs to emit the ad loader,
     * or null when this request must not load ads at all.
     *
     * @return array{client: string, slot: string}|null
     */
    public static function forPath(?string $path): ?array
    {
        if (! self::enabled() || ! self::allows($path)) {
            return null;
        }

        return [
            'client' => self::client(),
            'slot' => trim((string) config('adsense.slot', '')),
        ];
    }

    /**
     * Normalise a request path to the "/segment" shape ALLOWED_PATHS uses.
     */
    private static function normalize(?string $path): string
    {
        $path = '/'.ltrim((string) $path, '/');

        return $path === '' ? '/' : (string) preg_replace('#/+#', '/', rtrim($path, '/') ?: '/');
    }
}
