{{-- $modules (optional modules), $selected (array of keys), $disabled (bool) --}}
<div class="module-grid">
    <label class="module-card is-on is-locked"><input type="checkbox" checked disabled><span><span class="strong">Core</span><span class="small muted d-block">Users, roles, settings, branches, products & catalogue, tasks, integrations, backups, audit</span></span></label>
    @foreach ($modules as $key => $m)
        @php [$title, $desc] = array_pad(explode(' (', $m['label'], 2), 2, ''); @endphp
        <label class="module-card"><input type="checkbox" name="modules[]" value="{{ $key }}" @checked(in_array($key, old('modules', $selected), true)) @disabled($disabled ?? false)>
            <span><span class="strong">{{ $title }}</span>@if ($desc)<span class="small muted d-block">{{ rtrim($desc, ')') }}</span>@endif</span></label>
    @endforeach
</div>
