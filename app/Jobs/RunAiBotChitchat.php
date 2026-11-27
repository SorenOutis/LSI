<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Workspace;
use App\Services\AiBotChitchatService;
use App\Support\AiBotChitchat;
use App\Support\AiBotsGate;
use App\Support\WorkspaceContext;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Generates one casual 2-bot chitchat exchange for a workspace on the `ai` queue.
 */
class RunAiBotChitchat implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 60;

    public int $uniqueFor = 300;

    public function __construct(
        public int $workspaceId,
        public bool $ignoreInterval = false,
    ) {
        $this->onQueue('ai');
    }

    public function uniqueId(): string
    {
        return (string) $this->workspaceId;
    }

    public function handle(AiBotChitchatService $chitchat): void
    {
        if (! AiBotsGate::enabled() || ! AiBotChitchat::enabled()) {
            return;
        }

        $workspace = Workspace::query()->find($this->workspaceId);

        if (! $workspace || $workspace->archived_at !== null) {
            return;
        }

        app(WorkspaceContext::class)->run($this->workspaceId, function () use ($chitchat, $workspace): void {
            $chitchat->generateExchange($workspace, ignoreInterval: $this->ignoreInterval);
        });
    }
}
