<?php

use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyCardState;
use App\Models\StudyDailyAward;
use App\Models\StudyDeck;
use App\Models\User;
use App\Models\Workspace;
use App\Study\StudyOverviewService;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function (): void {
    $this->workspace = Workspace::factory()->create();
    $this->season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);
    $this->section = Section::factory()->forSeason($this->season)->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Alpha',
    ]);

    $this->student = User::factory()->create();
    $this->student->sections()->attach($this->section->id, ['season_id' => $this->season->id]);

    $this->actingAs($this->student);
    $this->withoutVite();
});

function overviewDeck(User $user): StudyDeck
{
    $deck = StudyDeck::factory()
        ->published()
        ->forWorkspace(test()->workspace)
        ->create(['title' => 'Cell Biology', 'new_cards_per_day' => 20, 'reviews_per_day' => 100]);

    StudyCard::factory()->for($deck, 'deck')->create(['position' => 0, 'front' => 'New card']);

    $due = StudyCard::factory()->for($deck, 'deck')->create(['position' => 1, 'front' => 'Due card']);
    StudyCardState::factory()->due()->create([
        'user_id' => $user->id,
        'study_card_id' => $due->id,
    ]);

    return $deck;
}

it('summarises due, new and award totals for the dashboard', function () {
    $deck = overviewDeck($this->student);

    StudyDailyAward::create([
        'workspace_id' => $this->workspace->id,
        'user_id' => $this->student->id,
        'awarded_on' => CarbonImmutable::now()->startOfDay(),
        'cards_reviewed' => 2,
        'xp_awarded' => 2,
        'practice_completed' => 1,
        'practice_xp' => 10,
    ]);

    $summary = app(StudyOverviewService::class)->forUser($this->student, CarbonImmutable::now());

    expect($summary['due'])->toBe(1)
        ->and($summary['new'])->toBe(1)
        ->and($summary['reviews_today'])->toBe(2)
        ->and($summary['xp_today'])->toBe(12)
        ->and($summary['practice_today'])->toBe(1)
        ->and($summary['decks'][0]['id'])->toBe($deck->id)
        ->and($summary['decks'][0]['due'])->toBe(1)
        ->and($summary['decks'][0]['new'])->toBe(1);
});

it('respects the per-deck daily caps in the summary', function () {
    $deck = overviewDeck($this->student);
    $deck->update(['reviews_per_day' => 1, 'new_cards_per_day' => 0]);

    $summary = app(StudyOverviewService::class)->forUser($this->student, CarbonImmutable::now());

    expect($summary['due'])->toBe(1)
        ->and($summary['new'])->toBe(0);
});

it('passes the summary to the dashboard page', function () {
    overviewDeck($this->student);

    $this->get(route('dashboard'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Dashboard')
            ->where('studyToday.due', 1)
            ->where('studyToday.new', 1)
            ->where('studyToday.decks.0.title', 'Cell Biology'));
});

it('passes the summary to the activity hub study tab', function () {
    overviewDeck($this->student);

    $this->get(route('activities.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Activities/Index')
            ->where('studySummary.due', 1)
            ->where('studySummary.new', 1)
            ->where('studySummary.decks.0.title', 'Cell Biology'));
});
