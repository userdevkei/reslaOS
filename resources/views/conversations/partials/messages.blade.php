@foreach ($messages as $m)
    @php $status = $m->liveStatus(); @endphp
    <div class="msg msg-{{ $m->direction }} msg-{{ $m->channel }}" data-at="{{ $m->occurred_at->format('Y-m-d H:i:s.u') }}">
        <div class="msg-bubble">
            @if ($m->channel === 'call')
                <div class="strong"><x-icon name="phone"/> {{ $m->direction === 'in' ? 'Incoming' : 'Outgoing' }} call · {{ in_array($m->status, ['ringing', 'connecting'], true) ? ucfirst($m->status) . '…' : config("crm.conversations.call_outcomes.{$m->call_outcome}", $m->call_outcome) }}{{ $m->call_seconds ? ' · ' . round($m->call_seconds / 60) . ' min' : '' }}</div>
            @endif
            @if ($m->subject)<div class="strong">{{ $m->subject }}</div>@endif
            @if ($m->body)<div class="msg-body">{!! nl2br(e($m->body)) !!}</div>@endif
        </div>
        <div class="msg-meta">
            <span class="channel channel-{{ $m->channel }}">{{ $m->channel === 'note' ? 'internal note' : $m->channel }}</span>
            {{ local_datetime($m->occurred_at) }}
            @if ($m->user) · {{ $m->user->name }}@endif
            @if ($m->commChannel) · <span class="muted" title="{{ $m->captured ? 'Copy captured from the employee\'s company ' . $m->commChannel->kind : 'Sent through the employee\'s company ' . $m->commChannel->kind }}">{{ $m->direction === 'in' ? 'to' : 'from' }} {{ $m->commChannel->address }}</span>@endif
            @if ($m->captured) · <span class="badge badge-info" title="Sent or received outside RESLA — a copy was captured">captured</span>@endif
            @if ($m->direction === 'out' && in_array($m->channel, ['sms', 'whatsapp', 'email'], true))
                · <span class="{{ $status === 'failed' ? 'text-danger strong' : '' }}" title="{{ $m->outbound?->error }}">{{ $status }}</span>
            @endif
        </div>
    </div>
@endforeach
