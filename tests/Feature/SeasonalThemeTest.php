<?php

use App\Filament\Pages\SeasonalThemeSettings;
use App\Models\Setting;
use App\Models\User;
use App\Support\SeasonalTheme;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

beforeEach(function () {
    Setting::flushAllCaches();
});

it('only allows super admins to access the seasonal theme settings page', function () {
    $this->actingAs(User::factory()->admin()->create());
    expect(SeasonalThemeSettings::canAccess())->toBeFalse();

    $this->actingAs(User::factory()->create());
    expect(SeasonalThemeSettings::canAccess())->toBeFalse();

    $this->actingAs(User::factory()->superAdmin()->create());
    expect(SeasonalThemeSettings::canAccess())->toBeTrue();
});

it('saves seasonal theme settings with optional date scope to the global scope', function () {
    $admin = User::factory()->superAdmin()->create();
    $this->actingAs($admin);

    Livewire::test(SeasonalThemeSettings::class)
        ->set('data.christmas_theme_enabled', true)
        ->set('data.christmas_snow_enabled', true)
        ->set('data.christmas_greeting', 'Merry Christmas!')
        ->set('data.christmas_start_date', '2026-12-01')
        ->set('data.christmas_end_date', '2027-01-05')
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified();

    expect(SeasonalTheme::isEnabled())->toBeTrue()
        ->and(SeasonalTheme::isSnowEnabled())->toBeTrue()
        ->and(SeasonalTheme::greeting())->toBe('Merry Christmas!')
        ->and(SeasonalTheme::startDate())->toBe('2026-12-01')
        ->and(SeasonalTheme::endDate())->toBe('2027-01-05');
});

it('evaluates seasonal theme active state against the inclusive date window', function () {
    SeasonalTheme::save([
        'christmas_theme_enabled' => true,
        'christmas_snow_enabled' => true,
        'christmas_greeting' => 'Happy Holidays',
        'christmas_start_date' => '2026-12-01',
        'christmas_end_date' => '2026-12-31',
    ]);

    expect(SeasonalTheme::isActive(CarbonImmutable::parse('2026-11-30')))->toBeFalse()
        ->and(SeasonalTheme::isActive(CarbonImmutable::parse('2026-12-01')))->toBeTrue()
        ->and(SeasonalTheme::isActive(CarbonImmutable::parse('2026-12-25')))->toBeTrue()
        ->and(SeasonalTheme::isActive(CarbonImmutable::parse('2026-12-31')))->toBeTrue()
        ->and(SeasonalTheme::isActive(CarbonImmutable::parse('2027-01-01')))->toBeFalse();
});

it('shares seasonalTheme props via Inertia when active and inactive', function () {
    $student = User::factory()->create();

    $this->actingAs($student)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('seasonalTheme.active', false)
            ->where('seasonalTheme.theme', null)
            ->where('seasonalTheme.snow', false)
        );

    SeasonalTheme::save([
        'christmas_theme_enabled' => true,
        'christmas_snow_enabled' => true,
        'christmas_greeting' => 'Season’s Greetings',
        'christmas_start_date' => null,
        'christmas_end_date' => null,
    ]);

    $this->actingAs($student)
        ->get('/dashboard')
        ->assertInertia(fn (Assert $page) => $page
            ->where('seasonalTheme.active', true)
            ->where('seasonalTheme.theme', 'christmas')
            ->where('seasonalTheme.snow', true)
            ->where('seasonalTheme.greeting', 'Season’s Greetings')
        );
});
