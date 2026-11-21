<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * A short plain message to a member, used in place of an SMS for members living abroad
 * (payment approved, password reset code). Same layout as the applicant messages.
 *
 * Sent synchronously: production has no queue worker.
 */
class MemberMessageMail extends Mailable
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
