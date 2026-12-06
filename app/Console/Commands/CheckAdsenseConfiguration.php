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
        $killSwitch = AdPolicy::killSwitchEngaged();
        $adsTxtPresent = AdPolicy::adsTxtPresent();
        $adsTxtMatches = AdPolicy::adsTxtMatches();

        $this->table(['Check', 'Value'], [
            ['ADSENSE_ENABLED', $enabled ? 'true' : 'false'],
            ['Kill switch', $killSwitch ? 'engaged' : 'off'],
            ['Effective', AdPolicy::enabled() ? 'ads on' : 'ads off'],
            ['ADSENSE_CLIENT_ID', $configured === '' ? '(empty)' : AdPolicy::maskedClient()],
            ['Client format', $client === '' ? 'invalid' : 'valid'],
            ['public/ads.txt', $adsTxtPresent ? 'present' : 'missing'],
            ['ads.txt match', $adsTxtMatches ? 'yes' : 'no'],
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

        if (! $adsTxtPresent) {
            $this->error('public/ads.txt is missing.');

            return self::FAILURE;
        }

        if (! $adsTxtMatches) {
            $this->error('public/ads.txt does not contain the record for '.AdPolicy::publisherId().'.');

            return self::FAILURE;
        }

        if ($enabled && $slot === '') {
            $this->warn('ADSENSE_SLOT_ID is empty; manual units will not render.');
        }

        if ($killSwitch) {
            $this->warn('Kill switch is engaged; AdSense loading is paused in the admin panel.');
        }

        $this->info('AdSense configuration looks good.');

        return self::SUCCESS;
    }
}
