<?php

namespace App\Study;

use Carbon\CarbonImmutable;

/** The scheduler's complete output; the caller persists it verbatim. */
final readonly class ScheduleResult
{
    public function __construct(
        public string $state,
        public float $easeFactor,
        public int $intervalDays,
        public int $repetitions,
        public int $lapses,
        public CarbonImmutable $dueAt,
        public bool $isMastered,
    ) {}
}
