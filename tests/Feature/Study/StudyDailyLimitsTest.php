<?php

use App\Models\StudyDeck;
use App\Models\User;
use App\Study\StudyDailyLimits;
use App\Support\StudyPreferences;

it('caps new cards at the daily goal', function () {
    $student = User::factory()->create();

    StudyPreferences::save($student, [
        'goals' => ['pass_exams'],
        'subjects' => [],
        'level' => 'starting',
        'daily_minutes' => 5,
    ]);

    $deck = StudyDeck::factory()->create([
        'new_cards_per_day' => 20,
        'reviews_per_day' => 100,
    ]);

    $limits = app(StudyDailyLimits::class)->forDeck($deck, $student);

    expect($limits['new'])->toBe(5)
        ->and($limits['new_limit'])->toBe(5)
        ->and($limits['reviews'])->toBe(100);
});

it('never raises a deck limit that is already lower', function () {
    $student = User::factory()->create();

    StudyPreferences::save($student, [
        'goals' => ['keep_up'],
        'subjects' => [],
        'level' => 'confident',
        'daily_minutes' => 20,
    ]);

    $deck = StudyDeck::factory()->create([
        'new_cards_per_day' => 3,
        'reviews_per_day' => 100,
    ]);

    $limits = app(StudyDailyLimits::class)->forDeck($deck, $student);

    expect($limits['new'])->toBe(3)
        ->and($limits['new_limit'])->toBe(3);
});

it('keeps the deck limit when the student set no plan', function () {
    $student = User::factory()->create();

    $deck = StudyDeck::factory()->create([
        'new_cards_per_day' => 12,
        'reviews_per_day' => 100,
    ]);

    $limits = app(StudyDailyLimits::class)->forDeck($deck, $student);

    expect($limits['new'])->toBe(12)
        ->and($limits['new_limit'])->toBe(12);
});
