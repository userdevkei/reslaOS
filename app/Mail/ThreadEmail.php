<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** M016: email written in the customer thread. Sent from the configured address. */
class ThreadEmail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $heading, public string $text, public ?string $senderName = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->heading);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.thread');
    }
}
