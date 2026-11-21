<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * An admin's message to a membership applicant (a request for information, an update, or a rejection).
 *
 * Sent synchronously: production has no queue worker.
 */
class ApplicantMessageMail extends Mailable
{
    use Queueable;

    public function __construct(
        public string $subjectLine,
        public string $messageText,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine);
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.applicant-message',
            text: 'emails.applicant-message-text',
        );
    }
}
