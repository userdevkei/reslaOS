<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Short system email (task assigned, approval needed, SLA breach…). Sender is forced to the configured address. */
class SystemNotification extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $heading,
        public ?string $body = null,
        public ?string $url = null,
        public string $level = 'info',
        public ?string $recipientName = null,
    ) {
        $this->afterCommit(); // never email about a change that was rolled back
    }

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.notification');
    }
}
