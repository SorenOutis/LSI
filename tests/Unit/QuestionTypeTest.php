<?php

use App\Enums\QuestionType;
use App\Models\ExamPart;
use App\Support\ExamPartSerializer;

test('question types expose the admin selector options in product order', function () {
    expect(QuestionType::options())->toBe([
        'multiple_choice' => 'Multiple Choice',
        'identification' => 'Identification',
        'true_false' => 'True/False',
        'matching' => 'Matching Type',
        'enumeration' => 'Enumeration',
        'fill_in_blanks' => 'Fill in the Blanks',
        'sequencing' => 'Sequencing',
        'essay' => 'Essay',
    ]);
});

test('question types classify choice and text answers', function () {
    expect(QuestionType::MultipleChoice->usesChoiceAnswer())->toBeTrue()
        ->and(QuestionType::TrueFalse->usesChoiceAnswer())->toBeTrue()
        ->and(QuestionType::Enumeration->usesEnumerationAnswer())->toBeTrue()
        ->and(QuestionType::Matching->usesMatchingAnswer())->toBeTrue()
        ->and(QuestionType::Matching->usesTextAnswer())->toBeFalse()
        ->and(QuestionType::FillInBlanks->usesBlankAnswer())->toBeTrue()
        ->and(QuestionType::FillInBlanks->usesItemPoints())->toBeTrue()
        ->and(QuestionType::Sequencing->usesSequenceAnswer())->toBeTrue()
        ->and(QuestionType::Sequencing->usesItemPoints())->toBeTrue()
        ->and(QuestionType::Identification->usesTextAnswer())->toBeTrue()
        ->and(QuestionType::Essay->usesTextAnswer())->toBeTrue();
});

test('unknown stored values fall back to the safe multiple choice label', function () {
    expect(QuestionType::tryFromStored(' not-a-type '))->toBeNull()
        ->and(QuestionType::labelFor('not-a-type'))->toBe('Multiple Choice');
});

it('serializes the readable question type for students without exposing the answer key', function () {
    $part = new ExamPart([
        'questions' => [[
            'text' => 'Which planet is known as the Red Planet?',
            'type' => 'multiple_choice',
            'points' => 1,
            'options' => [
                ['text' => 'Earth', 'is_correct' => false],
                ['text' => 'Mars', 'is_correct' => true],
            ],
        ]],
    ]);

    $question = ExamPartSerializer::one($part, false)['questions'][0];

    expect($question['type'])->toBe('multiple_choice')
        ->and($question['type_label'])->toBe('Multiple Choice')
        ->and($question['options'])->toBe([
            ['text' => 'Earth'],
            ['text' => 'Mars'],
        ]);
});

it('serializes Enumeration slots with points but not expected answers', function () {
    $part = new ExamPart([
        'questions' => [[
            'text' => 'List the three pillars of SEO.',
            'type' => 'enumeration',
            'points' => 999,
            'enumeration_items' => [
                ['answer' => 'Technical SEO', 'points' => 2],
                ['answer' => 'On-page SEO', 'points' => 3],
                ['answer' => 'Off-page SEO', 'points' => 5],
            ],
        ]],
    ]);

    $question = ExamPartSerializer::one($part, false)['questions'][0];

    expect($question['type_label'])->toBe('Enumeration')
        ->and($question['points'])->toBe(10.0)
        ->and($question['enumeration_items'])->toBe([
            ['points' => 2.0],
            ['points' => 3.0],
            ['points' => 5.0],
        ])
        ->and($question)->not->toHaveKey('correct_answer');
});

it('reveals accepted Identification answers only during review', function () {
    $part = new ExamPart([
        'questions' => [[
            'text' => 'What general term describes disruptive or unauthorized-access software?',
            'type' => 'identification',
            'points' => 3,
            'correct_answer' => 'Virus',
            'accepted_answers' => [['answer' => 'Malware']],
        ]],
    ]);

    $activeQuestion = ExamPartSerializer::one($part, false)['questions'][0];
    $reviewQuestion = ExamPartSerializer::one($part, true)['questions'][0];

    expect($activeQuestion)->not->toHaveKey('accepted_answers')
        ->and($reviewQuestion['accepted_answers'])->toBe(['Virus', 'Malware']);
});

it('serializes Matching Type prompts and choices without exposing the correct mapping', function () {
    $part = new ExamPart([
        'questions' => [[
            'text' => 'Match each SEO pillar with its description.',
            'type' => 'matching',
            'matching_items' => [
                ['prompt' => 'Technical SEO', 'answer' => 'Crawlability', 'points' => 2],
                ['prompt' => 'On-page SEO', 'answer' => 'Content and headings', 'points' => 3],
            ],
        ]],
    ]);

    $question = ExamPartSerializer::one($part, false)['questions'][0];

    expect($question['points'])->toBe(5.0)
        ->and($question['matching_items'])->toMatchArray([
            ['index' => 0, 'prompt' => 'Technical SEO', 'points' => 2.0],
            ['index' => 1, 'prompt' => 'On-page SEO', 'points' => 3.0],
        ])
        ->and($question['matching_items'][0])->not->toHaveKey('answer')
        ->and($question['matching_options'])->toHaveCount(2)
        ->and($question['matching_options'])->toContain(['value' => 'Crawlability', 'text' => 'Crawlability']);
});
it('caps Enumeration slots at answer_count while keeping every accepted answer gradable', function () {
    $part = new ExamPart([
        'questions' => [[
            'text' => 'Name two of the four SEO pillars.',
            'type' => 'enumeration',
            'answer_count' => 2,
            'enumeration_items' => [
                ['answer' => 'Technical SEO', 'points' => 2],
                ['answer' => 'On-page SEO', 'points' => 3],
                ['answer' => 'Off-page SEO', 'points' => 5],
                ['answer' => 'Local SEO', 'points' => 4],
            ],
        ]],
    ]);

    $question = ExamPartSerializer::one($part, false)['questions'][0];

    expect($question['points'])->toBe(9.0)
        ->and($question['enumeration_answer_count'])->toBe(2)
        ->and($question['enumeration_items'])->toBe([
            ['points' => 2.0],
            ['points' => 3.0],
        ]);
});

it('serializes Fill in the Blanks slots without exposing the expected words', function () {
    $part = new ExamPart([
        'questions' => [[
            'text' => 'The capital of France is [blank].',
            'type' => 'fill_in_blanks',
            'blanks' => [
                ['answer' => 'Paris', 'accepted_answers' => ['paris'], 'points' => 3],
            ],
        ]],
    ]);

    $activeQuestion = ExamPartSerializer::one($part, false)['questions'][0];
    $reviewQuestion = ExamPartSerializer::one($part, true)['questions'][0];

    expect($activeQuestion['points'])->toBe(3.0)
        ->and($activeQuestion['type_label'])->toBe('Fill in the Blanks')
        ->and($activeQuestion['blanks'])->toBe([['index' => 0, 'points' => 3.0]])
        ->and($reviewQuestion['blanks'][0])->toMatchArray([
            'answer' => 'Paris',
            'accepted_answers' => ['paris'],
        ]);
});

it('serializes Sequencing steps in a stable shuffle without revealing their order', function () {
    $part = new ExamPart([
        'questions' => [[
            'text' => 'Order the water cycle steps.',
            'type' => 'sequencing',
            'sequence_items' => [
                ['text' => 'Evaporation', 'points' => 1],
                ['text' => 'Condensation', 'points' => 1],
                ['text' => 'Precipitation', 'points' => 1],
                ['text' => 'Collection', 'points' => 1],
            ],
        ]],
    ]);

    $first = ExamPartSerializer::one($part, false)['questions'][0];
    $second = ExamPartSerializer::one($part, false)['questions'][0];

    expect($first['points'])->toBe(4.0)
        ->and($first['sequence_items'])->toHaveCount(4)
        ->and(collect($first['sequence_items'])->pluck('text')->all())->toBe(
            collect($second['sequence_items'])->pluck('text')->all(),
        )
        ->and($first['sequence_items'][0])->toHaveKeys(['id', 'text', 'points'])
        ->and($first['sequence_items'][0])->not->toHaveKey('index');

    $review = ExamPartSerializer::one($part, true)['questions'][0];

    expect($review['sequence_items'][0])
        ->toHaveKeys(['id', 'index', 'text', 'points']);
});

it('exposes an uploaded question image as a public URL', function () {
    $part = new ExamPart([
        'questions' => [[
            'text' => 'Identify the structure in the diagram.',
            'type' => 'identification',
            'correct_answer' => 'Mitochondrion',
            'image_path' => 'https://cdn.example.com/exam-questions/mitochondrion.png',
        ]],
    ]);

    $question = ExamPartSerializer::one($part, false)['questions'][0];

    expect($question['image_url'])->toBe('https://cdn.example.com/exam-questions/mitochondrion.png');
});
