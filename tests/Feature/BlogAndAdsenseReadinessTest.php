<?php

use App\Models\User;
use App\Support\AdPolicy;
use App\Support\BlogCatalog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    config([
        'adsense.enabled' => true,
        'adsense.client' => 'ca-pub-6819641520484263',
        'adsense.slot' => '9876543210',
    ]);
});

it('renders the public /blog guides hub with all 9 articles', function (): void {
    $this->get(route('blog.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Blog/Index')
            ->has('articles', 9)
            ->has('categories', 3));
});

it('renders every guide article and returns 404 for unknown slugs', function (): void {
    foreach (BlogCatalog::all() as $article) {
        $this->get('/blog/'.$article['slug'])->assertOk();
    }

    $this->get('/blog/does-not-exist-guide')->assertNotFound();
});

it('includes /blog and every guide article in /sitemap.xml', function (): void {
    $response = $this->get('/sitemap.xml')->assertOk();
    $xml = $response->getContent();

    expect($xml)->toContain('/blog</loc>');

    foreach (BlogCatalog::all() as $article) {
        expect($xml)->toContain('/blog/'.$article['slug'].'</loc>');
    }
});

it('allows AdSense and emits the google-adsense-account meta tag on public blog pages only', function (): void {
    expect(AdPolicy::allows('/blog'))->toBeTrue()
        ->and(AdPolicy::allows('/blog/spaced-repetition-for-exam-retention'))->toBeTrue();

    $this->get('/blog')
        ->assertOk()
        ->assertSee('name="google-adsense-account" content="ca-pub-6819641520484263"', false);

    $this->get('/blog/spaced-repetition-for-exam-retention')
        ->assertOk()
        ->assertSee('name="google-adsense-account" content="ca-pub-6819641520484263"', false);

    $student = User::factory()->create();

    $this->actingAs($student)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('google-adsense-account', false);
});
