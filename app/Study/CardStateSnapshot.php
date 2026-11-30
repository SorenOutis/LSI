<?php

namespace App\Study;

/**
 * Immutable input to the scheduler: everything the algorithm may look at,
 * decoupled from Eloquent so scheduling can be unit-tested and swapped.
 */
final readonly class CardStateSnapshot
{
    public function __construct(
        public string $state = 'new',
        public float $easeFactor = 2.5,
        public int $intervalDays = 0,
        public int $repetitions = 0,
        public int $lapses = 0,
    ) {}
}
