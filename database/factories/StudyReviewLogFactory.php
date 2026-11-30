<?php

namespace Database\Factories;

use App\Enums\StudyRating;
use App\Models\StudyCard;
use App\Models\StudyReviewLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudyReviewLog> */
class StudyReviewLogFactory extends Factory
{
    protected $model = StudyReviewLog::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'study_card_id' => StudyCard::factory(),
            'rating' => StudyRating::Good,
            'was_new_card' => false,
            'previous_interval_days' => 1,
            'next_interval_days' => 3,
            'previous_ease' => 2.5,
            'next_ease' => 2.5,
            'reviewed_at' => now(),
        ];
    }
}
