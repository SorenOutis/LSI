<?php

declare(strict_types=1);

namespace App\Ai\Support;

use Illuminate\Support\Str;

/**
 * Generates clean, ChatGPT/Claude-style sidebar conversation titles from
 * the first substantive user prompt, replacing "New chat" and trivial
 * greetings ("hello", "good morning", etc.).
 */
final class SmartChatTitleGenerator
{
    /** @var list<string> */
    private const PLACEHOLDER_TITLES = [
        'new chat',
        'quick greeting',
        'hello',
        'hi',
        'hey',
        'good morning',
        'good afternoon',
        'good evening',
        'thanks',
        'thank you',
        'ok',
        'okay',
        'yo',
        'test',
        'hola',
        'sup',
    ];

    /** @var list<string> */
    private const PRESERVED_ACRONYMS = [
        'AI', 'XP', 'CSV', 'PDF', 'BSCS', 'BSIT', 'SHS', 'FFG', 'LSI', 'ID', 'MCQ', 'QA',
    ];

    public static function isPlaceholderTitle(?string $title): bool
    {
        $normalized = mb_strtolower(trim((string) $title));
        $normalized = trim($normalized, " \t\n\r\0\x0B.!?");

        if ($normalized === '') {
            return true;
        }

        return in_array($normalized, self::PLACEHOLDER_TITLES, true);
    }

    public static function generate(string $userMessage, ?string $assistantReply = null): string
    {
        $clean = trim($userMessage);

        if (self::isPlaceholderTitle($clean)) {
            return 'Quick Greeting';
        }

        // Convert @Entity "Name" (#12) or @Entity "Name" into clean display text
        $clean = (string) preg_replace('/@(?:Section|Exam|Assignment|Course|Student)\s+"([^"]+)"(?:\s*\(#\d+\))?/i', '$1', $clean);

        // Strip leading slash command token when followed by instructions
        $afterSlash = (string) preg_replace('/^\/[a-z0-9_-]+\s+/i', '', $clean);
        $preambleStripped = $afterSlash !== $clean;
        $clean = $afterSlash;

        // Strip common conversational preambles
        $prefixes = [
            '/^(?:hey|hi|hello)\s+echo[,:\s-]*/i',
            '/^echo[,:\s-]+/i',
            '/^(?:can|could|would|will)\s+you\s+(?:please\s+)?(?:help\s+me\s+)?/i',
            '/^(?:please\s+)?help\s+me\s+(?:to\s+)?/i',
            '/^i\s+(?:want|need|would\s+like)\s+to\s+/i',
            '/^please\s+/i',
            '/^(?:give\s+me|show\s+me|list\s+all|list)\s+/i',
        ];

        foreach ($prefixes as $pattern) {
            $stripped = (string) preg_replace($pattern, '', $clean);
            if ($stripped !== $clean && trim($stripped) !== '') {
                $clean = trim($stripped);
                $preambleStripped = true;
            }
        }

        $clean = (string) preg_replace('/\s+/', ' ', $clean);
        $clean = trim($clean, $preambleStripped ? " \t\n\r\0\x0B\"'?!." : " \t\n\r\0\x0B\"'.");

        if ($clean === '' || self::isPlaceholderTitle($clean)) {
            if (is_string($assistantReply) && trim($assistantReply) !== '') {
                return 'Echo Conversation';
            }

            return 'Quick Greeting';
        }

        // Capitalize the first character while preserving uppercase acronyms
        $words = explode(' ', $clean);
        $first = $words[0];
        if (! in_array(strtoupper($first), self::PRESERVED_ACRONYMS, true)) {
            $words[0] = Str::ucfirst($first);
        }
        $titled = implode(' ', $words);

        if (mb_strlen($titled) <= 52) {
            return $titled;
        }

        $truncated = mb_substr($titled, 0, 52);
        $lastSpace = mb_strrpos($truncated, ' ');
        if ($lastSpace !== false && $lastSpace >= 24) {
            $truncated = mb_substr($truncated, 0, $lastSpace);
        }

        return rtrim($truncated, " \t\n\r\0\x0B,.;:-");
    }
}
