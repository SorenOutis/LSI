<?php

namespace App\Console\Commands;

use App\Mail\WorkspaceTrialReminderMail;
use App\Models\Workspace;
use App\Support\WorkspaceContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendWorkspaceTrialReminders extends Command
{
    protected $signature = 'workspaces:send-trial-reminders';

    protected $description = 'Send expiring-soon (3 days) and expired trial reminder emails to workspace owners';

    public function handle(): int
    {
        $sentExpiring = 0;
        $sentExpired = 0;

        $expiringWorkspaces = Workspace::query()
            ->whereNull('archived_at')
            ->where('is_complimentary', false)
            ->whereNull('plan_expires_at')
            ->whereNotNull('trial_ends_at')
            ->whereNull('trial_reminder_sent_at')
            ->where('trial_ends_at', '>', now())
            ->where('trial_ends_at', '<=', now()->addDays(3))
            ->get();

        foreach ($expiringWorkspaces as $workspace) {
            if ($this->notifyOwner($workspace, 'expiring_soon')) {
                $workspace->forceFill(['trial_reminder_sent_at' => now()])->save();
                $sentExpiring++;
            }
        }

        $expiredWorkspaces = Workspace::query()
            ->whereNull('archived_at')
            ->where('is_complimentary', false)
            ->whereNull('plan_expires_at')
            ->whereNotNull('trial_ends_at')
            ->whereNull('trial_expired_notified_at')
            ->where('trial_ends_at', '<=', now())
            ->get();

        foreach ($expiredWorkspaces as $workspace) {
            if ($this->notifyOwner($workspace, 'expired')) {
                $workspace->forceFill(['trial_expired_notified_at' => now()])->save();
                $sentExpired++;
            }
        }

        $this->info("Sent {$sentExpiring} expiring-soon and {$sentExpired} expired trial reminders.");

        return self::SUCCESS;
    }

    private function notifyOwner(Workspace $workspace, string $stage): bool
    {
        $owner = $workspace->admins()->first() ?? $workspace->creator;
        if (! $owner?->email) {
            return false;
        }

        $context = app(WorkspaceContext::class);
        $previousWorkspaceId = $context->id();

        try {
            Mail::to($owner->email)->queue(new WorkspaceTrialReminderMail($workspace, $stage));

            return true;
        } catch (Throwable) {
            return false;
        } finally {
            if ($previousWorkspaceId !== null && $context->id() !== $previousWorkspaceId) {
                $context->set($previousWorkspaceId);
            }
        }
    }
}
