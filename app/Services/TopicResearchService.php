<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class TopicResearchService
{
    private const USER_AGENT = 'LSI-Learning-Platform/1.0 (contact@lsi.edu; educational AI assistant)';

    private const TIMEOUT_SECONDS = 8;

    /**
     * Plain-text research for callers that only need a body of facts.
     */
    public function research(string $topic): ?string
    {
        return $this->lookup($topic)['text'] ?? null;
    }

    /**
     * @return array{title: string, description: string, extract: string, url: string, retrieved_at: string, text: string}|null
     */
    public function lookup(string $topic): ?array
    {
        $topic = trim($topic);
        if ($topic === '') {
            return null;
        }

        try {
            $summary = $this->fetchSummary($topic);
            if ($summary !== null) {
                return $summary;
            }

            $bestTitle = $this->searchBestTitle($topic);
            if ($bestTitle !== null && strcasecmp($bestTitle, $topic) !== 0) {
                $summary = $this->fetchSummary($bestTitle);
                if ($summary !== null) {
                    return $summary;
                }
            }

            if ($bestTitle !== null) {
                return $this->fetchExtract($bestTitle);
            }
        } catch (\Throwable $e) {
            Log::warning('Topic research network error: '.$e->getMessage(), [
                'topic' => $topic,
            ]);
        }

        return null;
    }

    /**
     * @return array{title: string, description: string, extract: string, url: string, retrieved_at: string, text: string}|null
     */
    private function fetchSummary(string $title): ?array
    {
        $url = 'https://en.wikipedia.org/api/rest_v1/page/summary/'.rawurlencode($title);
        $response = Http::withHeaders(['User-Agent' => self::USER_AGENT])
            ->timeout(self::TIMEOUT_SECONDS)
            ->get($url);

        if (! $response->successful()) {
            return null;
        }

        $data = $response->json();
        $extract = trim((string) ($data['extract'] ?? ''));
        $description = trim((string) ($data['description'] ?? ''));

        if ($extract === '') {
            return null;
        }

        $resolvedTitle = trim((string) ($data['title'] ?? $title)) ?: $title;
        $canonical = (string) ($data['content_urls']['desktop']['page'] ?? '');
        if ($canonical === '') {
            $canonical = 'https://en.wikipedia.org/wiki/'.rawurlencode(str_replace(' ', '_', $resolvedTitle));
        }

        $text = "Topic: {$resolvedTitle}\n";
        if ($description !== '') {
            $text .= "Overview: {$description}\n\n";
        }
        $text .= $extract;

        return [
            'title' => $resolvedTitle,
            'description' => $description,
            'extract' => $extract,
            'url' => $canonical,
            'retrieved_at' => now()->toIso8601String(),
            'text' => $text,
        ];
    }

    private function searchBestTitle(string $query): ?string
    {
        $url = 'https://en.wikipedia.org/w/api.php?action=query&list=search&srsearch='.urlencode($query).'&srlimit=3&format=json';
        $response = Http::withHeaders(['User-Agent' => self::USER_AGENT])
            ->timeout(self::TIMEOUT_SECONDS)
            ->get($url);

        if (! $response->successful()) {
            return null;
        }

        $results = $response->json()['query']['search'] ?? [];
        if (empty($results)) {
            return null;
        }

        return (string) ($results[0]['title'] ?? '');
    }

    /**
     * @return array{title: string, description: string, extract: string, url: string, retrieved_at: string, text: string}|null
     */
    private function fetchExtract(string $title): ?array
    {
        $url = 'https://en.wikipedia.org/w/api.php?action=query&prop=extracts&exintro=1&explaintext=1&titles='.urlencode($title).'&format=json';
        $response = Http::withHeaders(['User-Agent' => self::USER_AGENT])
            ->timeout(self::TIMEOUT_SECONDS)
            ->get($url);

        if (! $response->successful()) {
            return null;
        }

        $pages = $response->json()['query']['pages'] ?? [];
        $first = reset($pages);

        $extract = trim((string) ($first['extract'] ?? ''));
        if ($extract === '') {
            return null;
        }

        $resolvedTitle = trim((string) ($first['title'] ?? $title)) ?: $title;

        return [
            'title' => $resolvedTitle,
            'description' => '',
            'extract' => $extract,
            'url' => 'https://en.wikipedia.org/wiki/'.rawurlencode(str_replace(' ', '_', $resolvedTitle)),
            'retrieved_at' => now()->toIso8601String(),
            'text' => "Topic: {$resolvedTitle}\n\n{$extract}",
        ];
    }
}
