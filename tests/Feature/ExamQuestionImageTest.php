<?php

use App\Models\ExamPart;
use App\Support\ExamPartSerializer;
use Illuminate\Support\Facades\Config;

it('returns a browser URL for an uploaded question image path', function () {
    Config::set('filesystems.disks.public.driver', 'local');

    $part = new ExamPart([
        'questions' => [[
            'text' => 'Label the queue diagram.',
            'type' => 'identification',
            'correct_answer' => 'Enqueue',
            'image_path' => 'exam-questions/queue-diagram.png',
        ]],
    ]);

    $question = ExamPartSerializer::one($part, false)['questions'][0];

    expect($question['image_url'])
        ->toEndWith('/storage/exam-questions/queue-diagram.png')
        ->not->toContain('/storage/storage/');
});
