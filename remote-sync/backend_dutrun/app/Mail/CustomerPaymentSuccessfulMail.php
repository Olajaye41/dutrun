<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CustomerPaymentSuccessfulMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $customerName,
        public string $transactionId,
        public string $jobNo,
        public string $whatsappUrl,
    ) {
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Payment Successful! Your Dutrun job {$this->jobNo}");
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.payment-successful',
            with: [
                'customerName' => $this->customerName,
                'transactionId' => $this->transactionId,
                'jobNo' => $this->jobNo,
                'whatsappUrl' => $this->whatsappUrl,
            ],
        );
    }
}
