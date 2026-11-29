<?php

declare(strict_types=1);

namespace App\Ai\Support;

/**
 * Uniform list envelope for read tools.
 *
 * A capped list must never look like a complete one: every list response
 * carries the full match total, how many rows were actually returned, and a
 * has_more flag the model is instructed to surface to the administrator.
 */
final class ToolList
{
    /**
     * @param  array<int, mixed>  $items
     * @param  array<string, mixed>  $meta
     * @return array<string, mixed>
     */
    public static function payload(string $key, array $items, int $total, array $meta = []): array
    {
        $items = array_values($items);
        $returned = count($items);

        $payload = [
            'total' => $total,
            'returned' => $returned,
            'has_more' => $total > $returned,
        ];

        if ($total > $returned) {
            $payload['message'] = "Showing {$returned} of {$total} matches. This list is NOT complete: narrow it with filters or raise limit before answering with counts.";
        }

        $meta = array_filter($meta, fn ($value): bool => $value !== null);

        return array_merge($payload, $meta, [$key => $items]);
    }

    /**
     * @param  array<int, mixed>  $items
     * @param  array<string, mixed>  $meta
     */
    public static function json(string $key, array $items, int $total, array $meta = []): string
    {
        return (string) json_encode(
            self::payload($key, $items, $total, $meta),
            JSON_UNESCAPED_UNICODE,
        );
    }
}
