<?php

namespace App\Services\Comms;

use App\Integrations\Support\Phone;
use App\Models\CommChannel;
use App\Services\Crm\ThreadService;
use Illuminate\Support\Carbon;

/**
 * Copies of SMS and calls from an employee's company SIM, posted by the capture app (or an SMS-forwarder app).
 *
 * Accepted bodies (JSON or form):
 *  - RESLA: {"events":[{"type":"sms|call","direction":"in|out","number":"+2547…","body":"…","at":"ISO|epoch","id":"…","sim":"+2547…","duration":42,"outcome":"answered"}]}
 *  - Forwarder (one SMS): {"from":"+2547…","text":"…","timestamp":…,"sim":"…","id":"…"} — also message/body, sender/phoneNumber, sentStamp/receivedStamp.
 * Never stored: other SIMs on the phone (sim ≠ company number), short codes and alphanumeric senders (M-PESA, Safaricom…).
 */
class CaptureService
{
    public function __construct(private ThreadService $thread) {}

    /** @return array{accepted:int, ignored:int} */
    public function ingest(CommChannel $phone, array $payload): array
    {
        $events = isset($payload['events']) && is_array($payload['events']) ? $payload['events'] : [$payload];
        $accepted = $ignored = 0;
        $own = Phone::normalize($phone->address);

        foreach (array_slice($events, 0, 500) as $e) {
            $e = is_array($e) ? $e : [];
            $type = strtolower((string) ($e['type'] ?? 'sms'));
            $type = in_array($type, ['call', 'calls', 'voice'], true) ? 'call' : 'sms';
            $dir = strtolower((string) ($e['direction'] ?? (isset($e['to']) && ! isset($e['from']) ? 'out' : 'in')));
            $dir = in_array($dir, ['out', 'outgoing', 'sent', 'outbound'], true) ? 'out' : 'in';
            $number = (string) ($e['number'] ?? ($dir === 'out' ? ($e['to'] ?? null) : null) ?? $e['from'] ?? $e['sender'] ?? $e['phoneNumber'] ?? $e['address'] ?? '');
            $sim = $e['sim'] ?? $e['simNumber'] ?? $e['receiver'] ?? $e['line'] ?? null;

            $normNumber = Phone::normalize($number);
            $simMismatch = $sim !== null && $sim !== '' && preg_match('/\d{7,}/', (string) $sim) && Phone::normalize((string) $sim) !== $own;
            if (! $normNumber || strlen($normNumber) < 9 || $simMismatch
                || ($type === 'sms' && ! $phone->capture_sms) || ($type === 'call' && ! $phone->capture_calls)) {
                $ignored++;
                continue;
            }

            $at = $this->when($e['at'] ?? $e['timestamp'] ?? $e['date'] ?? $e['sentStamp'] ?? $e['receivedStamp'] ?? null);
            $body = $type === 'sms' ? (string) ($e['body'] ?? $e['text'] ?? $e['message'] ?? $e['msg'] ?? '') : (filled($e['note'] ?? null) ? (string) $e['note'] : null);
            $id = (string) ($e['id'] ?? $e['messageId'] ?? '') ?: sha1(implode('|', [$type, $dir, $normNumber, $at->timestamp, $body]));
            $extra = $type === 'call' ? ['call_seconds' => isset($e['duration']) ? (int) $e['duration'] : null,
                'call_outcome' => $this->outcome((string) ($e['outcome'] ?? $e['status'] ?? ''), (int) ($e['duration'] ?? 0), $dir)] : [];

            $saved = $this->thread->ingestCaptured($phone, $type, $dir, '+' . $normNumber, $body !== '' ? $body : null, null, $at, "dev:{$type}:{$id}", $extra, true);
            $saved ? $accepted++ : $ignored++;
        }
        $phone->forceFill(['device_seen_at' => now()])->save();

        return ['accepted' => $accepted, 'ignored' => $ignored];
    }

    private function when(mixed $v): Carbon
    {
        if (is_numeric($v)) {
            $n = (int) $v;

            return $n > 9_999_999_999 ? Carbon::createFromTimestampMs($n) : Carbon::createFromTimestamp($n);
        }

        return rescue(fn () => $v ? Carbon::parse((string) $v) : now(), now(), false);
    }

    private function outcome(string $s, int $duration, string $dir): string
    {
        $s = strtolower($s);
        $known = array_keys((array) config('crm.conversations.call_outcomes'));
        if (in_array($s, $known, true)) {
            return $s;
        }
        $mapped = match (true) {
            str_contains($s, 'miss') => 'no_answer', str_contains($s, 'reject') || str_contains($s, 'busy') => 'busy',
            $duration > 0 => 'answered', default => $dir === 'in' ? 'no_answer' : 'no_answer',
        };

        return in_array($mapped, $known, true) ? $mapped : ($known[0] ?? 'answered');
    }
}
