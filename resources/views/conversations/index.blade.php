@extends('layouts.app')
@section('title', 'Conversations')

@section('content')
    <div class="page-header">
        <div>
            <h1>Conversations</h1>
            <p>One thread per customer across WhatsApp, SMS, email, calls and notes. Messages from unknown numbers wait under "Unmatched" until linked to a customer.</p>
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <nav class="tabs tabs-inline" aria-label="Filter">
                @foreach (['open' => 'Open', 'mine' => 'Mine (' . $counts['mine'] . ')', 'unassigned' => 'Unassigned', 'unread' => 'Unread (' . $counts['unread'] . ')', 'unmatched' => 'Unmatched (' . $counts['unmatched'] . ')', 'closed' => 'Closed', 'all' => 'All'] as $k => $label)
                    <a href="{{ route('conversations.index', ['filter' => $k, 'q' => $q ?: null]) }}" class="tab {{ $filter === $k ? 'active' : '' }}">{{ $label }}</a>
                @endforeach
            </nav>
            <form method="GET" class="inline-search"><input type="hidden" name="filter" value="{{ $filter }}">
                <input type="search" name="q" value="{{ $q }}" class="input input-sm" placeholder="Name, number or text…" aria-label="Search conversations"></form>
        </div>
        <div class="conv-list">
            @forelse ($list as $c)
                <a href="{{ route('conversations.show', $c) }}" class="conv-row {{ $c->unread ? 'is-unread' : '' }}">
                    <span class="conv-avatar">{{ mb_strtoupper(mb_substr($c->display_name, 0, 1)) }}</span>
                    <span class="conv-main">
                        <span class="conv-name">{{ $c->display_name }} @unless ($c->party_id)<span class="badge badge-warning">Unmatched</span>@endunless @if ($c->status === 'closed')<span class="badge">Closed</span>@endif</span>
                        <span class="conv-preview">@if ($c->last_channel)<span class="channel channel-{{ $c->last_channel }}">{{ $c->last_channel }}</span>@endif {{ $c->last_preview }}</span>
                    </span>
                    <span class="conv-meta">
                        <span class="small muted">{{ $c->last_message_at?->diffForHumans(short: true) }}</span>
                        @if ($c->unread)<em class="nav-badge">{{ $c->unread }}</em>@endif
                        <span class="small muted">{{ $c->assignee?->name }}</span>
                    </span>
                </a>
            @empty
                <p class="muted card-body mb-0">No conversations here.</p>
            @endforelse
        </div>
        @if ($list->hasPages())<div class="card-footer-bar">{{ $list->links() }}</div>@endif
    </div>
@endsection
