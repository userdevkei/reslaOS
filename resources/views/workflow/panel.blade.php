{{--
    Workflow panel for any subject in a configured workflow.
    @include('workflow.panel', ['subject' => $supplier, 'workflow' => 'supplier_onboarding'])
--}}
@php
    $engine   = app(\App\Services\Workflow\WorkflowEngine::class);
    $def      = $engine->definition($workflow);
    $instance = $engine->instance($subject, $workflow);
    [$stateLabel, $stateTone] = $engine->stateLabel($workflow, $instance->state);
    $actions  = $engine->available($subject, $workflow, auth()->user());
    $pending  = $engine->pendingApproval($subject, $workflow);
    $history  = $instance->history()->with('actor')->latest('created_at')->limit(20)->get();
@endphp
<div class="card workflow-panel">
    <div class="card-header">
        <h2 class="card-title">{{ $def['label'] ?? 'Workflow' }}</h2>
        <span class="badge{{ $stateTone ? ' badge-' . $stateTone : '' }}">{{ $stateLabel }}</span>
    </div>
    <div class="card-body stack-sm">
        @if ($pending)
            <ol class="approval-steps">
                @foreach ($pending->steps as $step)
                    <li class="step-{{ $step['status'] }} {{ $step['level'] === $pending->current_level ? 'is-current' : '' }}">
                        <span class="strong">{{ $step['label'] }}</span>
                        <span class="muted small">
                            @if ($step['status'] === 'approved') approved by {{ \App\Models\User::find($step['decided_by'])?->name }} · {{ \Illuminate\Support\Carbon::parse($step['decided_at'])->format('d M H:i') }}
                            @elseif ($step['level'] === $pending->current_level) waiting — {{ $step['permission'] }}
                            @else to follow @endif
                        </span>
                    </li>
                @endforeach
            </ol>
            @if ($pending->amount !== null)<div class="muted small">Amount KES {{ number_format((float) $pending->amount, 2) }} · {{ $pending->number }}</div>@endif
        @endif

        @if ($actions)
            <div class="workflow-actions">
                @foreach ($actions as $key => $t)
                    @php $danger = ! empty($t['rejects']) || in_array($t['to'], ['blocked', 'suspended', 'rejected', 'cancelled', 'declined', 'closed'], true); @endphp
                    @if (! empty($t['requires_note']))
                        <details class="inline-pop">
                            <summary class="btn btn-sm {{ $danger ? 'btn-ghost-danger' : 'btn-secondary' }}">{{ $t['label'] ?? ucfirst($key) }}</summary>
                            <form method="POST" action="{{ route('workflow.transition', [$workflow, $subject->getKey(), $key]) }}" class="inline-pop-body">
                                @csrf
                                <input type="text" name="note" class="input" maxlength="500" required placeholder="Reason" aria-label="Reason">
                                <button type="submit" class="btn {{ $danger ? 'btn-danger' : 'btn-primary' }} btn-sm">{{ $t['label'] ?? ucfirst($key) }}</button>
                            </form>
                        </details>
                    @else
                        <form method="POST" action="{{ route('workflow.transition', [$workflow, $subject->getKey(), $key]) }}"
                              data-confirm="{{ ($t['label'] ?? ucfirst($key)) }}?" data-confirm-button="{{ $t['label'] ?? ucfirst($key) }}" data-confirm-tone="{{ $danger ? 'danger' : 'primary' }}">
                            @csrf <button type="submit" class="btn btn-sm {{ ! empty($t['approves']) || $loop->first ? 'btn-primary' : 'btn-secondary' }}">{{ $t['label'] ?? ucfirst($key) }}</button>
                        </form>
                    @endif
                @endforeach
            </div>
        @elseif ($pending)
            <p class="muted small mb-0">Waiting for someone with <span class="mono">{{ $pending->currentStep()['permission'] ?? '' }}</span>{{ auth()->id() === $pending->requested_by ? ' (not you: maker-checker)' : '' }}.</p>
        @endif

        @if ($history->isNotEmpty())
            <ul class="wf-history">
                @foreach ($history as $h)
                    <li>
                        <span class="strong">{{ $def['transitions'][explode(':', $h->transition)[0]]['label'] ?? $h->transition }}{{ str_ends_with($h->transition, ':level') ? ' (level)' : '' }}</span>
                        <span class="muted small">{{ $h->actor?->name ?? 'System' }} · {{ $h->created_at?->format('d M Y H:i') }}</span>
                        @if ($h->note)<div class="small">“{{ $h->note }}”</div>@endif
                    </li>
                @endforeach
            </ul>
        @endif
    </div>
</div>
