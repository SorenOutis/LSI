<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Scheduler
    |--------------------------------------------------------------------------
    |
    | SM-2+ ships first. FSRS can be added behind the same contract later and
    | selected here without changing any controller or model.
    |
    */

    'scheduler' => env('STUDY_SCHEDULER', 'sm2'),

    'srs' => [
        'initial_ease' => 2.5,
        'min_ease' => 1.3,
        'max_ease' => 2.8,
        'hard_factor' => 1.2,
        'easy_bonus' => 1.3,
        'ease_penalty_hard' => 0.15,
        'ease_penalty_again' => 0.20,
        'ease_bonus_easy' => 0.15,
        'learning_minutes' => 10,
        'relearning_minutes' => 10,
        'graduating_interval_days' => 1,
        'easy_interval_days' => 4,
        'max_interval_days' => 365,
        'mastery_interval_days' => 21,
    ],

    /*
    |--------------------------------------------------------------------------
    | Daily limits and rewards
    |--------------------------------------------------------------------------
    */

    'daily' => [
        'new_cards' => 20,
        'reviews' => 100,
        'xp_per_card' => 1,
        'xp_daily_cap' => 40,
        'practice_xp' => 10,
        'practice_daily_cap' => 2,
    ],

    'session_ttl_hours' => (int) env('STUDY_SESSION_TTL_HOURS', 24),

    'retention_days' => (int) env('STUDY_RETENTION_DAYS', 365),

    'rate_limit_per_minute' => 120,

];
