<?php

namespace App\Console\Commands;

use App\Support\AdPolicy;
use Illuminate\Console\Command;

class CheckAdsenseConfiguration extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'adsense:check';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Validate the AdSense client id, ads.txt record, and slot before enabling ads';

    public function handle(): int
    {
        $enabled = (bool) config('adsense.enabled', false);
        $configured = AdPolicy::configuredClient();
        $client = AdPolicy::client();
        $slot = trim((string) config('adsense.slot', ''));
        $publisherId = AdPolicy::publisherId();
        $expectedRecord = $publisherId === ''
            ? ''
            : 'google.com, '.$publisherId.', DIRECT, f08c47fec0942fa0';
        $adsTxtPath = public_path('ads.txt');
        $adsTxt = is_file($adsTxtPath) ? (string) file_get_contents($adsTxtPath) : '';

        $this->table(['Check', 'Value'], [
            ['ADSENSE_ENABLED', $enabled ? 'true' : 'false'],
            ['ADSENSE_CLIENT_ID', $configured === '' ? '(empty)' : $this->mask($configured)],
            ['Client format', $client === '' ? 'invalid' : 'valid'],
            ['public/ads.txt', is_file($adsTxtPath) ? 'present' : 'missing'],
            ['ads.txt match', $expectedRecord !== '' && str_contains($adsTxt, $expectedRecord) ? 'yes' : 'no'],
            ['ADSENSE_SLOT_ID', $slot === '' ? '(empty)' : $slot],
        ]);

        $this->line('Ad-eligible paths: '.implode(', ', AdPolicy::ALLOWED_PATHS));

        if ($configured === '' && ! $enabled) {
            $this->info('AdSense is disabled and ADSENSE_CLIENT_ID is empty; nothing to validate.');

            return self::SUCCESS;
        }

        if ($configured === '' || $client === '') {
            $this->error('ADSENSE_CLIENT_ID is missing or malformed. Use ca-pub- followed by 16 digits (or pub- followed by 16 digits).');

            return self::FAILURE;
        }

        if (! is_file($adsTxtPath)) {
            $this->error('public/ads.txt is missing.');

            return self::FAILURE;
        }

        if ($expectedRecord === '' || ! str_contains($adsTxt, $expectedRecord)) {
            $this->error("public/ads.txt does not contain the record for {$publisherId}.");

            return self::FAILURE;
        }

        if ($enabled && $slot === '') {
            $this->warn('ADSENSE_SLOT_ID is empty; manual units will not render.');
        }

        $this->info('AdSense configuration looks good.');

        return self::SUCCESS;
    }

    /**
     * Keep the publisher id out of deploy logs while still letting an operator
     * recognise which account is configured.
     */
    private function mask(string $client): string
    {
        return strlen($client) <= 14
            ? $client
            : substr($client, 0, 10).'...'.substr($client, -4);
    }
}
