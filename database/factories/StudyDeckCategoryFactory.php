<?php

namespace Database\Factories;

use App\Models\StudyDeckCategory;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudyDeckCategory> */
class StudyDeckCategoryFactory extends Factory
{
    protected $model = StudyDeckCategory::class;

    public function definition(): array
    {
        return [
            'name' => 'Category '.fake()->unique()->word(),
            'slug' => 'category-'.fake()->unique()->slug(),
            'description' => fake()->sentence(),
            'sort_order' => fake()->numberBetween(0, 10),
        ];
    }

    public function forWorkspace(Workspace $workspace): static
    {
        return $this->state(fn (array $attributes): array => [
            'workspace_id' => $workspace->id,
        ]);
    }
}
