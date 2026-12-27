<?php

namespace App\Mail;

use App\Models\Workspace;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WorkspaceTrialReminderMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public Workspace $workspace,
        public string $stage,
    ) {}

    public function envelope(): Envelope
    {
        $subject = $this->stage === 'expired'
            ? "Your {$this->workspace->name} free trial has ended"
            : "Your {$this->workspace->name} free trial ends in {$this->workspace->trialDaysRemaining()} days";

        return new Envelope(subject: $subject);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.workspace-trial-reminder',
            with: [
                'workspaceName' => $this->workspace->name,
                'stage' => $this->stage,
                'daysRemaining' => $this->workspace->trialDaysRemaining(),
                'trialEndsAtLabel' => $this->workspace->trial_ends_at?->timezone('Asia/Manila')->format('M j, Y · g:i A') ?? 'soon',
                'adminUrl' => url('/admin'),
            ],
        );
    }
}
