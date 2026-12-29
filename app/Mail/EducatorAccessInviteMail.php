<?php

namespace App\Mail;

use App\Models\EducatorAccessRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EducatorAccessInviteMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public EducatorAccessRequest $accessRequest,
        public string $inviteUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your LSI educator workspace invite is ready',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.educator-access-invite',
            with: [
                'accessRequest' => $this->accessRequest,
                'inviteUrl' => $this->inviteUrl,
                'expiresAtLabel' => $this->accessRequest->invite_expires_at?->timezone('Asia/Manila')->format('M j, Y · g:i A') ?? 'in 72 hours',
            ],
        );
    }
}
