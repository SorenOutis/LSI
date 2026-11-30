<?php

use App\Enums\StudyCardType;
use App\Enums\StudyDeckStatus;
use App\Models\Exam;
use App\Models\ExamPart;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\User;
use App\Study\ExamDeckBuilder;

beforeEach(function () {
    $this->admin = User::factory()->superAdmin()->create();
});

it('builds a draft deck from a closed exam and skips non-gradable questions', function () {
    $exam = Exam::factory()->closed()->create(['title' => 'Midterm']);
    ExamPart::factory()->forExam($exam)->multipleChoice(2)->create();
    ExamPart::factory()->forExam($exam)->identification(['Manila'])->create();
    ExamPart::factory()->forExam($exam)->essay(1)->create();

    $result = app(ExamDeckBuilder::class)->build($exam, null, $this->admin);

    expect($result['created'])->toBe(3)
        ->and($result['skipped'])->toBe(1)
        ->and($result['deck']->status)->toBe(StudyDeckStatus::Draft)
        ->and($result['deck']->source_type)->toBe('exam')
        ->and($result['deck']->source_exam_id)->toBe($exam->id)
        ->and($result['deck']->description)->toContain('Midterm');

    $cards = StudyCard::query()->where('study_deck_id', $result['deck']->id)->orderBy('position')->get();

    expect($cards->pluck('type')->all())->toBe([
        StudyCardType::MultipleChoice,
        StudyCardType::MultipleChoice,
        StudyCardType::Identification,
    ])
        ->and($cards[0]->answer_text)->toBe('B')
        ->and($cards[2]->answer_text)->toBe('Manila');
});

it('reads identification alternatives stored as answer arrays', function () {
    $exam = Exam::factory()->closed()->create();
    ExamPart::factory()->forExam($exam)->create([
        'type' => 'section',
        'points' => 1,
        'questions' => [[
            'text' => 'Are you handsome?',
            'type' => 'identification',
            'points' => 1,
            'correct_answer' => 'yes',
            'accepted_answers' => [['answer' => 'of course']],
        ]],
    ]);

    $result = app(ExamDeckBuilder::class)->build($exam, null, $this->admin);
    $card = $result['deck']->cards()->firstOrFail();

    expect($result['created'])->toBe(1)
        ->and($card->answer_text)->toBe('yes|of course');
});

it('refuses to copy a live exam answer key', function () {
    $exam = Exam::factory()->published()->create(['ends_at' => null]);

    expect(fn () => app(ExamDeckBuilder::class)->build($exam, null, $this->admin))
        ->toThrow(DomainException::class, 'still open');

    expect(StudyDeck::query()->where('source_exam_id', $exam->id)->exists())->toBeFalse();
});

it('allows a published exam whose window has ended', function () {
    $exam = Exam::factory()->published()->create(['ends_at' => now()->subMinute()]);
    ExamPart::factory()->forExam($exam)->trueFalse(1)->create();

    $result = app(ExamDeckBuilder::class)->build($exam, null, $this->admin);

    expect($result['created'])->toBe(1)
        ->and(StudyCard::query()->whereKey($result['deck']->cards()->first()->id)->value('type'))
        ->toBe(StudyCardType::TrueFalse);
});

it('limits the build to one part when asked', function () {
    $exam = Exam::factory()->closed()->create();
    $part = ExamPart::factory()->forExam($exam)->multipleChoice(1)->create();
    ExamPart::factory()->forExam($exam)->multipleChoice(1)->create();

    $result = app(ExamDeckBuilder::class)->build($exam, $part->id, $this->admin);

    expect($result['created'])->toBe(1);
});

it('targets the deck at the exam section and records the source', function () {
    $season = Season::factory()->active()->create();
    $section = Section::factory()->forSeason($season)->create();
    $exam = Exam::factory()->closed()->forSection($section)->create();
    ExamPart::factory()->forExam($exam)->multipleChoice(1)->create();

    $result = app(ExamDeckBuilder::class)->build($exam, null, $this->admin, 'Custom deck title');

    expect($result['deck']->title)->toBe('Custom deck title')
        ->and($result['deck']->sections()->pluck('sections.id')->all())->toBe([$section->id]);
});

it('fails when only non-gradable questions exist', function () {
    $exam = Exam::factory()->closed()->create();
    ExamPart::factory()->forExam($exam)->essay(2)->create();

    expect(fn () => app(ExamDeckBuilder::class)->build($exam, null, $this->admin))
        ->toThrow(DomainException::class, 'no multiple-choice');
});
