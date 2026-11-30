<?php

use App\Filament\Resources\StudyDecks\StudyDeckResource;
use App\Models\StudyCard;
use App\Models\StudyDeck;
use App\Models\User;
use Filament\Facades\Filament;

beforeEach(function () {
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('lists study decks for an administrator', function () {
    $deck = StudyDeck::factory()->published()->create();
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->get(StudyDeckResource::getUrl('index'))
        ->assertOk()
        ->assertSee($deck->title);
});

it('renders the deck creation form', function () {
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->get(StudyDeckResource::getUrl('create'))
        ->assertOk()
        ->assertSee('Deck details')
        ->assertSee('Study settings');
});

it('renders the deck edit page with its cards', function () {
    $deck = StudyDeck::factory()->create();
    StudyCard::factory()->for($deck, 'deck')->create(['front' => 'What is osmosis?']);
    $admin = User::factory()->superAdmin()->create();

    $this->actingAs($admin)
        ->get(StudyDeckResource::getUrl('edit', ['record' => $deck]))
        ->assertOk()
        ->assertSee($deck->title);
});
