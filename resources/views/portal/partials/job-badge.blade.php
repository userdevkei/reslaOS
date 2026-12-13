@php($s = config("workflows.definitions.service_job.states.{$status}", []))
<span class="badge{{ ! empty($s['tone']) ? ' badge-' . $s['tone'] : '' }}">{{ $s['label'] ?? $status }}</span>
