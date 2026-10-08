<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AccountActivatedMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $recipientName,
        public string $roleName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'Your SafeLab account is active');
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.account-activated',
            text: 'mail.account-activated-text',
        );
    }
}
