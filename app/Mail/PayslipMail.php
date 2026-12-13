<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** M021: payslip PDF, protected with the employee's KRA PIN. Sent from the configured address. */
class PayslipMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public string $employeeName, public string $periodLabel, public string $pdf, public string $filename) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: "Payslip — {$this->periodLabel}");
    }

    public function content(): Content
    {
        return new Content(view: 'emails.payslip');
    }

    public function attachments(): array
    {
        return [Attachment::fromData(fn () => $this->pdf, $this->filename)->withMime('application/pdf')];
    }
}
