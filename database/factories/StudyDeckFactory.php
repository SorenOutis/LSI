<?php

namespace Database\Factories;

use App\Enums\StudyDeckStatus;
use App\Models\StudyDeck;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudyDeck> */
class StudyDeckFactory extends Factory
{
    protected $model = StudyDeck::class;

    public function definition(): array
    {
        return [
            'title' => 'Deck '.fake()->unique()->words(3, true),
            'description' => fake()->sentence(),
            'estimated_minutes' => 45,
            'status' => StudyDeckStatus::Draft,
            'source_type' => 'manual',
            'new_cards_per_day' => 20,
            'reviews_per_day' => 100,
            'practice_mode' => 'self_rated',
        ];
    }

    public function published(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => StudyDeckStatus::Published,
            'published_at' => now(),
        ]);
    }

    public function forWorkspace(Workspace $workspace): static
    {
        return $this->state(fn (array $attributes): array => [
            'workspace_id' => $workspace->id,
        ]);
    }
}
