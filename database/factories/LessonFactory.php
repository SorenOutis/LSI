<?php

namespace Database\Factories;

use App\Models\CourseModule;
use App\Models\Lesson;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<Lesson> */
class LessonFactory extends Factory
{
    protected $model = Lesson::class;

    public function definition(): array
    {
        return [
            'title' => 'Lesson '.fake()->unique()->words(3, true),
            'content' => '<p>'.fake()->paragraph().'</p>',
            'video_url' => null,
            'sort_order' => 0,
        ];
    }

    public function forModule(CourseModule $module): static
    {
        return $this->state(fn (array $attributes): array => [
            'course_module_id' => $module->id,
            'workspace_id' => $module->workspace_id,
            'admin_id' => $module->admin_id,
        ]);
    }
}
