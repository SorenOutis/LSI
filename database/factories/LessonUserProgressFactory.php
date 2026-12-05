<?php

namespace Database\Factories;

use App\Models\Lesson;
use App\Models\LessonUserProgress;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LessonUserProgress> */
class LessonUserProgressFactory extends Factory
{
    protected $model = LessonUserProgress::class;

    public function definition(): array
    {
        return [
            'completed' => false,
            'quiz_score' => null,
            'attempts' => 0,
            'quiz_answers' => null,
            'completed_at' => null,
        ];
    }

    public function forUser(User $user): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => $user->id,
        ]);
    }

    public function forLesson(Lesson $lesson): static
    {
        return $this->state(fn (array $attributes): array => [
            'lesson_id' => $lesson->id,
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'completed' => true,
            'completed_at' => now(),
        ]);
    }
}
