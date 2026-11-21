<?php

namespace Database\Factories;

use App\Models\GradingSheet;
use App\Models\Section;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GradingSheet>
 */
class GradingSheetFactory extends Factory
{
    protected $model = GradingSheet::class;

    public function definition(): array
    {
        return [
            'workspace_id' => null,
            'admin_id' => User::factory()->admin(),
            'section_id' => Section::factory(),
            'school_level' => Section::SCHOOL_LEVEL_COLLEGE,
            'term' => 'Midterm',
            'title' => 'Midterm Grading Sheet',
            'source_filename' => 'grading-sheet.xlsx',
            'source_path' => null,
            'status' => GradingSheet::STATUS_DRAFT,
            'formula_spec' => [
                'components' => [
                    ['key' => 'written_work', 'label' => 'Written Work', 'task_type' => 'Written Work', 'weight_percent' => 40],
                    ['key' => 'performance_task', 'label' => 'Performance Task', 'task_type' => 'Performance Task', 'weight_percent' => 60],
                ],
                'transmutation' => 'none',
                'rounding_mode' => 'half_up',
            ],
            'columns' => [],
            'rows' => [],
            'ai_summary' => 'Weighted average: 40% Written Work + 60% Performance Task, rounded half-up.',
            'publish_options' => ['sync_grades' => true, 'sync_activities' => true],
            'published_at' => null,
        ];
    }
}
