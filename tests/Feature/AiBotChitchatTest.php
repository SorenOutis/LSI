<?php

use App\Ai\Agents\BotChitchatAgent;
use App\Filament\Pages\AiSettings;
use App\Filament\Resources\PlatformAiBots\Pages\BotOperations;
use App\Filament\Resources\PlatformAiBots\PlatformAiBotResource;
use App\Jobs\RunAiBotChitchat;
use App\Models\AiBot;
use App\Models\AiBotTeamMessage;
use App\Models\Setting;
use App\Models\User;
use App\Models\Workspace;
use App\Services\AiBotChitchatService;
use App\Support\AiBotChitchat;
use App\Support\AiBotsGate;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Cache;
use Livewire\Livewire;

beforeEach(function () {
    Cache::flush();
    $this->workspace = Workspace::factory()->create(['name' => 'Office One']);
    $this->superAdmin = User::factory()->superAdmin()->create();
    $this->superAdmin->forceFill(['current_workspace_id' => $this->workspace->id])->save();

    $this->chief = AiBot::factory()->coordinator()->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Chief of Staff',
        'title' => 'Coordinator',
    ]);

    $this->registrar = AiBot::factory()->create([
        'workspace_id' => $this->workspace->id,
        'name' => 'Registrar',
        'title' => 'Enrollment Specialist',
    ]);
});

it('fails over to the next chitchat provider when the first slot fails without touching main provider config', function () {
    AiBotsGate::setEnabled(true);
    AiBotChitchat::setEnabled(true);

    Setting::setGlobal('ai_provider', 'gemini');
    config(['ai.providers.gemini.key' => 'main-gemini-secret']);

    Setting::setGlobal(AiBotChitchat::PROVIDERS_KEY, json_encode([
        [
            'id' => 'slot-1',
            'label' => 'Groq Free #1',
            'provider' => 'groq',
            'model' => 'llama-3.1-8b-instant',
            'api_key' => 'gsk_rate_limited',
            'enabled' => true,
        ],
        [
            'id' => 'slot-2',
            'label' => 'xAI Grok Backup',
            'provider' => 'xai',
            'model' => 'grok-3-mini',
            'api_key' => 'xai_working_key',
            'enabled' => true,
        ],
    ], JSON_THROW_ON_ERROR));

    $calls = 0;
    BotChitchatAgent::fake(function () use (&$calls): string {
        $calls++;

        if ($calls === 1) {
            throw new RuntimeException('429 rate limit exceeded');
        }

        return json_encode([
            'opener' => 'Coffee machine is humming nicely today!',
            'reply' => 'Right? Keeping the inbox tidy before noon.',
        ], JSON_THROW_ON_ERROR);
    });

    $messages = app(AiBotChitchatService::class)->generateExchange($this->workspace);

    expect($messages)->toHaveCount(2);
    expect($messages[0]->kind)->toBe(AiBotTeamMessage::KIND_CHITCHAT);
    expect($messages[0]->body)->toBe('Coffee machine is humming nicely today!');
    expect($messages[1]->body)->toBe('Right? Keeping the inbox tidy before noon.');

    expect(AiBotChitchat::isProviderCoolingDown('slot-1'))->toBeTrue();
    expect(AiBotChitchat::isProviderCoolingDown('slot-2'))->toBeFalse();
    expect(AiBotChitchat::lastUsedProvider()['id'] ?? null)->toBe('slot-2');

    // Ephemeral chitchat slot is cleaned up and main provider config is untouched.
    expect(config('ai.providers.chitchat_slot'))->toBeNull();
    expect(config('ai.providers.gemini.key'))->toBe('main-gemini-secret');
    expect(Setting::get('ai_provider'))->toBe('gemini');
});

it('respects the kill switch, chitchat toggle, interval, and daily cap', function () {
    AiBotChitchat::setEnabled(true);
    Setting::setGlobal(AiBotChitchat::INTERVAL_MINUTES_KEY, '20');
    Setting::setGlobal(AiBotChitchat::DAILY_CAP_KEY, '1');
    Setting::setGlobal(AiBotChitchat::PROVIDERS_KEY, json_encode([[
        'id' => 'slot-groq',
        'label' => 'Groq',
        'provider' => 'groq',
        'model' => 'llama-3.1-8b-instant',
        'api_key' => 'gsk_test',
        'enabled' => true,
    ]], JSON_THROW_ON_ERROR));

    BotChitchatAgent::fake([
        '{"opener":"Morning!","reply":"Ready for patrol!"}',
        '{"opener":"Second?","reply":"Should not run."}',
    ]);

    // Kill switch off -> nothing runs.
    AiBotsGate::setEnabled(false);
    expect(app(AiBotChitchatService::class)->generateExchange($this->workspace))->toBe([]);

    // Chitchat off -> nothing runs.
    AiBotsGate::setEnabled(true);
    AiBotChitchat::setEnabled(false);
    expect(app(AiBotChitchatService::class)->generateExchange($this->workspace))->toBe([]);

    // Both on -> 1st exchange succeeds.
    AiBotChitchat::setEnabled(true);
    $first = app(AiBotChitchatService::class)->generateExchange($this->workspace);
    expect($first)->toHaveCount(2);

    // Interval blocks 2nd exchange.
    expect(app(AiBotChitchatService::class)->generateExchange($this->workspace))->toBe([]);

    // Daily cap of 1 blocks even when ignoreInterval is true.
    expect(app(AiBotChitchatService::class)->generateExchange($this->workspace, ignoreInterval: true))->toBe([]);
});

it('dispatches background chitchat jobs for eligible workspaces', function () {
    Bus::fake();
    AiBotsGate::setEnabled(true);
    AiBotChitchat::setEnabled(true);
    Setting::setGlobal('groq_api_key', 'gsk_platform_key');

    $this->artisan('ai:bot-chitchat --force')
        ->assertSuccessful();

    Bus::assertDispatched(RunAiBotChitchat::class, fn (RunAiBotChitchat $job): bool => $job->workspaceId === $this->workspace->id);
});

it('saves chitchat settings and failover pool in Platform Settings', function () {
    $this->actingAs($this->superAdmin);

    Livewire::test(AiSettings::class)
        ->set('data.ai_bot_chitchat_enabled', true)
        ->set('data.ai_bot_chitchat_interval_minutes', 10)
        ->set('data.ai_bot_chitchat_daily_cap', 30)
        ->set('data.ai_bot_chitchat_providers', [
            [
                'id' => 'groq-1',
                'label' => 'Groq Free #1',
                'provider' => 'groq',
                'model' => 'llama-3.1-8b-instant',
                'api_key' => 'gsk_123',
                'url' => null,
                'enabled' => true,
            ],
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    expect(AiBotChitchat::enabled())->toBeTrue();
    expect(AiBotChitchat::intervalMinutes())->toBe(10);
    expect(AiBotChitchat::dailyCap())->toBe(30);
    expect(AiBotChitchat::providers())->toHaveCount(1);
    expect(AiBotChitchat::providers()[0]['label'])->toBe('Groq Free #1');
});

it('renders the 3D office state and lets super admins trigger chitchat from Bot Operations', function () {
    AiBotsGate::setEnabled(true);
    AiBotChitchat::setEnabled(true);
    Setting::setGlobal('groq_api_key', 'gsk_platform_key');

    BotChitchatAgent::fake([
        '{"opener":"Desks look spotless!","reply":"All systems green!"}',
    ]);

    $this->actingAs($this->superAdmin)
        ->get(PlatformAiBotResource::getUrl('operations'))
        ->assertOk()
        ->assertSee('3D Office')
        ->assertSee('bot-office-3d-state')
        ->assertSee('Start dialogue');

    Livewire::test(BotOperations::class)
        ->call('triggerChitchat')
        ->assertNotified('Workplace dialogue posted');

    expect(AiBotTeamMessage::query()->where('kind', AiBotTeamMessage::KIND_CHITCHAT)->count())->toBe(2);
});
