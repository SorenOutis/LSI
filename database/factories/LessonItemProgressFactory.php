<?php

namespace Database\Factories;

use App\Models\LessonItem;
use App\Models\LessonItemProgress;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LessonItemProgress> */
class LessonItemProgressFactory extends Factory
{
    protected $model = LessonItemProgress::class;

    public function definition(): array
    {
        return [
            'status' => LessonItemProgress::STATUS_STARTED,
            'last_position' => null,
            'completed_at' => null,
        ];
    }

    public function forUser(User $user): static
    {
        return $this->state(fn (array $attributes): array => [
            'user_id' => $user->id,
        ]);
    }

    public function forItem(LessonItem $item): static
    {
        return $this->state(fn (array $attributes): array => [
            'lesson_item_id' => $item->id,
        ]);
    }

    public function completed(): static
    {
        return $this->state(fn (array $attributes): array => [
            'status' => LessonItemProgress::STATUS_COMPLETED,
            'completed_at' => now(),
        ]);
    }
}
