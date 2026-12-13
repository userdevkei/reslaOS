<div class="card">
    <div class="card-header"><h2 class="card-title">Skills, licences & certifications</h2><a href="{{ route('hr.skills') }}" class="btn btn-ghost btn-sm">Skills matrix</a></div>
    <div class="dt-wrap"><table class="table table-striped table-sm fs-sm" data-datatable>
        <thead><tr><th>Skill</th><th>Category</th><th>Level</th><th>Certificate</th><th>Certified</th><th>Expires</th><th data-orderable="false"></th></tr></thead>
        <tbody>@foreach ($skills as $s)
            <tr><td class="strong">{{ $s->skill->name }}</td><td>{{ ucfirst((string) $s->skill->category) }}</td><td>{{ $s->levelLabel() }}</td><td class="mono small">{{ $s->certificate_no ?? '—' }}</td>
                <td>{{ $s->certified_on?->format('d M Y') ?? '—' }}</td>
                <td class="{{ $s->expires_on && $s->expires_on->lt(today()) ? 'text-danger strong' : '' }}">{{ $s->expires_on?->format('d M Y') ?? '—' }}</td>
                <td class="text-end">@if ($s->file)<a href="{{ route('hr.employee-skills.file', [$emp, $s]) }}" target="_blank" class="btn btn-ghost btn-sm">Certificate</a>@endif
                    @can('hr.manage')<form method="POST" action="{{ route('hr.employee-skills.destroy', [$emp, $s]) }}" class="d-inline" data-confirm="Remove {{ $s->skill->name }}?">@csrf @method('DELETE')<button class="btn btn-ghost btn-sm" type="submit">Remove</button></form>@endcan</td></tr>
        @endforeach</tbody>
    </table></div>
</div>
@can('hr.manage')
    <form method="POST" action="{{ route('hr.employee-skills.store', $emp) }}" enctype="multipart/form-data" class="card" novalidate>@csrf
        <div class="card-header"><h2 class="card-title"><x-icon name="plus"/> Record a skill</h2></div>
        <div class="card-body"><div class="form-grid">
            @include('partials.forms.select', ['name' => 'skill_id', 'label' => 'Skill', 'options' => $catalogue, 'empty' => '— new skill —'])
            @include('partials.forms.field', ['name' => 'new_skill', 'label' => 'Or a new skill', 'maxlength' => 120, 'showIf' => 'skill_id:'])
            @include('partials.forms.select', ['name' => 'level', 'label' => 'Level', 'options' => config('hr.skill_levels'), 'value' => 2, 'required' => true])
            @include('partials.forms.field', ['name' => 'certificate_no', 'label' => 'Certificate / licence no.', 'maxlength' => 60])
            @include('partials.forms.field', ['name' => 'certified_on', 'label' => 'Certified', 'type' => 'date'])
            @include('partials.forms.field', ['name' => 'expires_on', 'label' => 'Expires', 'type' => 'date'])
            @include('partials.forms.field', ['name' => 'file', 'label' => 'Certificate scan', 'type' => 'file'])
        </div></div>
        <div class="card-footer-bar"><button type="submit" class="btn btn-primary btn-sm">Save</button></div>
    </form>
@endcan
