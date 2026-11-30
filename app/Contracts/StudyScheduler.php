<?php

namespace App\Contracts;

use App\Enums\StudyRating;
use App\Study\CardStateSnapshot;
use App\Study\ScheduleResult;
use Carbon\CarbonImmutable;

/**
 * Versioned scheduling boundary. SM-2+ ships first; an FSRS implementation can
 * replace it without touching controllers, as long as it honors this contract.
 */
interface StudyScheduler
{
    public function schedule(
        CardStateSnapshot $state,
        StudyRating $rating,
        CarbonImmutable $now,
    ): ScheduleResult;
}
