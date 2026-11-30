<?php

use App\Enums\StudyCardType;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Study\StudyCsvImporter;
use App\Study\StudyCsvImportException;

function studyCsvFile(string $contents): string
{
    $path = tempnam(sys_get_temp_dir(), 'study-csv-');
    file_put_contents($path, $contents);

    return $path;
}

it('imports every supported card type from a csv sheet', function () {
    $deck = StudyDeck::factory()->create();

    $path = studyCsvFile(implode("\n", [
        'front,back,type,options,answer,tags',
        'What is ATP?,Energy currency,basic,,,biology',
        'Capital of the Philippines?,Manila,multiple_choice,*Manila|Cebu|Davao,,geography|facts',
        'The sky is blue.,,true_false,,True,',
        'Water formula?,H2O,identification,,H2O|water,chemistry',
        'Cell powerhouse,Mitochondria,cloze,,,',
    ]));

    try {
        $result = app(StudyCsvImporter::class)->import($deck, $path);
    } finally {
        @unlink($path);
    }

    expect($result['created'])->toBe(5);

    $cards = StudyCard::query()->where('study_deck_id', $deck->id)->orderBy('position')->get();

    expect($cards)->toHaveCount(5)
        ->and($cards[0]->type)->toBe(StudyCardType::Basic)
        ->and($cards[1]->type)->toBe(StudyCardType::MultipleChoice)
        ->and($cards[1]->answer_text)->toBe('A')
        ->and($cards[1]->options[0]['is_correct'])->toBeTrue()
        ->and($cards[1]->options[1]['is_correct'])->toBeFalse()
        ->and($cards[1]->tags)->toBe(['geography', 'facts'])
        ->and($cards[2]->type)->toBe(StudyCardType::TrueFalse)
        ->and($cards[2]->answer_text)->toBe('True')
        ->and($cards[3]->type)->toBe(StudyCardType::Identification)
        ->and($cards[3]->answer_text)->toBe('H2O|water')
        ->and($cards[4]->type)->toBe(StudyCardType::Cloze);
});

it('resolves a multiple choice answer given as the option text', function () {
    $deck = StudyDeck::factory()->create();
    $path = studyCsvFile("front,type,options,answer\nPick one,multiple_choice,Alpha|Beta|Gamma,Beta\n");

    try {
        app(StudyCsvImporter::class)->import($deck, $path);
    } finally {
        @unlink($path);
    }

    $card = StudyCard::query()->where('study_deck_id', $deck->id)->firstOrFail();

    expect($card->answer_text)->toBe('B')
        ->and(collect($card->options)->firstWhere('is_correct', true)['text'])->toBe('Beta');
});

it('reports every bad row and writes nothing', function () {
    $deck = StudyDeck::factory()->create();
    $path = studyCsvFile(implode("\n", [
        'front,back,type,options,answer',
        ',missing front,basic,,',
        'Unknown,x,nonsense,,',
        'No options,x,multiple_choice,,',
        'Two correct,x,multiple_choice,*A|*B,',
    ]));

    try {
        app(StudyCsvImporter::class)->import($deck, $path);
        $this->fail('Expected the import to fail.');
    } catch (StudyCsvImportException $exception) {
        expect($exception->errors)->toHaveCount(4)
            ->and($exception->errors[0])->toContain('Row 2')
            ->and($exception->errors[1])->toContain('unknown type')
            ->and($exception->errors[2])->toContain('options are required')
            ->and($exception->errors[3])->toContain('only one option');
    } finally {
        @unlink($path);
    }

    expect(StudyCard::query()->where('study_deck_id', $deck->id)->count())->toBe(0);
});

it('appends imported cards after the existing positions', function () {
    $deck = StudyDeck::factory()->create();
    StudyCard::factory()->for($deck, 'deck')->create(['position' => 4]);
    $path = studyCsvFile("front,back\nFirst,One\nSecond,Two\n");

    try {
        app(StudyCsvImporter::class)->import($deck, $path);
    } finally {
        @unlink($path);
    }

    expect(StudyCard::query()->where('study_deck_id', $deck->id)->orderBy('position')->pluck('position')->all())
        ->toBe([4, 5, 6]);
});

it('refuses sheets larger than the row guard', function () {
    $deck = StudyDeck::factory()->create();
    $rows = ['front,back'];

    for ($i = 0; $i < StudyCsvImporter::MAX_ROWS + 1; $i++) {
        $rows[] = "Card {$i},Back {$i}";
    }

    $path = studyCsvFile(implode("\n", $rows));

    try {
        app(StudyCsvImporter::class)->import($deck, $path);
        $this->fail('Expected the import to fail.');
    } catch (StudyCsvImportException $exception) {
        expect($exception->errors[0])->toContain('more than '.StudyCsvImporter::MAX_ROWS);
    } finally {
        @unlink($path);
    }
});
