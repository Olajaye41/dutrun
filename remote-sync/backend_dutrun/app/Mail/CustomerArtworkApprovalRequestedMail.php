<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CustomerArtworkApprovalRequestedMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $customerName,
        public string $jobNo,
        public string $jobTitle,
        public string $trackingUrl,
        public array $files = [],
        public ?string $designerNotes = null,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "🎨 Action Required: Artwork Proof Ready for Approval ({$this->jobNo})",
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.customer-artwork-approval',
            with: [
                'customerName' => $this->customerName,
                'jobNo' => $this->jobNo,
                'jobTitle' => $this->jobTitle,
                'trackingUrl' => $this->trackingUrl,
                'files' => $this->files,
                'designerNotes' => $this->designerNotes,
            ],
        );
    }
}
