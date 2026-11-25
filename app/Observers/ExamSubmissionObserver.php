<?php

namespace App\Observers;

use App\Models\ExamSubmission;
use App\Services\AdminNotificationService;
use App\Services\GradingSheets\GradingSheetAutoSyncService;
use Throwable;

class ExamSubmissionObserver
{
    /**
     * Handle the ExamSubmission "created" event.
     */
    public function created(ExamSubmission $submission): void
    {
        try {
            $studentName = $submission->user?->name ?? 'A student';
            $exam = $submission->exam_id ? $submission->exam()->withoutGlobalScope('workspace')->first() : null;
            $examTitle = $exam?->title ?? 'an exam';
            $workspace = $exam ? AdminNotificationService::resolveWorkspace($exam) : $submission->user;

            AdminNotificationService::notifyAdmins(
                title: 'Exam Submitted',
                body: "{$studentName} submitted exam '{$examTitle}'.",
                workspace: $workspace,
                icon: 'heroicon-o-document-check',
                color: 'success',
            );
        } catch (Throwable) {
        }

        if ($submission->score !== null) {
            try {
                app(GradingSheetAutoSyncService::class)->syncExamSubmission($submission);
            } catch (Throwable) {
            }
        }
    }

    /**
     * Handle the ExamSubmission "updated" event.
     */
    public function updated(ExamSubmission $submission): void
    {
        if (! $submission->wasChanged('score')) {
            return;
        }

        try {
            app(GradingSheetAutoSyncService::class)->syncExamSubmission($submission);
        } catch (Throwable) {
        }
    }

    /**
     * Handle the ExamSubmission "deleted" event.
     */
    public function deleted(ExamSubmission $submission): void
    {
        try {
            app(GradingSheetAutoSyncService::class)->syncExamSubmission($submission);
        } catch (Throwable) {
        }
    }
}
