<?php

namespace App\Mail;

use App\Filament\Pages\EducatorRequests;
use App\Models\EducatorAccessRequest;
use App\Models\Section;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class EducatorAccessRequestedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public EducatorAccessRequest $accessRequest,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New educator access request: '.$this->accessRequest->workspace_name,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.educator-access-requested',
            with: [
                'accessRequest' => $this->accessRequest,
                'schoolLevelLabel' => $this->accessRequest->school_level === Section::SCHOOL_LEVEL_COLLEGE
                    ? 'College / University'
                    : 'Senior High School',
                'reviewUrl' => EducatorRequests::getUrl(),
            ],
        );
    }
}
