<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

class EchoUnmatchedPrompt extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';

    public const STATUS_ANSWERED = 'answered';

    public const STATUS_IGNORED = 'ignored';

    protected $fillable = [
        'workspace_id',
        'user_id',
        'prompt',
        'normalized_prompt',
        'hit_count',
        'status',
        'custom_reply',
        'match_keywords',
        'last_asked_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'hit_count' => 'integer',
            'last_asked_at' => 'immutable_datetime',
        ];
    }

    protected static function booted(): void
    {
        static::saving(function (self $record): void {
            $record->normalized_prompt = self::normalizePrompt((string) $record->prompt);
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public static function normalizePrompt(string $prompt): string
    {
        $collapsed = (string) preg_replace('/\s+/u', ' ', trim(mb_strtolower($prompt)));

        return Str::limit($collapsed, 255, '');
    }

    public static function recordMiss(string $prompt, User $user): self
    {
        $normalized = self::normalizePrompt($prompt);
        $workspaceId = $user->current_workspace_id;

        $existing = self::query()
            ->where('normalized_prompt', $normalized)
            ->when(
                $workspaceId !== null,
                fn ($query) => $query->where('workspace_id', $workspaceId),
                fn ($query) => $query->whereNull('workspace_id'),
            )
            ->first();

        if ($existing) {
            $existing->forceFill([
                'user_id' => $user->id,
                'hit_count' => $existing->hit_count + 1,
                'last_asked_at' => now(),
            ])->save();

            return $existing;
        }

        return self::query()->create([
            'workspace_id' => $workspaceId,
            'user_id' => $user->id,
            'prompt' => trim($prompt),
            'normalized_prompt' => $normalized,
            'hit_count' => 1,
            'status' => self::STATUS_PENDING,
            'last_asked_at' => now(),
        ]);
    }

    public static function findCustomReply(string $normalizedPrompt, ?int $workspaceId = null): ?string
    {
        $needle = self::normalizePrompt($normalizedPrompt);
        if ($needle === '') {
            return null;
        }

        $entries = self::query()
            ->where('status', self::STATUS_ANSWERED)
            ->whereNotNull('custom_reply')
            ->where('custom_reply', '!=', '')
            ->where(function ($query) use ($workspaceId): void {
                $query->whereNull('workspace_id');
                if ($workspaceId !== null) {
                    $query->orWhere('workspace_id', $workspaceId);
                }
            })
            ->orderByRaw('CASE WHEN workspace_id IS NULL THEN 1 ELSE 0 END')
            ->latest('updated_at')
            ->get(['normalized_prompt', 'match_keywords', 'custom_reply']);

        foreach ($entries as $entry) {
            if ($entry->normalized_prompt === $needle) {
                return (string) $entry->custom_reply;
            }
        }

        foreach ($entries as $entry) {
            $keywords = array_filter(array_map(
                static fn (string $phrase): string => self::normalizePrompt($phrase),
                explode(',', (string) ($entry->match_keywords ?? '')),
            ));

            foreach ($keywords as $keyword) {
                if ($keyword !== '' && str_contains($needle, $keyword)) {
                    return (string) $entry->custom_reply;
                }
            }
        }

        return null;
    }
}
