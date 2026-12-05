<?php

namespace Database\Factories;

use App\Enums\LessonItemType;
use App\Models\Lesson;
use App\Models\LessonItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LessonItem> */
class LessonItemFactory extends Factory
{
    protected $model = LessonItem::class;

    public function definition(): array
    {
        return [
            'type' => LessonItemType::Reading,
            'title' => 'Read',
            'sort_order' => 0,
            'is_required' => true,
            'body' => '<p>'.fake()->paragraph().'</p>',
        ];
    }

    public function forLesson(Lesson $lesson): static
    {
        return $this->state(fn (array $attributes): array => [
            'lesson_id' => $lesson->id,
            'workspace_id' => $lesson->workspace_id,
        ]);
    }

    public function video(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => LessonItemType::Video,
            'title' => 'Watch',
            'body' => null,
            'video_url' => 'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
        ]);
    }

    public function transcripted(): static
    {
        return $this->state(fn (array $attributes): array => [
            'transcript' => implode(' ', fake()->sentences(6)),
        ]);
    }

    public function quiz(): static
    {
        return $this->state(fn (array $attributes): array => [
            'type' => LessonItemType::Quiz,
            'title' => 'Knowledge check',
            'body' => null,
        ]);
    }

    public function optional(): static
    {
        return $this->state(fn (array $attributes): array => [
            'is_required' => false,
        ]);
    }
}
