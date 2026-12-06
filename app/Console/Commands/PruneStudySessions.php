<?php

namespace App\Console\Commands;

use App\Models\StudyReviewLog;
use App\Models\StudySession;
use App\Study\StudyDeckAnalytics;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

class PruneStudySessions extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'study:prune-sessions {--prune-logs : Prune review logs older than study.retention_days}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Mark expired active study sessions as expired and optionally prune old review logs';

    public function handle(): int
    {
        $now = CarbonImmutable::now();

        $staleQuery = StudySession::withoutGlobalScopes()
            ->where('status', StudySession::STATUS_ACTIVE)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', $now);

        $affectedDeckIds = (clone $staleQuery)
            ->whereNotNull('study_deck_id')
            ->distinct()
            ->pluck('study_deck_id');

        $expiredCount = $staleQuery->update([
            'status' => StudySession::STATUS_EXPIRED,
            'completed_at' => $now,
            'last_activity_at' => $now,
            'expires_at' => null,
            'updated_at' => $now,
        ]);

        foreach ($affectedDeckIds as $deckId) {
            StudyDeckAnalytics::forget((int) $deckId);
        }

        $this->info("Expired {$expiredCount} stale study ".($expiredCount === 1 ? 'session' : 'sessions').'.');

        if ($this->option('prune-logs')) {
            $retentionDays = max(1, (int) config('study.retention_days', 365));
            $prunedLogs = StudyReviewLog::withoutGlobalScopes()
                ->where('reviewed_at', '<', $now->subDays($retentionDays))
                ->delete();

            $this->info("Pruned {$prunedLogs} study review ".($prunedLogs === 1 ? 'log' : 'logs')." older than {$retentionDays} days.");
        }

        return self::SUCCESS;
    }
}
