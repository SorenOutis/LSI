<?php

namespace Database\Factories;

use App\Models\LessonItem;
use App\Models\LessonItemNote;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<LessonItemNote> */
class LessonItemNoteFactory extends Factory
{
    protected $model = LessonItemNote::class;

    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'lesson_item_id' => LessonItem::factory(),
            'body' => fake()->paragraph(),
        ];
    }
}
