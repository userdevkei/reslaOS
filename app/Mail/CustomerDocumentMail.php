<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Quotation / order confirmation / delivery note / completion — with the PDF. From the configured mail address; replies go to the salesperson. */
class CustomerDocumentMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param array<int, string> $lines
     * @param array<int, array{0: string, 1: string}> $files [pdf bytes, filename]
     */
    public function __construct(public string $subjectLine, public string $greeting, public array $lines, public array $files,
                                public ?string $replyToEmail = null, public ?string $replyToName = null) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->subjectLine, replyTo: $this->replyToEmail ? [new Address($this->replyToEmail, $this->replyToName)] : []);
    }

    public function content(): Content
    {
        return new Content(view: 'emails.customer-document');
    }

    public function attachments(): array
    {
        return array_map(fn ($f) => Attachment::fromData(fn () => $f[0], $f[1])->withMime('application/pdf'), $this->files);
    }
}
