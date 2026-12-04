<?php

use App\Models\Season;
use App\Models\Section;
use App\Models\Setting;
use App\Models\User;
use App\Support\AdPolicy;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;

/*
|--------------------------------------------------------------------------
| AdSense page gate
|--------------------------------------------------------------------------
|
| Ads may only appear on the public content pages. These tests pin the ways
| that promise can break:
|
| 1. a student surface (exams, study, lessons, assignments, library, chat)
|    quietly becoming ad-eligible;
| 2. the loader leaking into the HTML of a page that must stay clean;
| 3. a malformed publisher id shipping a broken tag.
|
*/

beforeEach(function (): void {
    config([
        'adsense.enabled' => true,
        'adsense.client' => 'ca-pub-1234567890123456',
        'adsense.slot' => '9876543210',
    ]);

    Setting::flushAllCaches();
});

function adPolicyStudent(): User
{
    $season = Season::factory()->active()->create();
    $section = Section::factory()->forSeason($season)->create();
    $student = User::factory()->create();
    $student->sections()->attach($section->id, ['season_id' => $season->id]);

    return $student;
}

it('allows ads on the public content pages', function (string $path) {
    expect(AdPolicy::allows($path))->toBeTrue();
})->with([
    '/',
    '/about',
    '/how-it-works',
    '/blog/assessment-to-next-lesson',
]);

it('keeps ads off legal and transactional pages', function (string $path) {
    expect(AdPolicy::allows($path))->toBeFalse();
})->with([
    '/shop',
    '/privacy',
    '/terms',
    '/cookies',
]);

it('blocks ads on every student learning surface', function (string $path) {
    expect(AdPolicy::allows($path))->toBeFalse();
})->with([
    'dashboard',
    'activities',
    'exams',
    'exams/12',
    'exams/12/review',
    'study',
    'study/decks/4',
    'study/sessions/9',
    'study/practice/9',
    'courses',
    'courses/3',
    'courses/3/lessons/7',
    'assignments',
    'library',
    'library/2/file',
    'chats',
    'chats/01923456-7890-7123-8456-789012345678',
    'grades',
    'calendar',
    'leaderboard',
    'community',
    'community/u/abc123',
    'ngl',
    'games',
    'games/tower-defense/play/2',
    'support',
    'settings/profile',
    'admin',
    'admin/exams/submissions',
    'api/leaderboard',
]);

it('treats a path with a trailing slash like its canonical form', function () {
    expect(AdPolicy::allows('/about/'))->toBeTrue()
        ->and(AdPolicy::allows('/study/'))->toBeFalse()
        ->and(AdPolicy::allows(''))->toBeTrue();
});

it('renders the adsense loader on a public page', function () {
    $response = $this->get('/about');

    $response->assertOk();

    expect($response->getContent())
        ->toContain('<meta name="ads-eligible" content="yes">')
        ->toContain('adsbygoogle.js?client=ca-pub-1234567890123456');
});

it('renders no adsense loader on an exam page', function () {
    $student = adPolicyStudent();

    $response = actingAs($student)->get('/exams');

    $response->assertOk();

    expect($response->getContent())
        ->not->toContain('adsbygoogle')
        ->toContain('<meta name="ads-eligible" content="no">');

    $response->assertInertia(fn (Assert $page) => $page->where('ads.enabled', false));
});

it('keeps the loader off when ads are not configured', function () {
    config(['adsense.enabled' => false]);

    expect($this->get('/about')->getContent())->not->toContain('adsbygoogle');
});

it('pauses ads when the database kill switch is engaged', function () {
    Setting::setGlobal('adsense.kill_switch', true);

    expect(AdPolicy::enabled())->toBeFalse()
        ->and(AdPolicy::forPath('/about'))->toBeNull();
});

it('never lets the database kill switch turn ads on when the environment switch is off', function () {
    config(['adsense.enabled' => false]);
    Setting::setGlobal('adsense.kill_switch', false);

    expect(AdPolicy::enabled())->toBeFalse();
});

it('fails closed when the database kill switch holds an unexpected value', function () {
    Setting::setGlobal('adsense.kill_switch', 'maybe');

    expect(AdPolicy::killSwitchEngaged())->toBeTrue()
        ->and(AdPolicy::enabled())->toBeFalse();
});

it('refuses loader output without a publisher id', function () {
    config(['adsense.client' => '']);

    expect(AdPolicy::enabled())->toBeFalse()
        ->and(AdPolicy::forPath('/about'))->toBeNull();
});

it('normalises a bare publisher id from ads.txt', function () {
    config(['adsense.client' => 'pub-1234567890123456']);

    expect(AdPolicy::client())->toBe('ca-pub-1234567890123456')
        ->and(AdPolicy::publisherId())->toBe('pub-1234567890123456')
        ->and(AdPolicy::enabled())->toBeTrue();
});

it('disables the loader when the publisher id is malformed', function (string $client) {
    config(['adsense.client' => $client]);

    expect(AdPolicy::client())->toBe('')
        ->and(AdPolicy::enabled())->toBeFalse()
        ->and(AdPolicy::forPath('/about'))->toBeNull();
})->with([
    'ca-pub-nope',
    'ca-pub-123',
    '1234567890123456',
    'ca-pub-12345678901234567',
    'pub-abc',
]);

it('whitelists adsense origins in the CSP only on ad-eligible pages', function () {
    config(['security.csp_mode' => 'enforce']);

    $public = $this->get('/about');
    expect((string) $public->headers->get('Content-Security-Policy'))
        ->toContain('https://pagead2.googlesyndication.com');

    $exam = actingAs(adPolicyStudent())->get('/exams');
    expect((string) $exam->headers->get('Content-Security-Policy'))
        ->not->toContain('googlesyndication');
});
