{{-- $summary from LeaveService::summary(): type, balance, reserved, available, taken --}}
<div class="leave-tiles">
    @foreach ($summary as $s)
        <div class="leave-tile">
            <div class="small muted">{{ $s['type']->name }}</div>
            @if ($s['type']->accrual === 'none')
                <div class="leave-num">{{ $s['type']->max_per_request ?? '—' }}<span class="small muted"> {{ $s['type']->working_days ? 'working' : 'calendar' }} days per request</span></div>
                <div class="small muted">{{ $s['type']->payLabel() }}{{ $s['taken'] ? ' · taken ' . rtrim(rtrim(number_format($s['taken'], 2), '0'), '.') : '' }}</div>
            @else
                <div class="leave-num {{ $s['available'] < 0 ? 'text-danger' : '' }}">{{ rtrim(rtrim(number_format($s['available'], 2), '0'), '.') }}<span class="small muted"> days available</span></div>
                <div class="small muted">Balance {{ rtrim(rtrim(number_format($s['balance'], 2), '0'), '.') }}{{ $s['reserved'] ? ' · ' . rtrim(rtrim(number_format($s['reserved'], 2), '0'), '.') . ' pending' : '' }} · taken {{ rtrim(rtrim(number_format($s['taken'], 2), '0'), '.') }} · {{ $s['type']->payLabel() }}</div>
            @endif
        </div>
    @endforeach
</div>
