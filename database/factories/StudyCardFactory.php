<?php

namespace Database\Factories;

use App\Enums\StudyCardType;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudyCard> */
class StudyCardFactory extends Factory
{
    protected $model = StudyCard::class;

    public function definition(): array
    {
        return [
            'study_deck_id' => StudyDeck::factory(),
            'type' => StudyCardType::Basic,
            'front' => fake()->sentence().'?',
            'back' => fake()->sentence(),
            'position' => 0,
        ];
    }

    public function multipleChoice(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => StudyCardType::MultipleChoice,
            'options' => [
                ['label' => 'A', 'text' => fake()->sentence(3), 'is_correct' => true],
                ['label' => 'B', 'text' => fake()->sentence(3), 'is_correct' => false],
            ],
            'answer_text' => 'A',
        ]);
    }
}
