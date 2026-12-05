<?php

use App\Models\GamificationHistory;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyCard;
use App\Models\StudyDailyAward;
use App\Models\StudyDeck;
use App\Models\StudyReviewLog;
use App\Models\StudySession;
use App\Models\User;
use App\Models\Workspace;
use App\Study\StudyXpService;
use App\Support\WorkspaceContext;
use Carbon\CarbonImmutable;

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-11-30 10:00:00');

    $this->workspace = Workspace::factory()->create();
    app(WorkspaceContext::class)->set($this->workspace);
    $this->user = User::factory()->create(['current_workspace_id' => $this->workspace->id]);
});

afterEach(function (): void {
    CarbonImmutable::setTestNow();
});

function studyXpCardLog(User $user, StudyCard $card, CarbonImmutable $now): StudyReviewLog
{
    return StudyReviewLog::factory()->create([
        'user_id' => $user->id,
        'study_card_id' => $card->id,
        'reviewed_at' => $now,
    ]);
}

it('pays one xp for the first review of a card each day', function () {
    $card = StudyCard::factory()->create();
    $now = CarbonImmutable::now();

    studyXpCardLog($this->user, $card, $now);

    expect(app(StudyXpService::class)->awardCardReview($this->user, $card->id, $now))->toBe(1);

    $award = StudyDailyAward::query()->where('user_id', $this->user->id)->firstOrFail();

    expect($award->cards_reviewed)->toBe(1)
        ->and($award->xp_awarded)->toBe(1)
        ->and(GamificationHistory::query()->where('user_id', $this->user->id)->count())->toBe(1);
});

it('does not pay twice for the same card on the same day', function () {
    $card = StudyCard::factory()->create();
    $now = CarbonImmutable::now();

    studyXpCardLog($this->user, $card, $now);
    app(StudyXpService::class)->awardCardReview($this->user, $card->id, $now);

    studyXpCardLog($this->user, $card, $now);

    expect(app(StudyXpService::class)->awardCardReview($this->user, $card->id, $now))->toBe(0);

    $award = StudyDailyAward::query()->where('user_id', $this->user->id)->firstOrFail();

    expect($award->cards_reviewed)->toBe(2)
        ->and($award->xp_awarded)->toBe(1)
        ->and(GamificationHistory::query()->where('user_id', $this->user->id)->count())->toBe(1);
});

it('stops paying once the daily xp cap is reached', function () {
    config(['study.daily.xp_per_card' => 30, 'study.daily.xp_daily_cap' => 40]);

    $now = CarbonImmutable::now();
    $service = app(StudyXpService::class);
    $awarded = [];

    foreach (range(1, 3) as $index) {
        $card = StudyCard::factory()->create(['front' => "Card {$index}"]);
        studyXpCardLog($this->user, $card, $now);
        $awarded[] = $service->awardCardReview($this->user, $card->id, $now);
    }

    expect($awarded)->toBe([30, 10, 0]);

    $award = StudyDailyAward::query()->where('user_id', $this->user->id)->firstOrFail();

    expect($award->xp_awarded)->toBe(40)
        ->and($award->cards_reviewed)->toBe(3);
});

it('pays practice xp once per deck and not again on a replay', function () {
    $now = CarbonImmutable::now();
    $service = app(StudyXpService::class);
    $deck = StudyDeck::factory()->create(['practice_xp' => 10]);

    $first = StudySession::factory()->for($deck, 'deck')->create([
        'user_id' => $this->user->id,
        'mode' => StudySession::MODE_PRACTICE,
    ]);
    $replay = StudySession::factory()->for($deck, 'deck')->create([
        'user_id' => $this->user->id,
        'mode' => StudySession::MODE_PRACTICE,
    ]);

    expect($service->awardPracticeCompletion($this->user, $now, $first))->toBe(10)
        ->and($first->fresh()->xp_awarded)->toBe(10)
        ->and($service->awardPracticeCompletion($this->user, $now, $replay))->toBe(0)
        ->and($replay->fresh()->xp_awarded)->toBe(0);

    $award = StudyDailyAward::query()->where('user_id', $this->user->id)->firstOrFail();

    expect($award->practice_completed)->toBe(2)
        ->and($award->practice_xp)->toBe(10);
});

it('pays practice xp for each different deck', function () {
    $now = CarbonImmutable::now();
    $service = app(StudyXpService::class);

    $firstDeck = StudyDeck::factory()->create(['practice_xp' => 10]);
    $secondDeck = StudyDeck::factory()->create(['practice_xp' => 15]);

    $first = StudySession::factory()->for($firstDeck, 'deck')->create([
        'user_id' => $this->user->id,
        'mode' => StudySession::MODE_PRACTICE,
    ]);
    $second = StudySession::factory()->for($secondDeck, 'deck')->create([
        'user_id' => $this->user->id,
        'mode' => StudySession::MODE_PRACTICE,
    ]);

    expect($service->awardPracticeCompletion($this->user, $now, $first))->toBe(10)
        ->and($service->awardPracticeCompletion($this->user, $now, $second))->toBe(15);

    $award = StudyDailyAward::query()->where('user_id', $this->user->id)->firstOrFail();

    expect($award->practice_completed)->toBe(2)
        ->and($award->practice_xp)->toBe(25);
});

it('falls back to one practice award per day without a session', function () {
    $now = CarbonImmutable::now();
    $service = app(StudyXpService::class);

    expect($service->awardPracticeCompletion($this->user, $now))->toBe(10)
        ->and($service->awardPracticeCompletion($this->user, $now))->toBe(0);

    $award = StudyDailyAward::query()->where('user_id', $this->user->id)->firstOrFail();

    expect($award->practice_completed)->toBe(2)
        ->and($award->practice_xp)->toBe(10);
});

it('mirrors xp into the active season and enrolled section exactly once', function () {
    $season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);
    $section = Section::factory()->forSeason($season)->create(['workspace_id' => $this->workspace->id]);
    $this->user->sections()->attach($section->id, ['season_id' => $season->id]);

    $card = StudyCard::factory()->create();
    $now = CarbonImmutable::now();
    studyXpCardLog($this->user, $card, $now);

    app(StudyXpService::class)->awardCardReview($this->user, $card->id, $now);

    $seasonProgress = $this->user->seasonProgress()->where('season_id', $season->id)->firstOrFail();
    $sectionProgress = $this->user->sectionProgress()->where('section_id', $section->id)->firstOrFail();

    expect((float) $seasonProgress->exp)->toBe(1.0)
        ->and((float) $sectionProgress->exp)->toBe(1.0)
        ->and((float) $this->user->fresh()->exp)->toBe(1.0);
});
