@extends('layouts.app')
@section('title', 'Dashboard')

@section('content')
    <div class="page-header">
        <div>
            <h1>{{ $greeting }}, {{ auth()->user()->first_name }}</h1>
            <p>{{ local_datetime(now(), false) }}@if ($roles->isNotEmpty()) · {{ $roles->implode(', ') }}@endif</p>
        </div>
        <div class="header-actions">
            @if ($areas->isNotEmpty())
                <form method="GET" class="inline-search">
                    <select name="branch" aria-label="Branch" onchange="this.form.submit()">
                        @if ($allBranches)<option value="">All branches</option>@endif
                        @foreach ($branches as $id => $n)<option value="{{ $id }}" @selected($branch === $id)>{{ $n }}</option>@endforeach
                    </select>
                </form>
                <a href="{{ request()->fullUrlWithQuery(['refresh' => 1]) }}" class="btn btn-ghost btn-sm" title="Figures are cached for {{ config('dashboard.cache_minutes') }} minutes"><x-icon name="refresh"/> {{ $refreshedAt ? 'As at ' . $refreshedAt->copy()->timezone(setting('preferences.timezone') ?: config('app.timezone'))->format('H:i') : 'Refresh' }}</a>
                <a href="{{ route('kpis.index') }}" class="btn btn-secondary btn-sm">{{ $canTargets ? 'KPI targets' : 'KPI definitions' }}</a>
            @endif
        </div>
    </div>

    {{-- My work: everyone --}}
    <div class="grid grid-stats">
        <a href="{{ route('tasks.index') }}" class="card stat stat-link"><div class="stat-icon"><x-icon name="check"/></div><div><div class="stat-label">My open tasks</div><div class="stat-value">{{ $my['counts']['tasks'] }}</div></div></a>
        <a href="{{ route('tasks.index') }}" class="card stat stat-link {{ $my['counts']['overdue'] ? 'stat-bad' : '' }}"><div class="stat-icon"><x-icon name="clock"/></div><div><div class="stat-label">Overdue</div><div class="stat-value">{{ $my['counts']['overdue'] }}</div></div></a>
        <a href="{{ route('tasks.index') }}" class="card stat stat-link"><div class="stat-icon"><x-icon name="shield"/></div><div><div class="stat-label">Approvals waiting for me</div><div class="stat-value">{{ $my['counts']['approvals'] }}</div></div></a>
        @if ($alerts->isNotEmpty())
            <a href="#area-{{ $alerts->first()['area'] }}" class="card stat stat-link stat-bad"><div class="stat-icon"><x-icon name="alert"/></div><div><div class="stat-label">KPIs over their alert</div><div class="stat-value">{{ $alerts->count() }}</div></div></a>
        @elseif ($my['employee'])
            <a href="{{ route('my-hr') }}" class="card stat stat-link"><div class="stat-icon"><x-icon name="users"/></div><div><div class="stat-label">My HR</div><div class="stat-value" style="font-size:1rem">Leave, payslips</div></div></a>
        @endif
    </div>

    <div class="grid grid-2 mt-3 dash-work">
        <div class="card">
            <div class="card-header"><h2 class="card-title">My tasks</h2><a href="{{ route('tasks.index') }}" class="small">All tasks</a></div>
            @if ($my['tasks']->isEmpty())<div class="empty">Nothing waiting for you.</div>@else
                <ul class="work-list">@foreach ($my['tasks'] as $t)
                    <li><a href="{{ $t->url ?: route('tasks.index') }}">{{ $t->title }}</a>
                        <span class="small {{ $t->isOverdue() ? 'text-danger strong' : 'muted' }}">{{ $t->approval_request_id ? 'Approval · ' : '' }}{{ $t->due_at ? 'due ' . local_datetime($t->due_at) : 'no due date' }}</span></li>
                @endforeach</ul>@endif
        </div>
        @if ($alerts->isNotEmpty())
            <div class="card">
                <div class="card-header"><h2 class="card-title">Needs attention</h2><span class="badge badge-danger">{{ $alerts->count() }}</span></div>
                <ul class="work-list">@foreach ($alerts->take(10) as $k)
                    <li>@if ($k['url'])<a href="{{ $k['url'] }}">{{ $k['label'] }}</a>@else{{ $k['label'] }}@endif
                        <span class="small text-danger strong">{{ $k['unit'] === 'money' ? 'KES ' . number_format($k['value'], 0) : ($k['unit'] === 'pct' ? number_format($k['value'], 1) . '%' : number_format($k['value'], $k['unit'] === 'hours' ? 1 : 0)) }}
                            <span class="muted">({{ $k['alert'][0] === '>' ? 'over' : 'under' }} {{ number_format((float) $k['alert'][1], fmod((float) $k['alert'][1], 1) ? 2 : 0) }}) · {{ $k['owner'] }}</span></span></li>
                @endforeach</ul>
            </div>
        @endif
        @foreach ($my['blocks'] as $blk)
            <div class="card">
                <div class="card-header"><h2 class="card-title">{{ $blk['title'] }}</h2><a href="{{ $blk['url'] }}" class="small">Open</a></div>
                @if ($blk['rows']->isEmpty())<div class="empty">Nothing here right now.</div>@else
                    <ul class="work-list">@foreach ($blk['rows'] as $r)
                        <li><a href="{{ $r['url'] }}">{{ $r['label'] }}</a>
                            <span class="small {{ $r['due'] && $r['due']->isPast() ? 'text-danger strong' : 'muted' }}">{{ $r['meta'] }}{{ $r['due'] ? ' · ' . $r['due']->format('d M H:i') : '' }}</span></li>
                    @endforeach</ul>@endif
            </div>
        @endforeach
    </div>

    {{-- Trends: charts the user's permissions allow --}}
    @if (! empty($charts))
        <div class="chart-grid mt-3">
            @foreach ($charts as $c)
                <section class="card chart-card chart-{{ $c['type'] }}">
                    <div class="card-header">
                        <div><h2 class="card-title">{{ $c['title'] }}</h2><div class="muted small">{{ $c['sub'] }}</div></div>
                        <div class="chart-total">
                            @if ($c['type'] === 'bar')<span class="muted small">30-day total</span>@else<span class="muted small">Total</span>@endif
                            <span class="strong">{{ $c['unit'] === 'money' ? 'KES ' : '' }}{{ number_format($c['total'], 0) }}</span>
                        </div>
                    </div>
                    <div class="card-body">
                        @if ($c['type'] === 'bar')
                            <x-chart.bar :rows="$c['rows']" :unit="$c['unit']" :aria-label="$c['title']"/>
                        @else
                            <x-chart.hbar :rows="$c['rows']" :unit="$c['unit']"/>
                        @endif
                    </div>
                    @if ($c['url'])<div class="card-footer-bar chart-foot"><a href="{{ $c['url'] }}" class="small">Open report</a></div>@endif
                </section>
            @endforeach
        </div>
    @endif

    {{-- Command centre: areas the user's permissions allow --}}
    @foreach ($areas as $a)
        <section class="card mt-3 kpi-area" id="area-{{ $a['key'] }}">
            <div class="card-header"><div><h2 class="card-title"><x-icon :name="$a['icon']"/> {{ $a['label'] }}</h2><div class="muted small">{{ $a['question'] }}</div></div>
                @php($bad = $a['kpis']->where('status', 'bad')->count())@if ($bad)<span class="badge badge-danger">{{ $bad }} alert{{ $bad > 1 ? 's' : '' }}</span>@endif</div>
            <div class="card-body"><div class="kpi-grid">@foreach ($a['kpis'] as $k)@include('dashboard.partials.tile', ['k' => $k])@endforeach</div></div>
        </section>
    @endforeach

    @if ($areas->isEmpty() && empty($my['blocks']))
        <div class="card mt-3"><div class="card-body muted">Your role has no dashboard figures yet. Your tasks and notifications appear above.</div></div>
    @endif

    @if ($admin || $activity->isNotEmpty())
        <div class="grid grid-2 mt-3">
            @if ($activity->isNotEmpty())
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Recent activity</h2><a href="{{ route('audit.index') }}" class="small">View all</a></div>
                    <ul class="activity-list">@foreach ($activity as $log)
                        <li><span class="badge badge-{{ $log->event_tone }}">{{ $log->event_label }}</span>
                            <a href="{{ route('audit.show', $log) }}" class="activity-text">{{ $log->description }}</a>
                            <span class="muted small">{{ $log->causer_name ?? 'System' }} · {{ local_datetime($log->created_at) }}</span></li>
                    @endforeach</ul>
                </div>
            @endif
            @if ($admin && $admin['done'] < count($admin['checklist']))
                <div class="card">
                    <div class="card-header"><h2 class="card-title">Setup checklist</h2><span class="badge">{{ $admin['done'] }}/{{ count($admin['checklist']) }}</span></div>
                    <div class="card-body">
                        <div class="progress"><span style="width: {{ $admin['percent'] }}%"></span></div>
                        <ul class="checklist">@foreach ($admin['checklist'] as $item)
                            <li><span class="check-dot {{ $item['done'] ? 'done' : '' }}">@if ($item['done'])<x-icon name="check"/>@endif</span>
                                <a href="{{ $item['url'] }}" class="{{ $item['done'] ? 'done-label' : '' }}">{{ $item['label'] }}</a></li>
                        @endforeach</ul>
                    </div>
                </div>
            @endif
        </div>
    @endif
@endsection
