<?php

use App\Filament\Pages\AdsenseSettings;
use App\Models\Setting;
use App\Models\User;
use App\Support\AdPolicy;
use Livewire\Livewire;

beforeEach(function (): void {
    config([
        'adsense.enabled' => true,
        'adsense.client' => 'ca-pub-6819641520484263',
        'adsense.slot' => '9876543210',
    ]);

    Setting::flushAllCaches();
});

it('only allows super admins to access AdSense settings', function () {
    $this->actingAs(User::factory()->admin()->create());
    expect(AdsenseSettings::canAccess())->toBeFalse();

    $this->actingAs(User::factory()->create());
    expect(AdsenseSettings::canAccess())->toBeFalse();

    $this->actingAs(User::factory()->superAdmin()->create());
    expect(AdsenseSettings::canAccess())->toBeTrue();
});

it('forbids workspace admins from opening the AdSense settings page', function () {
    $this->actingAs(User::factory()->admin()->create());

    $this->get('/admin/adsense')->assertForbidden();
});

it('renders the effective state and read-only allowlist for super admins', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    $response = $this->get('/admin/adsense');

    $response->assertOk()
        ->assertSee('Effective configuration')
        ->assertSee('Ad loader can emit')
        ->assertSee('Pause all AdSense loading')
        ->assertSee('ca-pub-681...4263')
        ->assertSee('Read-only')
        ->assertSee('/how-it-works');

    expect($response->getContent())->not->toContain('ca-pub-6819641520484263');
});

it('flags attestations older than ninety days as stale', function () {
    Setting::setGlobal('adsense.cmp_verified_at', now()->subDays(120)->format('Y-m-d'));
    Setting::setGlobal('adsense.teen_treatment_verified_at', now()->subDays(10)->format('Y-m-d'));

    $this->actingAs(User::factory()->superAdmin()->create());

    $this->get('/admin/adsense')
        ->assertOk()
        ->assertSee('Stale')
        ->assertSee('Current');
});

it('saves the kill switch and attestations globally and pauses ads', function () {
    $verifiedAt = now()->subDays(10)->format('Y-m-d');
    $teenAt = now()->subDay()->format('Y-m-d');

    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(AdsenseSettings::class)
        ->set('data.kill_switch', true)
        ->set('data.cmp_verified_at', $verifiedAt)
        ->set('data.teen_treatment_verified_at', $teenAt)
        ->call('save')
        ->assertHasNoErrors()
        ->assertNotified('AdSense settings saved');

    expect(Setting::getGlobal('adsense.kill_switch'))->toBeTruthy()
        ->and(Setting::getGlobal('adsense.cmp_verified_at'))->toBe($verifiedAt)
        ->and(Setting::getGlobal('adsense.teen_treatment_verified_at'))->toBe($teenAt)
        ->and(AdPolicy::enabled())->toBeFalse()
        ->and(AdPolicy::forPath('/about'))->toBeNull();

    $this->get('/about')
        ->assertOk()
        ->assertDontSee('adsbygoogle');
});

it('runs the configuration check from the page', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    $component = Livewire::test(AdsenseSettings::class)
        ->call('runCheck')
        ->assertNotified('AdSense check passed');

    expect($component->get('checkPassed'))->toBeTrue()
        ->and($component->get('checkOutput'))->toContain('AdSense configuration looks good.');
});

it('surfaces a failed configuration check without enabling ads', function () {
    config(['adsense.client' => 'ca-pub-1111111111111111']);

    $this->actingAs(User::factory()->superAdmin()->create());

    $component = Livewire::test(AdsenseSettings::class)
        ->call('runCheck')
        ->assertNotified('AdSense check failed');

    expect($component->get('checkPassed'))->toBeFalse()
        ->and($component->get('checkOutput'))->toContain('does not contain the record');
});

it('rejects a future attestation date', function () {
    $this->actingAs(User::factory()->superAdmin()->create());

    Livewire::test(AdsenseSettings::class)
        ->set('data.cmp_verified_at', now()->addDay()->format('Y-m-d'))
        ->call('save')
        ->assertHasFormErrors(['cmp_verified_at']);
});
