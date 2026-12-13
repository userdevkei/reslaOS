<div class="form-grid">
    <div class="form-group"><label class="label">Name</label><input type="text" name="name" class="input" value="{{ old('name', $a->name) }}" maxlength="120" required placeholder="KCB Mombasa current"></div>
    <div class="form-group"><label class="label">Kind</label><select name="kind" class="input input-sm">@foreach (['bank' => 'Bank account', 'mpesa' => 'M-Pesa paybill / till', 'cash' => 'Cash office'] as $k => $l)<option value="{{ $k }}" @selected(($a->kind ?? 'bank') === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="form-group"><label class="label">Bank</label><input type="text" name="bank_name" class="input" value="{{ $a->bank_name }}" maxlength="80"></div>
    <div class="form-group"><label class="label">Account / paybill no.</label><input type="text" name="account_no" class="input" value="{{ $a->account_no }}" maxlength="40"></div>
    <div class="form-group"><label class="label">Branch</label><select name="branch_id" class="input input-sm"><option value="">All branches</option>@foreach ($branches as $id => $n)<option value="{{ $id }}" @selected($a->branch_id === $id)>{{ $n }}</option>@endforeach</select></div>
    <div class="form-group span-2"><label class="label">Receipts that land here</label><select name="methods[]" class="input input-sm" multiple required>@foreach ($methods as $k => $l)<option value="{{ $k }}" @selected(in_array($k, $a->methods ?? [], true))>{{ $l }}</option>@endforeach</select>
        <span class="hint">Unbanked receipts of these methods show as “in transit” until matched to a statement line.</span></div>
    @if ($a->exists)<input type="hidden" name="is_active" value="0"><label class="check small"><input type="checkbox" name="is_active" value="1" @checked($a->is_active)> Active</label>@endif
</div>
<button type="submit" class="btn btn-primary btn-sm mt-1">Save account</button>
