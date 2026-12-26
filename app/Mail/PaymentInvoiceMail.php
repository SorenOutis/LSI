<?php

namespace App\Mail;

use App\Models\PaymentTransaction;
use App\Models\Setting;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PaymentInvoiceMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public function __construct(public PaymentTransaction $transaction)
    {
        $this->afterCommit();
    }

    public function invoiceNumber(): string
    {
        return $this->transaction->invoiceNumber();
    }

    public function envelope(): Envelope
    {
        $schoolName = (string) Setting::getGlobal('school_name', 'LSI Engine');

        return new Envelope(
            subject: sprintf(
                'Payment Receipt %s — %s (%s)',
                $this->invoiceNumber(),
                $this->transaction->amountLabel(),
                $schoolName,
            ),
        );
    }

    public function content(): Content
    {
        $this->transaction->loadMissing(['user', 'workspace', 'course']);

        $schoolName = (string) Setting::getGlobal('school_name', 'LSI Engine');
        $ctaUrl = match ($this->transaction->type) {
            PaymentTransaction::TYPE_CERTIFICATE_RELEASE => $this->transaction->course_certificate_id
                ? route('study.certificates', ['preview' => $this->transaction->course_certificate_id])
                : route('study.certificates'),
            PaymentTransaction::TYPE_WORKSPACE_SEATS => url('/admin'),
            default => route('dashboard'),
        };
        $ctaLabel = match ($this->transaction->type) {
            PaymentTransaction::TYPE_CERTIFICATE_RELEASE => 'View Certificate',
            PaymentTransaction::TYPE_WORKSPACE_SEATS => 'Open Workspace Dashboard',
            default => 'Open Dashboard',
        };

        return new Content(
            view: 'mail.payment-invoice',
            with: [
                'transaction' => $this->transaction,
                'invoiceNumber' => $this->invoiceNumber(),
                'schoolName' => $schoolName,
                'amountLabel' => $this->transaction->amountLabel(),
                'itemLabel' => $this->transaction->description ?: PaymentTransaction::typeLabel($this->transaction->type),
                'customerLabel' => $this->transaction->type === PaymentTransaction::TYPE_WORKSPACE_SEATS
                    ? ($this->transaction->workspace?->name ?? $this->transaction->user?->name ?? 'Workspace')
                    : ($this->transaction->user?->name ?? $this->transaction->workspace?->name ?? 'Learner'),
                'paidAtLabel' => ($this->transaction->paid_at ?? now())->timezone('Asia/Manila')->format('M j, Y · g:i A').' PHT',
                'ctaUrl' => $ctaUrl,
                'ctaLabel' => $ctaLabel,
            ],
        );
    }
}
