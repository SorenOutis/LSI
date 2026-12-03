<?php

namespace App\Support;

/**
 * Which requests may carry Google AdSense units.
 *
 * Ads are limited to the public content pages a signed-out visitor can reach:
 * the home page, About, How It Works, and blog articles. Legal pages and the
 * shop are deliberately excluded: Google treats low-content and transactional
 * screens as poor inventory, and an ad next to a policy or a checkout invites
 * the wrong click.
 *
 * This class is the real gate: resources/views/app.blade.php only emits the
 * adsbygoogle loader when forPath() returns a value, and SecurityHeaders only
 * whitelists the AdSense origins for those same requests. The AdSense
 * dashboard's page exclusions are a weaker second copy of this list: they only
 * steer Auto ads, they do not survive a client-side route change, and they do
 * not apply to manual units.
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
        '/blog/*',
    ];

    /**
     * The shape AdSense expects in the loader query string.
     */
    private const CLIENT_PATTERN = '/^ca-pub-\d{16}$/';

    /**
     * Whether ads are switched on and configured with a usable publisher id.
     */
    public static function enabled(): bool
    {
        return (bool) config('adsense.enabled', false) && self::client() !== '';
    }

    /**
     * The publisher id exactly as configured, before normalisation.
     *
     * Used by `php artisan adsense:check` so a typo is reported instead of
     * being silently treated as "ads off".
     */
    public static function configuredClient(): string
    {
        return trim((string) config('adsense.client', ''));
    }

    /**
     * The publisher id in the `ca-pub-...` form the loader needs.
     *
     * A bare `pub-...` id (the form used in ads.txt) is normalised. Anything
     * else returns an empty string, which disables the loader: shipping a
     * malformed client would silently serve nothing at best.
     */
    public static function client(): string
    {
        $client = self::configuredClient();

        if (preg_match('/^pub-\d{16}$/', $client) === 1) {
            $client = 'ca-'.$client;
        }

        return self::isValidClient($client) ? $client : '';
    }

    /**
     * Whether a value is a well-formed `ca-pub-...` loader id.
     */
    public static function isValidClient(string $client): bool
    {
        return preg_match(self::CLIENT_PATTERN, $client) === 1;
    }

    /**
     * The `pub-...` id used by public/ads.txt.
     */
    public static function publisherId(): string
    {
        $client = self::client();

        return $client === '' ? '' : substr($client, 3);
    }

    /**
     * Whether this request path may show ads.
     *
     * Anything unrecognised, including every authenticated page, is denied,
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
