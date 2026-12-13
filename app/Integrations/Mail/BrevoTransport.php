<?php

namespace App\Integrations\Mail;

use App\Integrations\Support\Brevo;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;
use Symfony\Component\Mime\Address;
use Symfony\Component\Mime\MessageConverter;
use Symfony\Component\Mime\Part\DataPart;

/**
 * Laravel mailer "brevo": every Mail::send/Notification goes to POST /v3/smtp/email over HTTPS.
 * No extra composer package. Brevo's messageId is set on the SentMessage so the send log and the
 * webhook events (delivered / bounced / spam) can be tied back to the email.
 */
class BrevoTransport extends AbstractTransport
{
    /** Headers Brevo builds itself — never forwarded as custom headers. */
    private const RESERVED = ['from', 'to', 'cc', 'bcc', 'reply-to', 'subject', 'sender', 'content-type', 'mime-version',
                              'content-transfer-encoding', 'date', 'message-id', 'return-path', 'x-tag'];

    public function __construct(private string $apiKey, private ?string $tag = null, private bool $sandbox = false)
    {
        parent::__construct();
    }

    protected function doSend(SentMessage $message): void
    {
        $email    = MessageConverter::toEmail($message->getOriginalMessage());
        $envelope = $message->getEnvelope();
        $from     = $email->getFrom()[0] ?? $envelope->getSender();

        $to = $email->getTo();
        $listed = array_map(fn (Address $a) => strtolower($a->getAddress()), array_merge($to, $email->getCc(), $email->getBcc()));
        // Envelope recipients not in To/Cc/Bcc (e.g. Mail::alwaysTo, or Bcc stripped from headers) still get the mail.
        foreach ($envelope->getRecipients() as $r) {
            if (! in_array(strtolower($r->getAddress()), $listed, true)) {
                $to[] = $r;
            }
        }

        $payload = array_filter([
            'sender'      => $this->addr($from),
            'to'          => array_map($this->addr(...), $to),
            'cc'          => array_map($this->addr(...), $email->getCc()) ?: null,
            'bcc'         => array_map($this->addr(...), $email->getBcc()) ?: null,
            'replyTo'     => ($rt = $email->getReplyTo()[0] ?? null) ? $this->addr($rt) : null,
            'subject'     => (string) $email->getSubject() ?: '(no subject)',
            'htmlContent' => $this->body($email->getHtmlBody()),
            'textContent' => $this->body($email->getTextBody()),
            'attachment'  => $this->attachments($email->getAttachments()) ?: null,
            'headers'     => $this->headers($email, $message) ?: null,
            'tags'        => $this->tags($email) ?: null,
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);

        if (empty($payload['htmlContent']) && empty($payload['textContent'])) {
            $payload['textContent'] = ' ';   // Brevo requires one of the two
        }

        if ($problem = Brevo::keyProblem($this->apiKey)) {
            throw new TransportException($problem);
        }

        try {
            $response = Http::timeout(30)->connectTimeout(10)
                ->retry(2, 500, fn ($e) => $e instanceof ConnectionException, throw: false)
                ->withHeaders(Brevo::headers($this->apiKey))
                ->post(Brevo::BASE . '/smtp/email', $payload);
        } catch (\Throwable $e) {
            throw new TransportException('Brevo unreachable: ' . $e->getMessage(), 0, $e);
        }

        if (! $response->successful()) {
            throw new TransportException(Brevo::error($response->json(), $response->status(), $response->body()));
        }

        if ($id = $response->json('messageId')) {
            $message->setMessageId(trim((string) $id, '<>'));
        }
    }

    public function __toString(): string
    {
        return 'brevo+api://api.brevo.com';
    }

    private function addr(Address $a): array
    {
        return array_filter(['email' => $a->getAddress(), 'name' => $a->getName() ?: null]);
    }

    private function body(mixed $b): ?string
    {
        if (is_resource($b)) {
            rewind($b);
            $b = stream_get_contents($b);
        }

        return $b === null || $b === false ? null : (string) $b;
    }

    /** @param DataPart[] $parts */
    private function attachments(array $parts): array
    {
        return array_map(fn (DataPart $p) => [
            'name'    => $p->getFilename() ?: ('attachment-' . substr(md5($p->getBody()), 0, 8)),
            'content' => base64_encode($p->getBody()),
        ], $parts);
    }

    private function headers($email, SentMessage $message): array
    {
        $out = [];
        foreach ($email->getHeaders()->all() as $h) {
            $name = $h->getName();
            if (! in_array(strtolower($name), self::RESERVED, true)) {
                $out[$name] = $h->getBodyAsString();
            }
        }
        if ($this->sandbox) {
            $out['X-Sib-Sandbox'] = 'drop';   // Brevo accepts and logs, but delivers nothing
        }
        // Same message sent twice → Brevo drops the duplicate. Brevo caps the key's length: use UUID shape (36 chars), as in its docs.
        if (! isset($out['idempotencyKey']) || strlen((string) $out['idempotencyKey']) > 36) {
            $h = md5($message->getMessageId() . '|' . $email->getSubject());
            $out['idempotencyKey'] = vsprintf('%s-%s-%s-%s-%s', [substr($h, 0, 8), substr($h, 8, 4), substr($h, 12, 4), substr($h, 16, 4), substr($h, 20, 12)]);
        }

        return $out;
    }

    private function tags($email): array
    {
        $tags = $this->tag ? [$this->tag] : [];
        if ($h = $email->getHeaders()->get('X-Tag')) {
            $tags = array_merge($tags, array_map('trim', explode(',', $h->getBodyAsString())));
        }

        return array_values(array_slice(array_unique(array_filter($tags)), 0, 10));
    }
}
