<?php

namespace App\Services\Comms;

use App\Integrations\Support\Phone;
use App\Models\CommChannel;
use App\Services\Crm\ThreadService;
use Illuminate\Support\Carbon;

/**
 * WhatsApp Business app numbers onboarded to the Cloud API with coexistence (one per employee):
 *  - messages            → customer wrote to the employee (inbound copy)
 *  - smb_message_echoes  → employee replied in the WhatsApp Business app (outbound copy)
 *  - history             → one-off import of past one-to-one chats at onboarding
 * Each change carries metadata.phone_number_id, which identifies the employee's channel.
 */
class WhatsAppCapture
{
    public function __construct(private ThreadService $thread) {}

    public function handle(array $payload): int
    {
        $n = 0;
        foreach ($payload['entry'] ?? [] as $entry) {
            foreach ($entry['changes'] ?? [] as $change) {
                $v = $change['value'] ?? [];
                $ch = $this->channelFor($v['metadata']['phone_number_id'] ?? null);
                if (! $ch || ! $ch->capture_whatsapp) {
                    continue;
                }
                if ($ch->wa_status !== 'connected') {
                    $ch->forceFill(['wa_status' => 'connected'])->save();
                }
                $names = collect($v['contacts'] ?? [])->mapWithKeys(fn ($c) => [$c['wa_id'] ?? '' => $c['profile']['name'] ?? null]);

                foreach ($v['messages'] ?? [] as $m) {
                    $n += (int) (bool) $this->save($ch, 'in', (string) ($m['from'] ?? ''), $m, $names[$m['from'] ?? ''] ?? null);
                }
                foreach ($v['message_echoes'] ?? [] as $m) {
                    $n += (int) (bool) $this->save($ch, 'out', (string) ($m['to'] ?? ''), $m);
                }
                foreach ($v['history'] ?? [] as $h) {
                    foreach ($h['threads'] ?? [] as $t) {
                        $customer = (string) ($t['id'] ?? '');
                        foreach ($t['messages'] ?? [] as $m) {
                            $fromBusiness = Phone::normalize((string) ($m['from'] ?? '')) === Phone::normalize($ch->address);
                            $n += (int) (bool) $this->save($ch, $fromBusiness ? 'out' : 'in', $customer ?: (string) ($m['from'] ?? ''), $m);
                        }
                    }
                }
            }
        }

        return $n;
    }

    /** Payload with the employees' numbers removed, for the shared-number inbound flow. */
    public function withoutStaffNumbers(array $payload): array
    {
        foreach ($payload['entry'] ?? [] as $i => $entry) {
            $payload['entry'][$i]['changes'] = array_values(array_filter($entry['changes'] ?? [],
                fn ($c) => ! $this->channelFor($c['value']['metadata']['phone_number_id'] ?? null)));
        }

        return $payload;
    }

    private function save(CommChannel $ch, string $dir, string $customer, array $m, ?string $name = null)
    {
        $type = $m['type'] ?? 'text';
        $body = match ($type) {
            'text' => $m['text']['body'] ?? '',
            'button' => $m['button']['text'] ?? '',
            'interactive' => $m['interactive']['button_reply']['title'] ?? $m['interactive']['list_reply']['title'] ?? '',
            'image', 'video', 'document', 'audio', 'sticker' => '[' . ucfirst($type) . ']' . (isset($m[$type]['caption']) ? ' ' . $m[$type]['caption'] : ''),
            'location' => '[Location] ' . ($m['location']['name'] ?? '') . ' ' . ($m['location']['latitude'] ?? '') . ',' . ($m['location']['longitude'] ?? ''),
            default => '[' . $type . ']',
        };
        $at = isset($m['timestamp']) ? Carbon::createFromTimestamp((int) $m['timestamp']) : now();
        $to = '+' . ltrim($customer, '+');

        return $this->thread->ingestCaptured($ch, 'whatsapp', $dir, $to, $body, null, $at, 'wa:' . ($m['id'] ?? sha1($to . $at->timestamp . $body)),
            ['name' => $name, 'provider_message_id' => $m['id'] ?? null], true);
    }

    private function channelFor(?string $phoneNumberId): ?CommChannel
    {
        return $phoneNumberId ? CommChannel::where('kind', 'phone')->where('wa_phone_number_id', $phoneNumberId)->where('is_active', true)->first() : null;
    }
}
