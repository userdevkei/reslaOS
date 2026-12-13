{{-- From → to for an event's changes. Needs $event; uses $branches / $departments / $staff when present. Salary hidden without hr.sensitive. --}}
@php
    $labels = ['basic_salary' => 'Basic salary', 'branch_id' => 'Branch', 'department_id' => 'Department', 'supervisor_id' => 'Reports to', 'job_title' => 'Job title',
               'grade' => 'Grade', 'employment_type' => 'Type', 'contract_end' => 'Contract end', 'probation_end' => 'Probation end', 'confirmed_on' => 'Confirmed on',
               'exit_date' => 'Exit date', 'exit_reason' => 'Reason'];
    $show = function ($f, $v) use ($branches, $departments, $staff) {
        if ($v === null || $v === '') return '—';
        return match ($f) {
            'basic_salary' => auth()->user()->can('hr.sensitive') ? 'KES ' . number_format((float) $v, 2) : '•••',
            'branch_id' => $branches[$v] ?? \App\Models\Branch::find($v)?->name ?? $v,
            'department_id' => $departments[$v] ?? \App\Models\Department::find($v)?->name ?? $v,
            'supervisor_id' => $staff[$v] ?? \App\Models\Employee::find($v)?->name ?? $v,
            'employment_type' => config("hr.employment_types.{$v}", $v), 'exit_reason' => config("hr.exit_reasons.{$v}", $v),
            default => in_array($f, ['contract_end', 'probation_end', 'confirmed_on', 'exit_date'], true) ? \Illuminate\Support\Carbon::parse($v)->format('d M Y') : $v,
        };
    };
@endphp
@forelse ($event->changes ?? [] as $f => [$from, $to])
    <div><span class="muted">{{ $labels[$f] ?? $f }}:</span> {{ $show($f, $from) }} → <span class="strong">{{ $show($f, $to) }}</span></div>
@empty
    <span class="muted">—</span>
@endforelse
