<?php

namespace App\Observers;

use App\Models\Submission;
use App\Services\AdminNotificationService;
use App\Services\GradingSheets\GradingSheetAutoSyncService;
use Throwable;

class SubmissionObserver
{
    /**
     * Handle the Submission "created" event.
     */
    public function created(Submission $submission): void
    {
        try {
            $studentName = $submission->user?->name ?? 'A student';
            $assignment = $submission->assignment_id ? $submission->assignment()->withoutGlobalScope('workspace')->first() : null;
            $assignmentTitle = $assignment?->title ?? 'an assignment';
            $workspace = $assignment ? AdminNotificationService::resolveWorkspace($assignment) : $submission->user;

            AdminNotificationService::notifyAdmins(
                title: 'Assignment Submitted',
                body: "{$studentName} submitted assignment '{$assignmentTitle}'.",
                workspace: $workspace,
                icon: 'heroicon-o-clipboard-document-check',
                color: 'info',
            );
        } catch (Throwable) {
        }

        if ($submission->status === 'Graded' || (is_numeric($submission->points) && (float) $submission->points > 0)) {
            try {
                app(GradingSheetAutoSyncService::class)->syncAssignmentSubmission($submission);
            } catch (Throwable) {
            }
        }
    }

    /**
     * Handle the Submission "updated" event.
     */
    public function updated(Submission $submission): void
    {
        if (! $submission->wasChanged('points') && ! $submission->wasChanged('status')) {
            return;
        }

        try {
            app(GradingSheetAutoSyncService::class)->syncAssignmentSubmission($submission);
        } catch (Throwable) {
        }
    }

    /**
     * Handle the Submission "deleted" event.
     */
    public function deleted(Submission $submission): void
    {
        try {
            app(GradingSheetAutoSyncService::class)->syncAssignmentSubmission($submission, deleted: true);
        } catch (Throwable) {
        }
    }
}
