<?php

namespace Database\Factories;

use App\Models\StudyCard;
use App\Models\StudyCardState;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudyCardState> */
class StudyCardStateFactory extends Factory
{
    protected $model = StudyCardState::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'study_card_id' => StudyCard::factory(),
            'state' => StudyCardState::STATE_NEW,
            'ease_factor' => 2.5,
            'interval_days' => 0,
            'repetitions' => 0,
            'lapses' => 0,
            'due_at' => null,
        ];
    }

    public function due(): static
    {
        return $this->state(fn (array $attributes): array => [
            'state' => StudyCardState::STATE_REVIEW,
            'interval_days' => 5,
            'repetitions' => 2,
            'due_at' => now()->subDay(),
            'last_reviewed_at' => now()->subDays(6),
        ]);
    }
}
