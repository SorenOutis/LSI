<?php

namespace Database\Factories;

use App\Models\StudyDailyAward;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudyDailyAward> */
class StudyDailyAwardFactory extends Factory
{
    protected $model = StudyDailyAward::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'awarded_on' => now()->toDateString(),
            'cards_reviewed' => 0,
            'xp_awarded' => 0,
            'practice_completed' => 0,
            'practice_xp' => 0,
        ];
    }
}
