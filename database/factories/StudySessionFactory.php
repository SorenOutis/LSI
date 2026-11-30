<?php

namespace Database\Factories;

use App\Models\StudyDeck;
use App\Models\StudySession;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudySession> */
class StudySessionFactory extends Factory
{
    protected $model = StudySession::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'study_deck_id' => StudyDeck::factory(),
            'mode' => StudySession::MODE_REVIEW,
            'status' => StudySession::STATUS_ACTIVE,
            'cards_total' => 0,
            'cards_completed' => 0,
            'cards_correct' => 0,
            'started_at' => now(),
            'last_activity_at' => now(),
        ];
    }
}
