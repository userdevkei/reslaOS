<div class="form-grid">
    <div class="form-group"><label class="label">Branch</label><select name="branch_id" class="input input-sm" required>@foreach ($branches as $id => $n)<option value="{{ $id }}" @selected($b->branch_id === $id)>{{ $n }}</option>@endforeach</select></div>
    <div class="form-group"><label class="label">Code</label><input type="text" name="code" class="input" value="{{ $b->code }}" maxlength="15" required placeholder="B1"></div>
    <div class="form-group"><label class="label">Name</label><input type="text" name="name" class="input" value="{{ $b->name }}" maxlength="80" required placeholder="Bay 1 — lift"></div>
    <div class="form-group"><label class="label">Kind</label><select name="kind" class="input input-sm">@foreach (\App\Models\WorkshopBay::KINDS as $k => $l)<option value="{{ $k }}" @selected(($b->kind ?? 'general') === $k)>{{ $l }}</option>@endforeach</select></div>
    <input type="hidden" name="is_active" value="0"><label class="check small"><input type="checkbox" name="is_active" value="1" @checked($b->is_active)> Active</label>
</div>
<button type="submit" class="btn btn-primary btn-sm mt-1">Save bay</button>
