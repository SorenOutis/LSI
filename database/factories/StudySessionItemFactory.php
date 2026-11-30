<?php

namespace Database\Factories;

use App\Models\StudyCard;
use App\Models\StudySession;
use App\Models\StudySessionItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/** @extends Factory<StudySessionItem> */
class StudySessionItemFactory extends Factory
{
    protected $model = StudySessionItem::class;

    public function definition(): array
    {
        return [
            'study_session_id' => StudySession::factory(),
            'study_card_id' => StudyCard::factory(),
            'position' => 0,
        ];
    }
}
