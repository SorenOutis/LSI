<?php

use App\Models\AiBot;
use App\Models\Workspace;
use Inertia\Testing\AssertableInertia as Assert;

it('shares dynamic bot profiles from AiBot records to the welcome page', function () {
    $workspace = Workspace::factory()->create();

    $bot = AiBot::factory()->create([
        'workspace_id' => $workspace->id,
        'kind' => AiBot::KIND_COORDINATOR,
        'slug' => 'chief',
        'name' => 'Holiday Chief',
        'title' => 'Coordinates festive workflows and approvals.',
        'avatar' => 'ai-bots/holiday-chief.png',
        'is_active' => true,
    ]);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Welcome')
            ->where('botProfiles.chief.name', 'Holiday Chief')
            ->where('botProfiles.chief.role', 'Coordinates festive workflows and approvals.')
            ->where('botProfiles.chief.avatarUrl', fn ($url) => is_string($url) && str_contains($url, 'ai-bots/holiday-chief.png'))
        );

    $bot->update([
        'name' => 'Winter Coordinator',
        'title' => 'Updated role description.',
    ]);

    $this->get('/')
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('Welcome')
            ->where('botProfiles.chief.name', 'Winter Coordinator')
            ->where('botProfiles.chief.role', 'Updated role description.')
        );
});
