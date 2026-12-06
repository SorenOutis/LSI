<?php

namespace Database\Factories;

use App\Models\Lesson;
use App\Models\LessonQuiz;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LessonQuiz> */
class LessonQuizFactory extends Factory
{
    protected $model = LessonQuiz::class;

    public function definition(): array
    {
        return [
            'questions' => [
                [
                    'text' => 'What is 2 + 2?',
                    'options' => [
                        ['text' => '3'],
                        ['text' => '4', 'is_correct' => true],
                    ],
                ],
            ],
            'pass_score' => 75,
            'allowed_attempts' => 0,
        ];
    }

    public function forLesson(Lesson $lesson): static
    {
        return $this->state(fn (array $attributes): array => [
            'lesson_id' => $lesson->id,
        ]);
    }
}
