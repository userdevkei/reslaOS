@if ($canEdit)
    <form method="POST" action="{{ route('customers.notes.store', $customer) }}" class="card" data-loading novalidate>
        @csrf
        <div class="card-header"><h2 class="card-title">Log an interaction</h2></div>
        <div class="card-body">
            <div class="form-grid">
                @include('partials.forms.select', ['name' => 'kind', 'label' => 'Type', 'options' => config('sales.note_kinds'), 'value' => 'call', 'required' => true])
                @include('partials.forms.field', ['name' => 'body', 'label' => 'What happened', 'type' => 'textarea', 'required' => true, 'maxlength' => 5000, 'full' => true])
                @include('partials.forms.field', ['name' => 'next_action', 'label' => 'Next action', 'maxlength' => 190, 'placeholder' => 'Call back with price for injectors'])
                @include('partials.forms.field', ['name' => 'next_action_at', 'label' => 'Due', 'type' => 'datetime-local', 'hint' => 'Creates a task for the account manager.'])
            </div>
        </div>
        <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm"><x-icon name="plus"/> Add</button></div>
    </form>
@endif

<div class="card">
    <div class="card-header"><h2 class="card-title">Timeline</h2><span class="muted small">Notes, quotations, orders, deliveries, credit and account changes</span></div>
    <div class="card-body">
        @forelse ($timeline as $t)
            <div class="timeline-item">
                <div class="timeline-icon"><x-icon :name="$t['icon']"/></div>
                <div>
                    <div><span class="badge">{{ $t['kind'] }}</span>
                        @if ($t['url'])<a href="{{ $t['url'] }}" class="strong">{{ $t['title'] }}</a>@else<span class="{{ $t['kind'] === 'Change' ? '' : 'cell-wrap' }}">{!! nl2br(e($t['title'])) !!}</span>@endif
                    </div>
                    @if ($t['next'])<div class="small"><x-icon name="clock"/> Next: {{ $t['next'] }}</div>@endif
                    <div class="muted small">{{ local_datetime($t['at']) }}{{ $t['meta'] ? ' · ' . $t['meta'] : '' }}</div>
                </div>
            </div>
        @empty
            <p class="muted mb-0">Nothing yet.</p>
        @endforelse
    </div>
</div>
