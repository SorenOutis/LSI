<?php

use App\Ai\Tools\ReadUrlTool;
use App\Models\User;
use App\Services\WebResearchService;
use Illuminate\Support\Facades\Http;
use Laravel\Ai\Tools\Request;

function webResearchPublicResolver(): Closure
{
    return fn (string $host): array => ['93.184.216.34'];
}

function webResearchDdgHtml(): string
{
    return <<<'HTML'
<html><body>
<div class="result">
    <a class="result__a" href="//duckduckgo.com/l/?uddg=https%3A%2F%2Fexample.com%2Ffrench-revolution&rut=abc">Causes of the French Revolution</a>
    <a class="result__snippet">A clear overview of the political, social, and economic causes.</a>
</div>
<div class="result">
    <a class="result__a" href="https://www.history.com/topics/french-revolution">French Revolution - HISTORY</a>
    <a class="result__snippet">Timeline and key events of the revolution.</a>
</div>
</body></html>
HTML;
}

it('searches the web and returns numbered sources with decoded urls and citations', function () {
    Http::fake([
        'https://html.duckduckgo.com/html/*' => Http::response(webResearchDdgHtml(), 200, ['Content-Type' => 'text/html']),
        'https://en.wikipedia.org/api/rest_v1/page/summary/*' => Http::response([
            'title' => 'French Revolution',
            'description' => 'Revolution in France from 1789 to 1799',
            'extract' => 'The French Revolution was a period of political and societal change in France that began with the Estates General of 1789.',
        ], 200),
        'https://api.crossref.org/works*' => Http::response([
            'message' => ['items' => [[
                'title' => ['The Coming of the French Revolution'],
                'DOI' => '10.1234/frev',
                'URL' => 'https://doi.org/10.1234/frev',
                'author' => [['family' => 'Lefebvre', 'given' => 'Georges']],
                'issued' => ['date-parts' => [[1947]]],
                'container-title' => ['Princeton University Press'],
            ]]],
        ], 200),
        '*' => Http::response('', 404),
    ]);

    $service = new WebResearchService(webResearchPublicResolver());
    $research = $service->research('causes of the French Revolution');
    $brief = $service->brief($research);

    expect($research['sources'])->toHaveCount(4)
        ->and($research['sources'][0]['url'])->toBe('https://example.com/french-revolution')
        ->and($research['sources'][0]['n'])->toBe(1)
        ->and($research['sources'][0]['snippet'])->toContain('political, social, and economic causes')
        ->and($research['sources'][1]['url'])->toBe('https://www.history.com/topics/french-revolution')
        ->and($research['sources'][2]['kind'])->toBe('encyclopedia')
        ->and($research['sources'][3]['kind'])->toBe('academic')
        ->and($research['sources'][3]['url'])->toBe('https://doi.org/10.1234/frev')
        ->and($brief)->toContain('[1] Causes of the French Revolution')
        ->and($brief)->toContain('https://example.com/french-revolution')
        ->and($brief)->toContain('Lefebvre')
        ->and($brief)->toContain('https://doi.org/10.1234/frev');
});

it('falls back to wikipedia external links and scholarly references when search is empty', function () {
    Http::fake([
        'https://html.duckduckgo.com/html/*' => Http::response('', 202),
        'https://en.wikipedia.org/api/rest_v1/page/summary/*' => Http::response([
            'title' => 'French Revolution',
            'description' => 'Revolution in France',
            'extract' => 'The French Revolution began in 1789 and reshaped French society.',
        ], 200),
        'https://en.wikipedia.org/w/api.php*' => Http::response([
            'parse' => ['externallinks' => ['https://www.britannica.com/event/French-Revolution', 'https://www.history.com/topics/french-revolution']],
        ], 200),
        'https://www.britannica.com/event/French-Revolution' => Http::response(
            '<html><head><title>French Revolution | Britannica</title></head><body><nav>Menu</nav><article><h1>French Revolution</h1><p>The Revolution began in 1789 amid a financial crisis. It ended the absolute monarchy and reshaped French society.</p><script>alert(1)</script></article><footer>Footer</footer></body></html>',
            200,
            ['Content-Type' => 'text/html; charset=UTF-8'],
        ),
        'https://www.history.com/topics/french-revolution' => Http::response(
            '<html><head><title>French Revolution: Timeline</title></head><body><main><p>Key events from 1789 to 1799 include the storming of the Bastille and the Reign of Terror, which changed France forever.</p></main></body></html>',
            200,
            ['Content-Type' => 'text/html; charset=UTF-8'],
        ),
        'https://api.crossref.org/works*' => Http::response([
            'message' => ['items' => [[
                'title' => ['Interpreting the French Revolution'],
                'DOI' => '10.5678/furet',
                'URL' => 'https://doi.org/10.5678/furet',
                'author' => [['family' => 'Furet', 'given' => 'Francois']],
                'issued' => ['date-parts' => [[1978]]],
                'container-title' => ['Cambridge University Press'],
            ]]],
        ], 200),
        '*' => Http::response('', 404),
    ]);

    $service = new WebResearchService(webResearchPublicResolver());
    $research = $service->research('French Revolution');
    $brief = $service->brief($research);
    $titles = collect($research['sources'])->pluck('title')->all();

    expect($research['sources'])->toHaveCount(4)
        ->and($research['sources'][1]['url'])->toBe('https://www.britannica.com/event/French-Revolution')
        ->and($research['sources'][1]['excerpt'])->toContain('1789')
        ->and($research['sources'][1]['excerpt'])->not->toContain('Menu')
        ->and($research['sources'][1]['excerpt'])->not->toContain('alert')
        ->and($research['sources'][2]['url'])->toBe('https://www.history.com/topics/french-revolution')
        ->and($titles)->toContain('French Revolution | Britannica')
        ->and($research['sources'][3]['kind'])->toBe('academic')
        ->and($brief)->toContain('https://www.britannica.com/event/French-Revolution');
});

it('reads readable text from a public page and caches the fetch', function () {
    Http::fake([
        'https://example.com/article' => Http::response(
            '<html><head><title>Example article</title></head><body><nav>Navigation</nav><article><h1>Learning science</h1><p>Spaced practice improves long-term retention. Retrieval practice strengthens memory more than rereading does.</p></article><script>alert(1)</script></body></html>',
            200,
            ['Content-Type' => 'text/html; charset=UTF-8'],
        ),
        '*' => Http::response('', 404),
    ]);

    $service = new WebResearchService(webResearchPublicResolver());
    $page = $service->fetchPage('https://example.com/article');
    $again = $service->fetchPage('https://example.com/article');

    expect($page)->not->toBeNull()
        ->and($page['title'])->toBe('Example article')
        ->and($page['text'])->toContain('Spaced practice improves long-term retention.')
        ->and($page['text'])->not->toContain('Navigation')
        ->and($page['text'])->not->toContain('alert')
        ->and($again)->toBe($page);

    Http::assertSentCount(1);
});

it('blocks local, private, and non-http urls before any request', function () {
    Http::fake(['*' => Http::response('', 200)]);

    $service = new WebResearchService(fn (string $host): array => ['10.0.0.5']);

    foreach ([
        'http://127.0.0.1/admin',
        'http://169.254.169.254/latest/meta-data',
        'http://localhost:8080/',
        'http://user:pass@example.com/',
        'file:///etc/passwd',
        'http://printer.local/',
        'http://service.internal/',
        'http://10.0.0.1/',
    ] as $url) {
        expect($service->isSafeUrl($url))->toBeFalse()
            ->and($service->fetchPage($url))->toBeNull();
    }

    expect($service->isSafeUrl('http://example.com/private-host'))->toBeFalse();
    Http::assertNothingSent();
});

it('restricts read_url to admins and refuses unsafe urls', function () {
    Http::fake(['*' => Http::response('', 404)]);
    $this->app->instance(WebResearchService::class, new WebResearchService(webResearchPublicResolver()));

    $this->actingAs(User::factory()->create());
    expect((string) (new ReadUrlTool)->handle(new Request(['url' => 'https://example.com'])))->toContain('Only admins');

    $this->actingAs(User::factory()->admin()->create());
    $result = (string) (new ReadUrlTool)->handle(new Request(['url' => 'http://127.0.0.1/secret']));

    expect($result)->toContain('cannot be opened');
    Http::assertNothingSent();
});

it('reads a page through read_url with its title, url, and untrusted fence', function () {
    Http::fake([
        'https://example.com/guide' => Http::response(
            '<html><head><title>Study guide</title></head><body><article><p>The guide explains retrieval practice in three steps. First, read the material; then test yourself; finally, review what you missed.</p></article></body></html>',
            200,
            ['Content-Type' => 'text/html; charset=UTF-8'],
        ),
        '*' => Http::response('', 404),
    ]);

    $this->actingAs(User::factory()->admin()->create());
    $this->app->instance(WebResearchService::class, new WebResearchService(webResearchPublicResolver()));

    $result = (string) (new ReadUrlTool)->handle(new Request(['url' => 'https://example.com/guide']));

    expect($result)->toContain('Study guide')
        ->and($result)->toContain('https://example.com/guide')
        ->and($result)->toContain('retrieval practice in three steps')
        ->and($result)->toContain('BEGIN Web Page Content');
});
