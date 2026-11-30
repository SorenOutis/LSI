<?php

namespace App\Study;

use App\Contracts\StudyScheduler;
use App\Enums\StudyRating;
use App\Models\StudyCardState;
use Carbon\CarbonImmutable;

/**
 * SM-2+ : classic SM-2 ease math with a four-button grading scale, a bounded
 * ease window, and short learning steps so a failed card comes back inside the
 * same session instead of tomorrow.
 *
 * The class is pure: no database, no clock. The current time is injected, so
 * interval arithmetic is deterministic and testable.
 */
final class SpacedRepetitionScheduler implements StudyScheduler
{
    /** @param  array<string, int|float>  $settings */
    public function __construct(private readonly array $settings) {}

    public function schedule(
        CardStateSnapshot $state,
        StudyRating $rating,
        CarbonImmutable $now,
    ): ScheduleResult {
        $ease = $this->clampEase($state->easeFactor);
        $interval = max(0, $state->intervalDays);
        $wasReview = $state->state === StudyCardState::STATE_REVIEW;

        return match ($rating) {
            StudyRating::Again => $this->lapse($ease, $state, $wasReview, $now),
            StudyRating::Hard => $this->hard($ease, $interval, $state, $now),
            StudyRating::Good => $this->good($ease, $interval, $state, $now),
            StudyRating::Easy => $this->easy($ease, $interval, $state, $now),
        };
    }

    private function lapse(
        float $ease,
        CardStateSnapshot $state,
        bool $wasReview,
        CarbonImmutable $now,
    ): ScheduleResult {
        return new ScheduleResult(
            state: $wasReview ? StudyCardState::STATE_RELEARNING : StudyCardState::STATE_LEARNING,
            easeFactor: $this->clampEase($ease - $this->number('ease_penalty_again', 0.20)),
            intervalDays: 0,
            repetitions: 0,
            lapses: $wasReview ? $state->lapses + 1 : $state->lapses,
            dueAt: $now->addMinutes($this->integer('relearning_minutes', 10)),
            isMastered: false,
        );
    }

    private function hard(
        float $ease,
        int $interval,
        CardStateSnapshot $state,
        CarbonImmutable $now,
    ): ScheduleResult {
        $ease = $this->clampEase($ease - $this->number('ease_penalty_hard', 0.15));

        if ($interval < 1) {
            return new ScheduleResult(
                state: StudyCardState::STATE_LEARNING,
                easeFactor: $ease,
                intervalDays: 0,
                repetitions: $state->repetitions + 1,
                lapses: $state->lapses,
                dueAt: $now->addMinutes($this->integer('learning_minutes', 10)),
                isMastered: false,
            );
        }

        $interval = $this->clampInterval((int) round($interval * $this->number('hard_factor', 1.2)));

        return $this->reviewResult($ease, $interval, $state, $now);
    }

    private function good(
        float $ease,
        int $interval,
        CardStateSnapshot $state,
        CarbonImmutable $now,
    ): ScheduleResult {
        $interval = $interval < 1
            ? $this->integer('graduating_interval_days', 1)
            : (int) round($interval * $ease);

        return $this->reviewResult($ease, $this->clampInterval($interval), $state, $now);
    }

    private function easy(
        float $ease,
        int $interval,
        CardStateSnapshot $state,
        CarbonImmutable $now,
    ): ScheduleResult {
        $ease = $this->clampEase($ease + $this->number('ease_bonus_easy', 0.15));
        $interval = $interval < 1
            ? $this->integer('easy_interval_days', 4)
            : (int) round($interval * $ease * $this->number('easy_bonus', 1.3));

        return $this->reviewResult($ease, $this->clampInterval($interval), $state, $now);
    }

    private function reviewResult(
        float $ease,
        int $interval,
        CardStateSnapshot $state,
        CarbonImmutable $now,
    ): ScheduleResult {
        return new ScheduleResult(
            state: StudyCardState::STATE_REVIEW,
            easeFactor: $ease,
            intervalDays: $interval,
            repetitions: $state->repetitions + 1,
            lapses: $state->lapses,
            dueAt: $now->addDays($interval),
            isMastered: $interval >= $this->integer('mastery_interval_days', 21),
        );
    }

    private function clampEase(float $ease): float
    {
        return min(
            max($ease, $this->number('min_ease', 1.3)),
            $this->number('max_ease', 2.8),
        );
    }

    private function clampInterval(int $days): int
    {
        return min(max($days, 1), $this->integer('max_interval_days', 365));
    }

    private function number(string $key, float $default): float
    {
        return (float) ($this->settings[$key] ?? $default);
    }

    private function integer(string $key, int $default): int
    {
        return (int) ($this->settings[$key] ?? $default);
    }
}
