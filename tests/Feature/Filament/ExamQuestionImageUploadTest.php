<?php

use App\Filament\Resources\Exams\Pages\EditExam;
use App\Models\Exam;
use App\Models\ExamPart;
use App\Models\ExamSet;
use App\Models\Season;
use App\Models\Section;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

it('stores a question image uploaded through the exam form on the public disk', function () {
    Storage::fake('public');

    $admin = User::factory()->superAdmin()->create();
    $season = Season::factory()->active()->create();
    $section = Section::factory()->forSeason($season)->create();
    $exam = Exam::factory()->published()->forSection($section)->create();
    $set = ExamSet::factory()->forExam($exam)->create();
    $part = ExamPart::factory()->forSet($set)->multipleChoice(count: 1)->create();

    $this->actingAs($admin);

    $test = Livewire::test(EditExam::class, ['record' => $exam->getRouteKey()]);

    $sets = $test->get('data.sets');
    $setKey = array_key_first($sets);
    $parts = $sets[$setKey]['parts'];
    $partKey = array_key_first($parts);
    $questions = $parts[$partKey]['questions'];
    $questionKey = array_key_first($questions);

    $test
        ->set("data.sets.{$setKey}.parts.{$partKey}.questions.{$questionKey}.image_path", [
            UploadedFile::fake()->image('queue-diagram.png', 48, 48),
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $part->refresh();
    $path = $part->questions[0]['image_path'];

    expect($path)->toStartWith('exam-questions/')
        ->and(Storage::disk('public')->exists($path))->toBeTrue()
        ->and(Storage::disk('public')->getVisibility($path))->toBe('public');
});
