<?php

namespace Database\Factories;

use App\Models\Course;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Course> */
class CourseFactory extends Factory
{
    protected $model = Course::class;

    public function definition(): array
    {
        return [
            'name' => 'Course '.fake()->unique()->words(2, true),
            'description' => fake()->sentence(),
            'total_lessons' => 0,
        ];
    }

    public function forWorkspace(Workspace $workspace): static
    {
        return $this->state(fn (array $attributes): array => [
            'workspace_id' => $workspace->id,
        ]);
    }
}
