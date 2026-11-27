<?php

namespace App\Filament\Resources\PlatformAiBots\Pages;

use App\Exceptions\PendingAiActionException;
use App\Filament\Pages\AiSettings;
use App\Filament\Resources\PlatformAiBots\PlatformAiBotResource;
use App\Jobs\RunAiBotChitchat;
use App\Jobs\RunAiBotRoutine;
use App\Models\AiBot;
use App\Models\AiBotRoutine;
use App\Models\PendingAiAction;
use App\Models\Workspace;
use App\Services\AiBotChitchatService;
use App\Services\AiBotOperationsDashboardService;
use App\Services\PendingAiActionService;
use App\Support\AiBotChitchat;
use App\Support\AiBotsGate;
use App\Support\WorkspaceContext;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;

/**
 * Interactive live control room for the bot roster.
 *
 * Operators can visually track each bot's live station (working, queued,
 * sleeping, needs help, or paused), wake/pause bots, trigger routines, and
 * approve or reject pending AI actions.
 */
class BotOperations extends Page
{
    protected static string $resource = PlatformAiBotResource::class;

    protected static ?string $title = 'Bot Operations';

    protected static ?string $breadcrumb = 'Operations';

    protected string $view = 'filament.pages.bot-operations';

    #[Url(as: 'workspace', except: '')]
    public string $workspaceFilter = '';

    #[Url(as: 'period', except: '7d')]
    public string $periodFilter = AiBotOperationsDashboardService::PERIOD_7_DAYS;

    #[Url(as: 'activity', except: 'all')]
    public string $activityFilter = AiBotOperationsDashboardService::ACTIVITY_ALL;

    #[Url(as: 'bot', except: '')]
    public string $botFilter = '';

    /** Pausing only stops the 4-second refresh; data remains readable. */
    public bool $polling = true;

    public int $activityPage = 1;

    public const ACTIVITY_PER_PAGE = 6;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            Action::make('togglePolling')
                ->label(fn (): string => $this->polling ? 'Pause live updates' : 'Resume live updates')
                ->icon(fn (): string => $this->polling ? 'heroicon-o-pause' : 'heroicon-o-play')
                ->color('gray')
                ->action(fn () => $this->togglePolling()),
            Action::make('manageBots')
                ->label('Manage bots')
                ->icon('heroicon-o-cog-6-tooth')
                ->url(PlatformAiBotResource::getUrl('index')),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $selectedBotId = ctype_digit($this->botFilter) ? (int) $this->botFilter : null;

        $dashboard = app(AiBotOperationsDashboardService::class)->dashboard(
            $this->workspaceFilter,
            $this->periodFilter,
            $this->activityFilter,
            $selectedBotId,
        );

        $allItems = $dashboard['activity']['items'] ?? [];
        $total = count($allItems);
        $perPage = self::ACTIVITY_PER_PAGE;
        $lastPage = max(1, (int) ceil($total / $perPage));
        $currentPage = max(1, min($this->activityPage, $lastPage));
        $this->activityPage = $currentPage;
        $offset = ($currentPage - 1) * $perPage;
        $dashboard['activity']['items'] = array_slice($allItems, $offset, $perPage);

        return array_merge(
            $dashboard,
            [
                'activity_pagination' => [
                    'current_page' => $currentPage,
                    'last_page' => $lastPage,
                    'per_page' => $perPage,
                    'total' => $total,
                    'from' => $total === 0 ? 0 : $offset + 1,
                    'to' => min($total, $offset + $perPage),
                ],
                'bots_enabled' => AiBotsGate::enabled(),
                'bots_disabled_message' => AiBotsGate::disabledMessage(),
                'ai_bots_settings_url' => AiSettings::getUrl(),
                'edit_bot_url' => fn (int $botId): string => PlatformAiBotResource::getUrl('edit', [
                    'record' => $botId,
                ]),
            ],
        );
    }

    public function updatedWorkspaceFilter(): void
    {
        $this->activityPage = 1;
    }

    public function togglePolling(): void
    {
        $this->polling = ! $this->polling;
    }

    public function setPeriod(string $period): void
    {
        $allowed = array_keys(app(AiBotOperationsDashboardService::class)->periodOptions());

        if (in_array($period, $allowed, true)) {
            $this->periodFilter = $period;
            $this->activityPage = 1;
        }
    }

    public function setActivity(string $activity): void
    {
        $allowed = array_keys(app(AiBotOperationsDashboardService::class)->activityTypeOptions());

        if (in_array($activity, $allowed, true)) {
            $this->activityFilter = $activity;
            $this->activityPage = 1;
        }
    }

    public function setActivityPage(int $page): void
    {
        $this->activityPage = max(1, $page);
    }

    public function openBot(int $botId): void
    {
        $this->botFilter = (string) $botId;
    }

    public function closeBot(): void
    {
        $this->botFilter = '';
    }

    public function toggleBotActive(int $botId): void
    {
        abort_unless((bool) auth()->user()?->is_super_admin, 403);

        $bot = AiBot::query()->withoutGlobalScope('workspace')->findOrFail($botId);
        $nextActive = ! $bot->is_active;

        try {
            $bot->forceFill(['is_active' => $nextActive])->save();
        } catch (ValidationException $exception) {
            Notification::make()
                ->danger()
                ->title('Could not update bot state')
                ->body(collect($exception->errors())->flatten()->first() ?? 'Validation failed.')
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title($nextActive ? "{$bot->name} woken up" : "{$bot->name} paused")
            ->body($nextActive ? 'The bot is now active on the floor.' : 'The bot has been moved to the paused bay.')
            ->send();
    }

    public function moveBotToStation(int $botId, string $station): void
    {
        abort_unless((bool) auth()->user()?->is_super_admin, 403);

        if (! in_array($station, ['working', 'queued', 'sleeping', 'attention'], true)) {
            return;
        }

        $bot = AiBot::query()
            ->withoutGlobalScope('workspace')
            ->with(['routines' => fn ($query) => $query->where('is_active', true)->orderBy('name')])
            ->findOrFail($botId);

        if ($station === 'attention') {
            if (! $bot->is_active) {
                return;
            }

            $bot->forceFill(['is_active' => false])->save();

            Notification::make()
                ->success()
                ->title("{$bot->name} moved to Alert & Paused Bay")
                ->body('The bot is now paused.')
                ->send();

            return;
        }

        if (! $bot->is_active) {
            try {
                $bot->forceFill(['is_active' => true])->save();
            } catch (ValidationException $exception) {
                Notification::make()
                    ->danger()
                    ->title('Could not wake bot')
                    ->body(collect($exception->errors())->flatten()->first() ?? 'Validation failed.')
                    ->send();

                return;
            }
        }

        if ($station === 'working') {
            if (! AiBotsGate::enabled()) {
                Notification::make()
                    ->warning()
                    ->title("{$bot->name} woken up")
                    ->body('AI bots are currently disabled in Platform Settings, so no routine was dispatched.')
                    ->send();

                return;
            }

            $routine = $bot->routines->first();

            if ($routine) {
                RunAiBotRoutine::dispatch($routine->id);

                Notification::make()
                    ->success()
                    ->title("{$bot->name} dispatched to Active Desk")
                    ->body("Triggered routine: {$routine->name}.")
                    ->send();

                return;
            }

            Notification::make()
                ->info()
                ->title("{$bot->name} is awake")
                ->body('No active routine is configured to run automatically.')
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title("{$bot->name} woken up")
            ->body('The bot is now active on the floor.')
            ->send();
    }

    public function runRoutineNow(int $routineId): void
    {
        abort_unless((bool) auth()->user()?->is_super_admin, 403);

        if (! AiBotsGate::enabled()) {
            Notification::make()
                ->danger()
                ->title('AI bots are disabled')
                ->body(AiBotsGate::disabledMessage())
                ->send();

            return;
        }

        $routine = AiBotRoutine::query()
            ->withoutGlobalScope('workspace')
            ->with('bot')
            ->findOrFail($routineId);

        if (! $routine->is_active || ! $routine->bot?->is_active) {
            Notification::make()
                ->warning()
                ->title('Routine cannot run right now')
                ->body('Make sure both the bot and the routine are active first.')
                ->send();

            return;
        }

        RunAiBotRoutine::dispatch($routine->id);

        Notification::make()
            ->success()
            ->title('Routine queued')
            ->body("{$routine->name} has been dispatched to the AI queue.")
            ->send();
    }

    public function approveAction(int $actionId): void
    {
        $user = auth()->user();
        abort_unless($user && $user->is_super_admin, 403);

        $action = PendingAiAction::query()->withoutGlobalScope('workspace')->findOrFail($actionId);

        try {
            $nonce = Crypt::decryptString((string) $action->nonce_ciphertext);
            app(PendingAiActionService::class)->approve($action, $user, $nonce, [
                'source' => 'bot_operations',
            ]);
        } catch (PendingAiActionException $exception) {
            Notification::make()
                ->danger()
                ->title('Approval failed')
                ->body($exception->getMessage())
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('Action approved & executed')
            ->body($action->title)
            ->send();
    }

    public function rejectAction(int $actionId): void
    {
        $user = auth()->user();
        abort_unless($user && $user->is_super_admin, 403);

        $action = PendingAiAction::query()->withoutGlobalScope('workspace')->findOrFail($actionId);

        try {
            $nonce = Crypt::decryptString((string) $action->nonce_ciphertext);
            app(PendingAiActionService::class)->reject($action, $user, $nonce, [
                'source' => 'bot_operations',
            ]);
        } catch (PendingAiActionException $exception) {
            Notification::make()
                ->danger()
                ->title('Rejection failed')
                ->body($exception->getMessage())
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('Action rejected')
            ->body($action->title)
            ->send();
    }

    public function triggerChitchat(): void
    {
        abort_unless((bool) auth()->user()?->is_super_admin, 403);

        if (! AiBotsGate::enabled()) {
            Notification::make()
                ->danger()
                ->title('AI bots are disabled')
                ->body(AiBotsGate::disabledMessage())
                ->send();

            return;
        }

        if (! AiBotChitchat::enabled()) {
            Notification::make()
                ->warning()
                ->title('Workplace dialogue is disabled')
                ->body('Enable Workplace Dialogue in Platform Settings first.')
                ->send();

            return;
        }

        $workspace = $this->resolveChitchatWorkspace();

        if (! $workspace) {
            Notification::make()
                ->warning()
                ->title('Need at least 2 active bots')
                ->body('Create or wake up at least 2 active bots in the selected workspace to start a workplace dialogue.')
                ->send();

            return;
        }

        if (AiBotChitchat::effectiveProviders() === []) {
            Notification::make()
                ->warning()
                ->title('No dialogue provider configured')
                ->body('Add a Groq or backup dialogue provider in Platform Settings.')
                ->send();

            return;
        }

        $messages = app(AiBotChitchatService::class)->generateExchange($workspace, ignoreInterval: true);

        if ($messages === []) {
            Notification::make()
                ->warning()
                ->title('Could not start dialogue')
                ->body('All configured dialogue providers failed or the daily cap was reached.')
                ->send();

            return;
        }

        Notification::make()
            ->success()
            ->title('Workplace dialogue posted')
            ->body('Bots just exchanged a brief remark in the 3D office.')
            ->send();
    }

    public function pollLiveDialogue(): void
    {
        abort_unless((bool) auth()->user()?->is_super_admin, 403);

        if (! $this->polling || ! AiBotsGate::enabled() || ! AiBotChitchat::enabled()) {
            return;
        }

        if (AiBotChitchat::effectiveProviders() === []) {
            return;
        }

        $workspace = $this->resolveChitchatWorkspace();
        if (! $workspace) {
            return;
        }

        if (! Cache::add("ai_bot_chitchat:live_pulse:{$workspace->id}", true, 45)) {
            return;
        }

        RunAiBotChitchat::dispatch($workspace->id, ignoreInterval: true);
    }

    private function resolveChitchatWorkspace(): ?Workspace
    {
        $requestedId = ctype_digit($this->workspaceFilter) ? (int) $this->workspaceFilter : null;

        if ($this->workspaceFilter === '' && ! $requestedId) {
            $requestedId = app(WorkspaceContext::class)->id();
        }

        if ($requestedId) {
            $workspace = Workspace::query()
                ->whereKey($requestedId)
                ->whereNull('archived_at')
                ->first();

            if ($workspace && AiBot::query()->withoutGlobalScope('workspace')->where('workspace_id', $workspace->id)->active()->count() >= 2) {
                return $workspace;
            }

            return null;
        }

        return Workspace::query()
            ->whereNull('archived_at')
            ->orderBy('id')
            ->get()
            ->first(fn (Workspace $ws): bool => AiBot::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $ws->id)
                ->active()
                ->count() >= 2);
    }
}
