<?php

namespace App\Console\Commands;

use App\Models\User;
use App\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class PurgeExpiredLockedWorkspaces extends Command
{
    protected $signature = 'workspaces:purge-expired-locked
        {--days=37 : Days after lock before permanent deletion}
        {--dry-run : List eligible workspaces without deleting them}';

    protected $description = 'Permanently delete non-complimentary locked workspaces past the 37-day retention window';

    public function handle(): int
    {
        $days = max(1, (int) $this->option('days'));
        $dryRun = (bool) $this->option('dry-run');
        $cutoff = CarbonImmutable::now()->subDays($days);

        $candidates = Workspace::query()
            ->with(['creator:id,is_super_admin', 'users:id,is_super_admin'])
            ->where('is_complimentary', false)
            ->get()
            ->filter(function (Workspace $workspace) use ($cutoff): bool {
                if ($workspace->hasActiveAccess()) {
                    return false;
                }

                if ($workspace->creator?->is_super_admin) {
                    return false;
                }

                if ($workspace->users->contains(fn (User $user): bool => (bool) $user->is_super_admin)) {
                    return false;
                }

                $effectiveLockAt = $this->effectiveLockTimestamp($workspace);

                return $effectiveLockAt !== null && $effectiveLockAt->lte($cutoff);
            })
            ->values();

        if ($candidates->isEmpty()) {
            $this->info('No expired locked workspaces eligible for purge.');

            return self::SUCCESS;
        }

        if ($dryRun) {
            $ids = $candidates->pluck('id')->implode(', ');
            $this->info("Dry run: {$candidates->count()} workspace(s) eligible for purge (IDs: {$ids}).");

            return self::SUCCESS;
        }

        $purged = 0;

        foreach ($candidates as $workspace) {
            $workspaceId = $workspace->id;
            $workspaceName = $workspace->name;
            $effectiveLockAt = $this->effectiveLockTimestamp($workspace)?->toIso8601String();

            DB::transaction(function () use ($workspace, $workspaceId): void {
                User::query()
                    ->where('current_workspace_id', $workspaceId)
                    ->update(['current_workspace_id' => null]);

                $workspace->users()->detach();
                $workspace->delete();
            });

            Log::info('Purged expired locked workspace', [
                'workspace_id' => $workspaceId,
                'workspace_name' => $workspaceName,
                'effective_lock_at' => $effectiveLockAt,
                'retention_days' => $days,
            ]);

            $purged++;
        }

        $this->info("Purged {$purged} expired locked workspace(s).");

        return self::SUCCESS;
    }

    private function effectiveLockTimestamp(Workspace $workspace): ?CarbonImmutable
    {
        if ($workspace->locked_at !== null) {
            return CarbonImmutable::instance($workspace->locked_at);
        }

        if ($workspace->plan_expires_at !== null) {
            return CarbonImmutable::instance($workspace->plan_expires_at);
        }

        if ($workspace->trial_ends_at !== null) {
            return CarbonImmutable::instance($workspace->trial_ends_at);
        }

        return null;
    }
}
