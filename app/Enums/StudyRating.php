<?php

namespace App\Enums;

/** The four self-assessment answers a student can give while reviewing. */
enum StudyRating: string
{
    case Again = 'again';
    case Hard = 'hard';
    case Good = 'good';
    case Easy = 'easy';

    public function label(): string
    {
        return match ($this) {
            self::Again => 'Again',
            self::Hard => 'Hard',
            self::Good => 'Good',
            self::Easy => 'Easy',
        };
    }

    public function passes(): bool
    {
        return $this !== self::Again;
    }
}
