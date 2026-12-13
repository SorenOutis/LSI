<?php

namespace App\Support;

use App\Models\User;

/**
 * The answers a student gives in the Study setup flow.
 *
 * Values are whitelisted on read as well as on write, so a hand-edited or
 * stale row can never widen a filter or a daily limit. `daily_minutes` doubles
 * as the new-card cap: 5 minutes means 5 new cards a day, 10 means 10, and 20
 * means 20. The cap only ever lowers a deck's own limit.
 */
final class StudyPreferences
{
    /** @var array<int, string> */
    public const GOALS = [
        'pass_exams',
        'keep_up',
        'master_flashcards',
        'earn_certificate',
    ];

    /** @var array<int, string> */
    public const LEVELS = [
        'starting',
        'getting_there',
        'confident',
    ];

    /** @var array<int, int> */
    public const DAILY_MINUTES = [5, 10, 20];

    /**
     * @param  array{goals: array<int, string>, subjects: array<int, string>, level: string|null, daily_minutes: int|null, completed_at: string|null}  $values
     */
    private function __construct(private readonly array $values) {}

    public static function for(User $user): self
    {
        return new self(self::normalize($user->study_preferences));
    }

    /**
     * @return array{goals: array<int, string>, subjects: array<int, string>, level: string|null, daily_minutes: int|null, completed_at: string|null}
     */
    public static function normalize(mixed $raw): array
    {
        $data = is_array($raw) ? $raw : [];

        $goals = array_values(array_intersect(
            self::GOALS,
            array_filter(
                is_array($data['goals'] ?? null) ? $data['goals'] : [],
                fn ($goal): bool => is_string($goal),
            ),
        ));

        $subjects = [];

        foreach (is_array($data['subjects'] ?? null) ? $data['subjects'] : [] as $subject) {
            $trimmed = is_string($subject) ? trim($subject) : '';

            if ($trimmed !== '' && mb_strlen($trimmed) <= 80 && ! in_array($trimmed, $subjects, true)) {
                $subjects[] = $trimmed;
            }
        }

        $level = is_string($data['level'] ?? null) && in_array($data['level'], self::LEVELS, true)
            ? $data['level']
            : null;

        $dailyMinutes = (int) ($data['daily_minutes'] ?? 0);

        return [
            'goals' => array_slice($goals, 0, count(self::GOALS)),
            'subjects' => array_slice($subjects, 0, 12),
            'level' => $level,
            'daily_minutes' => in_array($dailyMinutes, self::DAILY_MINUTES, true) ? $dailyMinutes : null,
            'completed_at' => is_string($data['completed_at'] ?? null) ? $data['completed_at'] : null,
        ];
    }

    /**
     * @param  array{goals: array<int, string>, subjects: array<int, string>, level: string|null, daily_minutes: int|null}  $answers
     */
    public static function save(User $user, array $answers): self
    {
        $values = self::normalize($answers + [
            'completed_at' => now()->toIso8601String(),
        ]);

        $user->forceFill(['study_preferences' => $values])->save();

        return new self($values);
    }

    /**
     * @return array{goals: array<int, string>, subjects: array<int, string>, level: string|null, daily_minutes: int|null, completed_at: string|null}
     */
    public function toArray(): array
    {
        return $this->values;
    }

    public function isComplete(): bool
    {
        return $this->values['completed_at'] !== null;
    }

    /** @return array<int, string> */
    public function subjects(): array
    {
        return $this->values['subjects'];
    }

    public function dailyMinutes(): ?int
    {
        return $this->values['daily_minutes'];
    }
}
