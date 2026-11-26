<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Jobs\RunAiBotChitchat;
use App\Models\AiBot;
use App\Models\AiBotTeamMessage;
use App\Models\Workspace;
use App\Support\AiBotChitchat;
use App\Support\AiBotsGate;
use Illuminate\Console\Command;

/**
 * Queues periodic background chitchat exchanges for workspaces with >= 2 active bots.
 */
class DispatchAiBotChitchat extends Command
{
    protected $signature = 'ai:bot-chitchat
        {--dry-run : List workspaces that would receive a chitchat job}
        {--force : Ignore the configured interval when dispatching}';

    protected $description = 'Queue periodic casual chitchat exchanges for active bot workspaces';

    public function handle(): int
    {
        if (! AiBotsGate::enabled()) {
            $this->line('AI bots are disabled; no chitchat jobs were dispatched.');

            return self::SUCCESS;
        }

        if (! AiBotChitchat::enabled()) {
            $this->line('Bot office chitchat is disabled; no chitchat jobs were dispatched.');

            return self::SUCCESS;
        }

        if (AiBotChitchat::effectiveProviders() === []) {
            $this->line('No chitchat providers are configured; no chitchat jobs were dispatched.');

            return self::SUCCESS;
        }

        $force = (bool) $this->option('force');
        $intervalCutoff = now()->subMinutes(AiBotChitchat::intervalMinutes());

        $workspaces = Workspace::query()
            ->whereNull('archived_at')
            ->orderBy('id')
            ->get();

        $queued = 0;

        foreach ($workspaces as $workspace) {
            $activeCount = AiBot::query()
                ->withoutGlobalScope('workspace')
                ->where('workspace_id', $workspace->id)
                ->active()
                ->count();

            if ($activeCount < 2) {
                continue;
            }

            if (! $force) {
                $latest = AiBotTeamMessage::query()
                    ->withoutGlobalScope('workspace')
                    ->where('workspace_id', $workspace->id)
                    ->where('kind', AiBotTeamMessage::KIND_CHITCHAT)
                    ->latest('created_at')
                    ->value('created_at');

                if ($latest && $latest > $intervalCutoff) {
                    continue;
                }
            }

            $queued++;

            if ($this->option('dry-run')) {
                $this->line("Chitchat due: workspace #{$workspace->id} {$workspace->name}");

                continue;
            }

            RunAiBotChitchat::dispatch($workspace->id);
        }

        $this->info("Queued {$queued} bot chitchat exchange(s).");

        return self::SUCCESS;
    }
}
