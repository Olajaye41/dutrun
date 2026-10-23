<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class OperationalNotificationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $title,
        public string $body,
        public ?string $jobNo = null,
        public ?string $actionUrl = null,
        public array $fileAttachments = [],
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->title);
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.operational-notification',
            with: [
                'title' => $this->title,
                'body' => $this->body,
                'jobNo' => $this->jobNo,
                'actionUrl' => $this->actionUrl,
            ],
        );
    }

    /**
     * @return array<int, Attachment>
     */
    public function attachments(): array
    {
        return collect($this->fileAttachments)
            ->filter(fn (array $file): bool => filled($file['path'] ?? null))
            ->map(fn (array $file): Attachment => Attachment::fromStorageDisk(
                $file['disk'] ?? null,
                $file['path'],
            )
                ->as($file['name'] ?? basename($file['path']))
                ->withMime($file['mime'] ?? 'application/octet-stream'))
            ->values()
            ->all();
    }
}
