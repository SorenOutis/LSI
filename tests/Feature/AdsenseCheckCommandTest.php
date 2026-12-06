<?php

use App\Models\Setting;

beforeEach(function (): void {
    config([
        'adsense.enabled' => true,
        'adsense.client' => 'ca-pub-6819641520484263',
        'adsense.slot' => '9876543210',
    ]);

    Setting::flushAllCaches();
});

it('passes when the client matches the ads.txt record', function () {
    $this->artisan('adsense:check')
        ->expectsOutputToContain('AdSense configuration looks good.')
        ->assertExitCode(0);
});

it('normalises a bare publisher id before comparing ads.txt', function () {
    config(['adsense.client' => 'pub-6819641520484263']);

    $this->artisan('adsense:check')->assertExitCode(0);
});

it('fails when the publisher id is malformed', function () {
    config(['adsense.client' => 'ca-pub-123']);

    $this->artisan('adsense:check')
        ->expectsOutputToContain('ADSENSE_CLIENT_ID is missing or malformed.')
        ->assertExitCode(1);
});

it('fails when ads.txt does not match the configured client', function () {
    config(['adsense.client' => 'ca-pub-1111111111111111']);

    $this->artisan('adsense:check')
        ->expectsOutputToContain('public/ads.txt does not contain the record')
        ->assertExitCode(1);
});

it('passes when AdSense is disabled and unconfigured', function () {
    config([
        'adsense.enabled' => false,
        'adsense.client' => '',
    ]);

    $this->artisan('adsense:check')
        ->expectsOutputToContain('nothing to validate')
        ->assertExitCode(0);
});

it('warns when the database kill switch is engaged', function () {
    Setting::setGlobal('adsense.kill_switch', true);

    $this->artisan('adsense:check')
        ->expectsOutputToContain('Kill switch is engaged')
        ->assertExitCode(0);
});
