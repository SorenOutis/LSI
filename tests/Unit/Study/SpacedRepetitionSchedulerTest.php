<?php

use App\Enums\StudyRating;
use App\Study\CardStateSnapshot;
use App\Study\SpacedRepetitionScheduler;
use Carbon\CarbonImmutable;

function studyScheduler(array $overrides = []): SpacedRepetitionScheduler
{
    return new SpacedRepetitionScheduler($overrides);
}

function studyNow(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-01-01 08:00:00');
}

it('graduates a new card to one day on good', function () {
    $result = studyScheduler()->schedule(new CardStateSnapshot, StudyRating::Good, studyNow());

    expect($result->state)->toBe('review')
        ->and($result->intervalDays)->toBe(1)
        ->and($result->easeFactor)->toBe(2.5)
        ->and($result->repetitions)->toBe(1)
        ->and($result->isMastered)->toBeFalse()
        ->and($result->dueAt->toDateTimeString())->toBe('2026-01-02 08:00:00');
});

it('gives a new card four days and a bonus on easy', function () {
    $result = studyScheduler()->schedule(new CardStateSnapshot, StudyRating::Easy, studyNow());

    expect($result->state)->toBe('review')
        ->and($result->intervalDays)->toBe(4)
        ->and($result->easeFactor)->toBe(2.65)
        ->and($result->dueAt->toDateTimeString())->toBe('2026-01-05 08:00:00');
});

it('keeps a hard new card in learning for ten minutes', function () {
    $result = studyScheduler()->schedule(new CardStateSnapshot, StudyRating::Hard, studyNow());

    expect($result->state)->toBe('learning')
        ->and($result->intervalDays)->toBe(0)
        ->and($result->easeFactor)->toBe(2.35)
        ->and($result->repetitions)->toBe(1)
        ->and($result->dueAt->toDateTimeString())->toBe('2026-01-01 08:10:00');
});

it('sends a failed new card back to learning without counting a lapse', function () {
    $result = studyScheduler()->schedule(new CardStateSnapshot, StudyRating::Again, studyNow());

    expect($result->state)->toBe('learning')
        ->and($result->intervalDays)->toBe(0)
        ->and($result->easeFactor)->toBe(2.3)
        ->and($result->repetitions)->toBe(0)
        ->and($result->lapses)->toBe(0)
        ->and($result->dueAt->toDateTimeString())->toBe('2026-01-01 08:10:00');
});

it('relearns a failed review card and counts the lapse', function () {
    $state = new CardStateSnapshot(
        state: 'review',
        easeFactor: 2.5,
        intervalDays: 10,
        repetitions: 4,
        lapses: 1,
    );

    $result = studyScheduler()->schedule($state, StudyRating::Again, studyNow());

    expect($result->state)->toBe('relearning')
        ->and($result->intervalDays)->toBe(0)
        ->and($result->easeFactor)->toBe(2.3)
        ->and($result->repetitions)->toBe(0)
        ->and($result->lapses)->toBe(2);
});

it('multiplies the interval by ease on good', function () {
    $state = new CardStateSnapshot(
        state: 'review',
        easeFactor: 2.5,
        intervalDays: 10,
        repetitions: 4,
    );

    $result = studyScheduler()->schedule($state, StudyRating::Good, studyNow());

    expect($result->intervalDays)->toBe(25)
        ->and($result->easeFactor)->toBe(2.5)
        ->and($result->dueAt->toDateTimeString())->toBe('2026-01-26 08:00:00');
});

it('shrinks growth on hard and grows faster on easy', function () {
    $state = new CardStateSnapshot(
        state: 'review',
        easeFactor: 2.5,
        intervalDays: 10,
        repetitions: 4,
    );

    $hard = studyScheduler()->schedule($state, StudyRating::Hard, studyNow());
    $easy = studyScheduler()->schedule($state, StudyRating::Easy, studyNow());

    expect($hard->intervalDays)->toBe(12)
        ->and($hard->easeFactor)->toBe(2.35)
        ->and($easy->intervalDays)->toBe(34)
        ->and($easy->easeFactor)->toBe(2.65);
});

it('never drops ease below the floor', function () {
    $scheduler = studyScheduler();
    $state = new CardStateSnapshot(state: 'review', easeFactor: 2.5, intervalDays: 10, repetitions: 4);

    for ($i = 0; $i < 10; $i++) {
        $result = $scheduler->schedule($state, StudyRating::Again, studyNow());
        $state = new CardStateSnapshot(
            state: $result->state,
            easeFactor: $result->easeFactor,
            intervalDays: $result->intervalDays,
            repetitions: $result->repetitions,
            lapses: $result->lapses,
        );
    }

    expect($result->easeFactor)->toBe(1.3);
});

it('never raises ease above the ceiling', function () {
    $scheduler = studyScheduler();
    $state = new CardStateSnapshot(state: 'review', easeFactor: 2.8, intervalDays: 10, repetitions: 4);

    for ($i = 0; $i < 5; $i++) {
        $result = $scheduler->schedule($state, StudyRating::Easy, studyNow());
        $state = new CardStateSnapshot(
            state: $result->state,
            easeFactor: $result->easeFactor,
            intervalDays: $result->intervalDays,
            repetitions: $result->repetitions,
        );
    }

    expect($result->easeFactor)->toBe(2.8);
});

it('caps the interval at one year', function () {
    $state = new CardStateSnapshot(state: 'review', easeFactor: 2.5, intervalDays: 300, repetitions: 9);

    $result = studyScheduler()->schedule($state, StudyRating::Good, studyNow());

    expect($result->intervalDays)->toBe(365)
        ->and($result->dueAt->toDateTimeString())->toBe('2027-01-01 08:00:00');
});

it('marks a card mastered at the mastery interval', function () {
    $scheduler = studyScheduler();
    $below = new CardStateSnapshot(state: 'review', easeFactor: 2.0, intervalDays: 10, repetitions: 5);
    $at = new CardStateSnapshot(state: 'review', easeFactor: 2.5, intervalDays: 21, repetitions: 5);

    expect($scheduler->schedule($below, StudyRating::Good, studyNow())->isMastered)->toBeFalse()
        ->and($scheduler->schedule($at, StudyRating::Good, studyNow())->isMastered)->toBeTrue();
});

it('honors a custom interval cap', function () {
    $state = new CardStateSnapshot(state: 'review', easeFactor: 2.5, intervalDays: 20, repetitions: 3);

    $result = studyScheduler(['max_interval_days' => 30])
        ->schedule($state, StudyRating::Good, studyNow());

    expect($result->intervalDays)->toBe(30);
});

it('returns a future due date for every rating', function () {
    $now = studyNow();
    $scheduler = studyScheduler();

    foreach (StudyRating::cases() as $rating) {
        $result = $scheduler->schedule(new CardStateSnapshot, $rating, $now);

        expect($result->dueAt->greaterThan($now))->toBeTrue();
    }
});
