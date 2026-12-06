<?php

use App\Enums\StudyDeckStatus;
use App\Filament\Resources\StudyDeckCategories\Pages\CreateStudyDeckCategory;
use App\Filament\Resources\StudyDeckCategories\Pages\EditStudyDeckCategory;
use App\Filament\Resources\StudyDeckCategories\StudyDeckCategoryResource;
use App\Filament\Resources\StudyDecks\Pages\CreateStudyDeck;
use App\Models\Season;
use App\Models\Section;
use App\Models\StudyDeck;
use App\Models\StudyDeckCategory;
use App\Models\User;
use App\Models\Workspace;
use Filament\Facades\Filament;
use Inertia\Testing\AssertableInertia as Assert;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('admin'));

    $this->workspace = Workspace::factory()->create();
    $this->admin = User::factory()->superAdmin()->create();
    $this->admin->forceFill(['current_workspace_id' => $this->workspace->id])->save();
});

it('lets an administrator manage study deck categories', function () {
    $category = StudyDeckCategory::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Algorithms',
    ]);

    $this->actingAs($this->admin)
        ->get(StudyDeckCategoryResource::getUrl('index'))
        ->assertOk()
        ->assertSee('Algorithms');

    Livewire::test(CreateStudyDeckCategory::class)
        ->fillForm([
            'name' => 'Data structures',
            'slug' => 'data-structures',
            'description' => 'Lists, trees and hash maps.',
            'sort_order' => 2,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $created = StudyDeckCategory::query()->where('slug', 'data-structures')->firstOrFail();

    expect($created->workspace_id)->toBe($this->workspace->id);

    Livewire::test(EditStudyDeckCategory::class, ['record' => $created->getKey()])
        ->fillForm(['name' => 'Data structures & trees'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($created->fresh()->name)->toBe('Data structures & trees');
});

it('saves a category and lesson length when creating a study deck', function () {
    $category = StudyDeckCategory::factory()->forWorkspace($this->workspace)->create();
    $section = Section::factory()->create(['workspace_id' => $this->workspace->id]);

    $this->actingAs($this->admin);

    Livewire::test(CreateStudyDeck::class)
        ->fillForm([
            'title' => 'Big-O notation',
            'description' => 'Complexity analysis for the algorithms unit.',
            'subject' => 'Computer Science',
            'study_deck_category_id' => $category->id,
            'estimated_minutes' => 45,
            'sections' => [$section->id],
            'status' => StudyDeckStatus::Draft->value,
            'practice_xp' => 10,
            'new_cards_per_day' => 20,
            'reviews_per_day' => 100,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas('study_decks', [
        'title' => 'Big-O notation',
        'study_deck_category_id' => $category->id,
        'estimated_minutes' => 45,
    ]);
});

it('filters the student study hub by category and exposes lesson length', function () {
    $season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);
    $section = Section::factory()->forSeason($season)->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $student = User::factory()->create();
    $student->sections()->attach($section->id, ['season_id' => $season->id]);

    $algorithms = StudyDeckCategory::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Algorithms',
        'slug' => 'algorithms',
        'sort_order' => 1,
    ]);
    $networks = StudyDeckCategory::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Networks',
        'slug' => 'networks',
        'sort_order' => 2,
    ]);

    StudyDeck::factory()->published()->forWorkspace($this->workspace)->create([
        'title' => 'Sorting deep dive',
        'study_deck_category_id' => $algorithms->id,
        'estimated_minutes' => 50,
    ]);
    StudyDeck::factory()->published()->forWorkspace($this->workspace)->create([
        'title' => 'TCP handshake',
        'study_deck_category_id' => $networks->id,
        'estimated_minutes' => 40,
    ]);

    $this->actingAs($student)
        ->get(route('study.index', ['category' => 'algorithms']))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Index')
            ->has('decks', 1)
            ->where('decks.0.title', 'Sorting deep dive')
            ->where('decks.0.estimated_minutes', 50)
            ->where('decks.0.category.slug', 'algorithms')
            ->where('filters.category', 'algorithms')
            ->has('categories', 2)
            ->where('categories.0.name', 'Algorithms')
            ->where('categories.0.decks_count', 1)
            ->where('categories.1.name', 'Networks'));
});

it('shows the category and lesson length on a deck page', function () {
    $season = Season::factory()->active()->create(['workspace_id' => $this->workspace->id]);
    $section = Section::factory()->forSeason($season)->create([
        'workspace_id' => $this->workspace->id,
    ]);
    $student = User::factory()->create();
    $student->sections()->attach($section->id, ['season_id' => $season->id]);

    $category = StudyDeckCategory::factory()->forWorkspace($this->workspace)->create([
        'name' => 'Algorithms',
        'slug' => 'algorithms',
    ]);
    $deck = StudyDeck::factory()->published()->forWorkspace($this->workspace)->create([
        'study_deck_category_id' => $category->id,
        'estimated_minutes' => 55,
    ]);

    $this->actingAs($student)
        ->get(route('study.show', $deck))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Study/Show')
            ->where('deck.category.name', 'Algorithms')
            ->where('deck.estimated_minutes', 55));
});
