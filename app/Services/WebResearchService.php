<?php

declare(strict_types=1);

namespace App\Services;

use Closure;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Live web research for Echo: search the web, read the best pages, and
 * collect academic references so every claim can be cited with a real URL.
 */
final class WebResearchService
{
    private const USER_AGENT = 'LSI-Learning-Platform/1.0 (educational AI assistant; contact@lsi.edu)';

    private const BROWSER_UA = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/124.0 Safari/537.36';

    private const SEARCH_TIMEOUT = 10;

    private const PAGE_TIMEOUT = 8;

    private const MAX_PAGE_BYTES = 2000000;

    private const MAX_PAGE_TEXT = 6000;

    private const CACHE_HOURS = 24;

    /** @var (Closure(string): list<string>)|null */
    private readonly ?Closure $hostResolver;

    /**
     * @param  (Closure(string): list<string>)|null  $hostResolver  Test seam for DNS lookups.
     */
    public function __construct(?Closure $hostResolver = null)
    {
        $this->hostResolver = $hostResolver;
    }

    /**
     * @return array{query: string, retrieved_at: string, sources: list<array{title: string, url: string, domain: string, snippet: string, excerpt: string, kind: string, n: int}>}
     */
    public function research(string $query, int $maxSources = 4): array
    {
        $query = trim(preg_replace('/\s+/u', ' ', $query) ?? $query);
        if ($query === '') {
            return $this->emptyResult('');
        }

        $maxSources = max(2, min($maxSources, 6));
        $key = 'web-research:v3:'.sha1(mb_strtolower($query).'|'.$maxSources);

        return Cache::remember($key, now()->addHours(self::CACHE_HOURS), fn (): array => $this->run($query, $maxSources));
    }

    /**
     * Compact, citable research brief used by tools and exam generation.
     *
     * @param  array{query: string, retrieved_at: string, sources: list<array<string, mixed>>}  $research
     */
    public function brief(array $research, int $limit = 28000): string
    {
        $query = (string) ($research['query'] ?? '');
        $sources = $research['sources'] ?? [];
        $lines = ['WEB RESEARCH - "'.$query.'"', 'Retrieved: '.($research['retrieved_at'] ?? now()->toIso8601String()), ''];

        if ($sources === []) {
            $lines[] = 'No live sources were found for this query.';

            return implode("\n", $lines);
        }

        foreach ($sources as $source) {
            $lines[] = '['.$source['n'].'] '.$source['title'];
            $lines[] = '    URL: '.$source['url'];
            $type = (string) ($source['kind'] ?? 'web');
            $domain = (string) ($source['domain'] ?? '');
            $lines[] = '    Type: '.$type.($domain !== '' ? ' | '.$domain : '');
            $excerpt = trim((string) ($source['excerpt'] ?? ''));
            if ($excerpt === '') {
                $excerpt = trim((string) ($source['snippet'] ?? ''));
            }
            if ($excerpt !== '') {
                $lines[] = '    Excerpt: '.mb_substr(preg_replace('/\s+/u', ' ', $excerpt) ?? $excerpt, 0, 2600);
            }
            $lines[] = '';
        }

        return mb_substr(implode("\n", $lines), 0, $limit);
    }

    /**
     * Fetch and clean one public web page.
     *
     * @return array{url: string, title: string, text: string, retrieved_at: string}|null
     */
    public function fetchPage(string $url): ?array
    {
        $url = trim($url);
        if (! $this->isSafeUrl($url)) {
            return null;
        }

        $cacheKey = 'web-page:v1:'.sha1($url);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $current = $url;

        try {
            for ($hop = 0; $hop < 3; $hop++) {
                $response = Http::withHeaders($this->browserHeaders())
                    ->timeout(self::PAGE_TIMEOUT)
                    ->withoutRedirecting()
                    ->get($current);

                $status = $response->status();
                if ($status >= 300 && $status < 400) {
                    $location = trim((string) $response->header('Location'));
                    if ($location === '') {
                        return null;
                    }
                    $current = $this->resolveUrl($current, $location);
                    if (! $this->isSafeUrl($current)) {
                        return null;
                    }

                    continue;
                }

                if (! $response->successful()) {
                    return null;
                }

                $contentType = strtolower((string) $response->header('Content-Type'));
                if (! str_contains($contentType, 'text/html') && ! str_contains($contentType, 'text/plain')) {
                    return null;
                }

                $body = $response->body();
                if ($body === '' || strlen($body) > self::MAX_PAGE_BYTES) {
                    return null;
                }

                $text = $this->extractText($body);
                if (mb_strlen($text) < 80) {
                    return null;
                }

                $result = [
                    'url' => $current,
                    'title' => $this->titleFromHtml($body) ?: $current,
                    'text' => $text,
                    'retrieved_at' => now()->toIso8601String(),
                ];

                Cache::put($cacheKey, $result, now()->addHour());

                return $result;
            }
        } catch (\Throwable $e) {
            Log::warning('Web page fetch failed: '.$e->getMessage(), ['url' => $url]);
        }

        return null;
    }

    public function isSafeUrl(string $url): bool
    {
        $parts = parse_url($url);
        if (! is_array($parts)) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '') {
            return false;
        }

        if (in_array($host, ['localhost', '127.0.0.1', '0.0.0.0', '::1', '169.254.169.254', 'metadata.google.internal'], true)) {
            return false;
        }

        foreach (['.localhost', '.local', '.internal', '.test'] as $suffix) {
            if (str_ends_with($host, $suffix)) {
                return false;
            }
        }

        $ips = filter_var($host, FILTER_VALIDATE_IP) ? [$host] : $this->resolveHost($host);
        if ($ips === []) {
            return false;
        }

        $flags = FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE;
        foreach ($ips as $ip) {
            if (! filter_var($ip, FILTER_VALIDATE_IP, $flags)) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return list<string>
     */
    private function resolveHost(string $host): array
    {
        if ($this->hostResolver !== null) {
            return array_values(($this->hostResolver)($host));
        }

        $ips = gethostbynamel($host);

        return is_array($ips) ? $ips : [];
    }

    /**
     * @return array{query: string, retrieved_at: string, sources: list<array{title: string, url: string, domain: string, snippet: string, excerpt: string, kind: string, n: int}>}
     */
    private function run(string $query, int $maxSources): array
    {
        $sources = [];

        $webHits = $this->searchWeb($query, $maxSources);
        foreach ($webHits as $hit) {
            $sources[] = $hit + ['kind' => 'web', 'excerpt' => ''];
        }

        $wikipedia = $this->wikipedia($query);
        if ($wikipedia !== null) {
            $duplicate = null;
            foreach ($sources as $index => $source) {
                if (strcasecmp($source['url'], $wikipedia['url']) === 0) {
                    $duplicate = $index;
                    break;
                }
            }

            if ($duplicate !== null) {
                $sources[$duplicate]['kind'] = 'encyclopedia';
                $sources[$duplicate]['title'] = $wikipedia['title'];
                $sources[$duplicate]['snippet'] = $wikipedia['snippet'];
                $sources[$duplicate]['excerpt'] = mb_substr($wikipedia['snippet'], 0, 2500);
            } else {
                $sources[] = $wikipedia + ['kind' => 'encyclopedia', 'excerpt' => mb_substr($wikipedia['snippet'], 0, 2500)];
            }
        }

        if ($wikipedia !== null && count($webHits) < 2) {
            foreach ($this->wikipediaExternalLinks((string) ($wikipedia['article_title'] ?? ''), 2) as $hit) {
                $sources[] = $hit + ['kind' => 'web', 'excerpt' => $hit['excerpt']];
            }
        }

        if ($webHits === [] && $wikipedia === null) {
            foreach ($this->instantAnswer($query) as $hit) {
                $sources[] = $hit + ['kind' => 'web', 'excerpt' => $hit['excerpt']];
            }
        }

        foreach ($this->searchAcademic($query, 3) as $reference) {
            $sources[] = $reference + ['kind' => 'academic', 'excerpt' => $reference['snippet']];
        }

        $sources = $this->dedupe($sources);

        $fetched = 0;
        foreach ($sources as $index => $source) {
            if ($source['kind'] !== 'web' || $fetched >= 2) {
                continue;
            }
            $fetched++;
            $page = $this->fetchPage($source['url']);
            if ($page !== null) {
                $sources[$index]['excerpt'] = mb_substr($page['text'], 0, 2800);
                if ($sources[$index]['title'] === $sources[$index]['url']) {
                    $sources[$index]['title'] = $page['title'];
                }
            }
        }

        $sources = array_slice($sources, 0, $maxSources + 4);
        foreach ($sources as $index => &$source) {
            $source['n'] = $index + 1;
        }
        unset($source);

        return [
            'query' => $query,
            'retrieved_at' => now()->toIso8601String(),
            'sources' => $sources,
        ];
    }

    /**
     * @return list<array{title: string, url: string, domain: string, snippet: string}>
     */
    private function searchWeb(string $query, int $limit): array
    {
        return $this->searchDuckDuckGo($query, $limit);
    }

    /**
     * @return list<array{title: string, url: string, domain: string, snippet: string}>
     */
    private function searchDuckDuckGo(string $query, int $limit): array
    {
        $html = $this->fetchDuckDuckGo($query, 'POST');

        if ($html === null) {
            $html = $this->fetchDuckDuckGo($query, 'GET');
        }

        return $html === null ? [] : $this->parseDuckDuckGo($html, $limit);
    }

    private function fetchDuckDuckGo(string $query, string $method): ?string
    {
        try {
            $request = Http::withHeaders($this->browserHeaders())
                ->timeout(self::SEARCH_TIMEOUT);

            $response = $method === 'POST'
                ? $request->asForm()->post('https://html.duckduckgo.com/html/', ['q' => $query, 'b' => ''])
                : $request->get('https://html.duckduckgo.com/html/', ['q' => $query]);

            return $response->successful() ? $response->body() : null;
        } catch (\Throwable $e) {
            Log::warning('DuckDuckGo '.$method.' search failed: '.$e->getMessage());

            return null;
        }
    }

    /**
     * @return list<array{title: string, url: string, domain: string, snippet: string}>
     */
    private function parseDuckDuckGo(string $html, int $limit): array
    {
        $doc = $this->dom($html);
        if ($doc === null) {
            return [];
        }

        $xpath = new \DOMXPath($doc);
        $links = $xpath->query('//a[contains(concat(" ", normalize-space(@class), " "), " result__a ")]');
        $snippets = $xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " result__snippet ")]');
        if ($links === false || $links->length === 0) {
            return [];
        }

        $hits = [];
        $count = min($links->length, $limit);

        for ($i = 0; $i < $count; $i++) {
            $link = $links->item($i);
            if ($link === null) {
                continue;
            }

            $url = $this->normalizeSearchUrl((string) $link->getAttribute('href'));
            if ($url === null) {
                continue;
            }

            $title = trim(preg_replace('/\s+/u', ' ', $link->textContent) ?? '');
            if ($title === '') {
                $title = $url;
            }

            $snippetNode = $snippets !== false ? $snippets->item($i) : null;
            $snippet = $snippetNode !== null ? trim(preg_replace('/\s+/u', ' ', $snippetNode->textContent) ?? '') : '';

            $hits[] = [
                'title' => $title,
                'url' => $url,
                'domain' => (string) (parse_url($url, PHP_URL_HOST) ?: ''),
                'snippet' => mb_substr($snippet, 0, 400),
            ];
        }

        return $hits;
    }

    private function wikipedia(string $query): ?array
    {
        try {
            $lookup = app(TopicResearchService::class)->lookup($query);
        } catch (\Throwable) {
            return null;
        }

        if ($lookup === null) {
            return null;
        }

        return [
            'title' => 'Wikipedia - '.$lookup['title'],
            'url' => $lookup['url'],
            'domain' => 'en.wikipedia.org',
            'snippet' => mb_substr($lookup['extract'], 0, 1500),
            'article_title' => $lookup['title'],
        ];
    }

    /**
     * @return list<array{title: string, url: string, domain: string, snippet: string, excerpt: string}>
     */
    private function wikipediaExternalLinks(string $title, int $limit): array
    {
        if (trim($title) === '') {
            return [];
        }

        try {
            $response = Http::withHeaders(['User-Agent' => self::USER_AGENT])
                ->timeout(self::SEARCH_TIMEOUT)
                ->get('https://en.wikipedia.org/w/api.php', [
                    'action' => 'parse',
                    'page' => $title,
                    'prop' => 'externallinks',
                    'format' => 'json',
                    'redirects' => 1,
                ]);

            $links = $response->json('parse.externallinks', []);
            if (! is_array($links)) {
                return [];
            }
        } catch (\Throwable $e) {
            Log::warning('Wikipedia external links failed: '.$e->getMessage());

            return [];
        }

        $hits = [];
        foreach ($links as $link) {
            if (count($hits) >= $limit) {
                break;
            }

            $url = trim((string) $link);
            if (! str_starts_with($url, 'http') || $this->isIgnoredExternalHost($url)) {
                continue;
            }

            $page = $this->fetchPage($url);
            if ($page === null) {
                continue;
            }

            $hits[] = [
                'title' => $page['title'],
                'url' => $page['url'],
                'domain' => (string) (parse_url($page['url'], PHP_URL_HOST) ?: ''),
                'snippet' => mb_substr($page['text'], 0, 600),
                'excerpt' => mb_substr($page['text'], 0, 2200),
            ];
        }

        return $hits;
    }

    private function isIgnoredExternalHost(string $url): bool
    {
        $host = strtolower((string) (parse_url($url, PHP_URL_HOST) ?: ''));
        foreach (['wikipedia.org', 'wikimedia.org', 'wikidata.org', 'doi.org', 'jstor.org', 'archive.org', 'books.google', 'youtube.com', 'facebook.com', 'twitter.com', 'x.com', 'instagram.com', 'amazon.com', 'google.com', 'reddit.com'] as $suffix) {
            if ($host === $suffix || str_ends_with($host, '.'.$suffix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<array{title: string, url: string, domain: string, snippet: string, excerpt: string}>
     */
    private function instantAnswer(string $query): array
    {
        try {
            $response = Http::withHeaders(['User-Agent' => self::USER_AGENT])
                ->timeout(self::PAGE_TIMEOUT)
                ->get('https://api.duckduckgo.com/', [
                    'q' => $query,
                    'format' => 'json',
                    'no_html' => 1,
                    'skip_disambig' => 1,
                ]);

            if (! $response->successful()) {
                return [];
            }

            $data = $response->json();
            if (! is_array($data)) {
                return [];
            }
        } catch (\Throwable) {
            return [];
        }

        $hits = [];
        $abstract = trim((string) ($data['AbstractText'] ?? ''));
        $abstractUrl = trim((string) ($data['AbstractURL'] ?? ''));
        if ($abstract !== '' && str_starts_with($abstractUrl, 'http')) {
            $hits[] = [
                'title' => trim((string) ($data['Heading'] ?? '')) ?: $abstractUrl,
                'url' => $abstractUrl,
                'domain' => (string) (parse_url($abstractUrl, PHP_URL_HOST) ?: ''),
                'snippet' => mb_substr($abstract, 0, 600),
                'excerpt' => mb_substr($abstract, 0, 1600),
            ];
        }

        $topics = $data['RelatedTopics'] ?? [];
        if (! is_array($topics)) {
            return $hits;
        }

        foreach ($topics as $topic) {
            if (count($hits) >= 3) {
                break;
            }

            if (isset($topic['Topics']) && is_array($topic['Topics'])) {
                $topic = $topic['Topics'][0] ?? null;
            }

            if (! is_array($topic)) {
                continue;
            }

            $url = trim((string) ($topic['FirstURL'] ?? ''));
            $text = trim((string) ($topic['Text'] ?? ''));
            if ($text === '' || ! str_starts_with($url, 'http')) {
                continue;
            }

            $title = trim((string) strtok($text, ' -')) ?: $text;
            $hits[] = [
                'title' => mb_substr($title, 0, 140),
                'url' => $url,
                'domain' => (string) (parse_url($url, PHP_URL_HOST) ?: ''),
                'snippet' => mb_substr($text, 0, 600),
                'excerpt' => mb_substr($text, 0, 1200),
            ];
        }

        return $hits;
    }

    /**
     * @return list<array{title: string, url: string, domain: string, snippet: string}>
     */
    private function searchAcademic(string $query, int $limit): array
    {
        try {
            $response = Http::withHeaders(['User-Agent' => self::USER_AGENT, 'Accept' => 'application/json'])
                ->timeout(self::SEARCH_TIMEOUT)
                ->get('https://api.crossref.org/works', [
                    'query.bibliographic' => $query,
                    'rows' => $limit,
                    'mailto' => 'contact@lsi.edu',
                ]);

            if (! $response->successful()) {
                return [];
            }

            $items = $response->json('message.items', []);
            if (! is_array($items)) {
                return [];
            }

            $references = [];
            foreach ($items as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $title = trim(preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) ($item['title'][0] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8')) ?? '');
                if ($title === '') {
                    continue;
                }

                $doi = trim((string) ($item['DOI'] ?? ''));
                $crossrefUrl = trim((string) ($item['URL'] ?? ''));
                $url = str_starts_with($crossrefUrl, 'http') ? $crossrefUrl : ($doi !== '' ? 'https://doi.org/'.$doi : '');
                if ($url === '' || ! str_starts_with($url, 'http')) {
                    continue;
                }

                $year = $item['issued']['date-parts'][0][0] ?? null;
                $authors = [];
                foreach (array_slice(is_array($item['author'] ?? null) ? $item['author'] : [], 0, 3) as $author) {
                    $name = trim(($author['family'] ?? '').' '.($author['given'] ?? ''));
                    if ($name !== '') {
                        $authors[] = $name;
                    }
                }

                $container = trim(html_entity_decode(strip_tags((string) ($item['container-title'][0] ?? '')), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
                $citation = trim(implode(', ', $authors).($authors !== [] ? ' ' : '').'('.($year ?: 'n.d.').'). '.$title.($container !== '' ? '. '.$container : '').'.');

                $references[] = [
                    'title' => $title,
                    'url' => $url,
                    'domain' => 'doi.org',
                    'snippet' => $citation,
                ];
            }

            return $references;
        } catch (\Throwable $e) {
            Log::warning('Crossref search failed: '.$e->getMessage());

            return [];
        }
    }

    /**
     * @param  list<array<string, mixed>>  $sources
     * @return list<array<string, mixed>>
     */
    private function dedupe(array $sources): array
    {
        $seen = [];
        $unique = [];

        foreach ($sources as $source) {
            $key = strtolower((string) ($source['url'] ?? ''));
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unique[] = $source;
        }

        return $unique;
    }

    private function normalizeSearchUrl(string $href): ?string
    {
        $href = trim(html_entity_decode($href, ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        if ($href === '') {
            return null;
        }

        if (str_starts_with($href, '//')) {
            $href = 'https:'.$href;
        }

        $parts = parse_url($href);
        if (! is_array($parts)) {
            return null;
        }

        $host = strtolower((string) ($parts['host'] ?? ''));
        if ($host === 'duckduckgo.com' || str_ends_with($host, '.duckduckgo.com')) {
            parse_str((string) ($parts['query'] ?? ''), $query);
            $href = (string) ($query['uddg'] ?? '');
            $parts = parse_url($href);
            if (! is_array($parts)) {
                return null;
            }
            $host = strtolower((string) ($parts['host'] ?? ''));
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true) || $host === '') {
            return null;
        }

        return $href;
    }

    private function resolveUrl(string $base, string $relative): string
    {
        if (preg_match('#^https?://#i', $relative) === 1) {
            return $relative;
        }

        $parts = parse_url($base);
        $scheme = (string) ($parts['scheme'] ?? 'https');
        $host = (string) ($parts['host'] ?? '');
        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        if (str_starts_with($relative, '//')) {
            return $scheme.':'.$relative;
        }

        if (str_starts_with($relative, '/')) {
            return $scheme.'://'.$host.$port.$relative;
        }

        $path = (string) ($parts['path'] ?? '/');
        $directory = substr($path, 0, (int) strrpos($path, '/') + 1) ?: '/';

        return $scheme.'://'.$host.$port.$directory.$relative;
    }

    private function extractText(string $html): string
    {
        $stripped = preg_replace('#<(script|style|noscript|svg|iframe|form|nav|footer|header|aside|template)\b[^>]*>.*?</\1>#is', ' ', $html) ?? $html;
        $doc = $this->dom($stripped);
        if ($doc === null) {
            return '';
        }

        $xpath = new \DOMXPath($doc);
        $node = $xpath->query('//article')->item(0)
            ?? $xpath->query('//main')->item(0)
            ?? $xpath->query('//body')->item(0);

        $text = $node?->textContent ?? strip_tags($stripped);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/\s*\n\s*/u', "\n", $text) ?? $text;
        $text = preg_replace('/\n{3,}/u', "\n\n", $text) ?? $text;

        return trim(mb_substr(trim($text), 0, self::MAX_PAGE_TEXT));
    }

    private function titleFromHtml(string $html): string
    {
        if (preg_match('#<meta[^>]+property=["\']og:title["\'][^>]+content=["\']([^"\']+)["\']#i', $html, $matches) === 1) {
            return trim(html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        if (preg_match('#<title[^>]*>(.*?)</title>#is', $html, $matches) === 1) {
            return trim(html_entity_decode(strip_tags($matches[1]), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
        }

        return '';
    }

    private function dom(string $html): ?\DOMDocument
    {
        if (trim($html) === '') {
            return null;
        }

        $previous = libxml_use_internal_errors(true);
        $doc = new \DOMDocument;
        $loaded = $doc->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        return $loaded ? $doc : null;
    }

    /**
     * @return array<string, string>
     */
    private function browserHeaders(): array
    {
        return [
            'User-Agent' => self::BROWSER_UA,
            'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,*/*;q=0.8',
            'Accept-Language' => 'en-US,en;q=0.9',
        ];
    }

    /**
     * @return array{query: string, retrieved_at: string, sources: list<array<string, mixed>>}
     */
    private function emptyResult(string $query): array
    {
        return ['query' => $query, 'retrieved_at' => now()->toIso8601String(), 'sources' => []];
    }
}
