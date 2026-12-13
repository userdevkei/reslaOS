<?php

namespace App\Http\Controllers\Comms;

use App\Http\Controllers\Controller;
use App\Integrations\Support\Phone;
use App\Models\CommChannel;
use App\Models\Employee;
use App\Services\Comms\MailboxSync;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Employees' company mailboxes and phones (M016): set-up, device tokens, consent, sync. */
class CommChannelController extends Controller
{
    public function store(Request $request, Employee $employee): RedirectResponse
    {
        abort_unless($employee->user_id, 422, 'Link a login to this employee first: captured messages are attributed to their user.');
        $d = $this->validated($request);
        $address = $this->address($d['kind'], $d['address']);
        if (CommChannel::where('kind', $d['kind'])->where('address', $address)->exists()) {
            return back()->withErrors(['address' => "{$address} is already set up on another employee."])->withInput();
        }

        $ch = new CommChannel(['user_id' => $employee->user_id, 'employee_id' => $employee->id, 'kind' => $d['kind'], 'address' => $address, 'created_by' => $request->user()->id]);
        $this->fill($ch, $d, $request);
        $ch->save();
        audit('comms.channel_created', "Company {$d['kind']} {$address} added for {$employee->name}", $ch, [], $ch->only(['kind', 'address', 'ownership', 'provider']));

        return back()->with('status', ($d['kind'] === 'phone' ? 'Company phone' : 'Company mailbox') . " {$address} added." . ($d['kind'] === 'phone' ? ' Issue a device token to set up capture on the phone.' : ''));
    }

    public function update(Request $request, Employee $employee, CommChannel $channel): RedirectResponse
    {
        abort_unless($channel->employee_id === $employee->id || $channel->user_id === $employee->user_id, 404);
        $d = $this->validated($request, $channel);
        $before = $channel->only(['ownership', 'provider', 'capture_sms', 'capture_calls', 'capture_whatsapp', 'wa_phone_number_id', 'is_active']);
        $this->fill($channel, $d, $request);
        $channel->save();
        audit('comms.channel_updated', "Company channel {$channel->address} updated", $channel, $before, $channel->only(array_keys($before)));

        return back()->with('status', "{$channel->address} saved.");
    }

    public function token(Employee $employee, CommChannel $channel): RedirectResponse
    {
        abort_unless($channel->kind === 'phone' && ($channel->employee_id === $employee->id || $channel->user_id === $employee->user_id), 404);
        $token = $channel->issueDeviceToken();
        audit('comms.device_token', "New capture token issued for {$channel->address} (previous token revoked)", $channel);

        return back()->with('status', 'New device token issued — copy it now, it is shown once. The previous token stopped working.')
            ->with('device_token', $token)->with('device_token_for', $channel->id);
    }

    public function consent(Request $request, Employee $employee, CommChannel $channel): RedirectResponse
    {
        abort_unless($channel->employee_id === $employee->id || $channel->user_id === $employee->user_id, 404);
        $request->validate(['confirm' => ['accepted']], ['confirm.accepted' => 'Confirm that the employee signed the acknowledgement.']);
        $channel->forceFill(['consent_at' => now(), 'consent_recorded_by' => $request->user()->id])->save();
        audit('comms.consent_recorded', "Capture acknowledgement recorded for {$channel->address} ({$employee->name})", $channel);

        return back()->with('status', 'Acknowledgement recorded: capture is now allowed on this device.');
    }

    public function sync(Employee $employee, CommChannel $channel, MailboxSync $sync): RedirectResponse
    {
        abort_unless($channel->kind === 'mailbox' && ($channel->employee_id === $employee->id || $channel->user_id === $employee->user_id), 404);
        $n = $sync->sync($channel);
        $channel->refresh();

        return back()->with($channel->last_error ? 'error' : 'status', $channel->last_error ? "Sync failed: {$channel->last_error}" : "Synced {$channel->address}: {$n} message(s) captured.");
    }

    public function destroy(Employee $employee, CommChannel $channel): RedirectResponse
    {
        abort_unless($channel->employee_id === $employee->id || $channel->user_id === $employee->user_id, 404);
        $channel->forceFill(['is_active' => false, 'device_token_hash' => null])->save();
        audit('comms.channel_deactivated', "Company channel {$channel->address} deactivated", $channel);

        return back()->with('status', "{$channel->address} deactivated. Captured history stays in the threads.");
    }

    private function validated(Request $request, ?CommChannel $existing = null): array
    {
        $kind = $existing?->kind ?? $request->input('kind');

        return $request->validate([
            'kind'               => [$existing ? 'nullable' : 'required', Rule::in(['mailbox', 'phone'])],
            'address'            => [$existing ? 'nullable' : 'required', 'string', 'max:190', $kind === 'mailbox' ? 'email' : 'regex:/^\+?[0-9 ]{9,16}$/'],
            'ownership'          => ['nullable', Rule::in(['company', 'personal'])],
            'provider'           => ['nullable', Rule::in(array_keys(CommChannel::PROVIDERS[$kind] ?? []))],
            'secret'             => ['nullable', 'string', 'max:300'],
            'capture_sms'        => ['nullable', 'boolean'],
            'capture_calls'      => ['nullable', 'boolean'],
            'capture_whatsapp'   => ['nullable', 'boolean'],
            'wa_phone_number_id' => ['nullable', 'string', 'max:40', 'regex:/^\d+$/'],
            'is_active'          => ['nullable', 'boolean'],
        ], ['address.regex' => 'Enter the company number with country code, e.g. +254712345678.', 'wa_phone_number_id.regex' => 'The WhatsApp phone number ID is digits only (from WhatsApp Manager / API setup).']);
    }

    private function fill(CommChannel $ch, array $d, Request $request): void
    {
        $ch->fill([
            'ownership' => $d['ownership'] ?? $ch->ownership ?? 'company',
            'provider' => $d['provider'] ?? $ch->provider ?? ($ch->kind === 'phone' ? 'capture_app' : app(\App\Integrations\IntegrationManager::class)->get('mailboxes')->driver),
            'capture_sms' => $request->boolean('capture_sms', $ch->exists ? $ch->capture_sms : true),
            'capture_calls' => $request->boolean('capture_calls', $ch->exists ? $ch->capture_calls : true),
            'capture_whatsapp' => $request->boolean('capture_whatsapp', $ch->exists ? $ch->capture_whatsapp : true),
            'wa_phone_number_id' => $d['wa_phone_number_id'] ?? null,
            'is_active' => $request->boolean('is_active', $ch->exists ? $ch->is_active : true),
        ]);
        if ($ch->isDirty('wa_phone_number_id')) {
            $ch->wa_status = $ch->wa_phone_number_id ? 'sync_pending' : null;   // becomes "connected" on the first webhook for that number
        }
        if (filled($d['secret'] ?? null)) {
            $ch->secret = $d['secret'];
        }
        if ($ch->isDirty('ownership') && $ch->ownership === 'personal') {
            $ch->consent_at = null;   // personal devices need a fresh acknowledgement
        }
    }

    private function address(string $kind, string $value): string
    {
        return $kind === 'mailbox' ? Str::lower(trim($value)) : '+' . (Phone::normalize($value) ?? preg_replace('/\D+/', '', $value));
    }
}
