<div class="form-grid">
    <div class="form-group"><label class="label">Code</label><input type="text" name="code" class="input" value="{{ $t->code }}" maxlength="20" required></div>
    <div class="form-group"><label class="label">Name</label><input type="text" name="name" class="input" value="{{ $t->name }}" maxlength="80" required></div>
    <div class="form-group"><label class="label">Days per year</label><input type="number" step="0.5" min="0" name="days_per_year" class="input" value="{{ (float) $t->days_per_year }}"></div>
    <div class="form-group"><label class="label">Accrual</label><select name="accrual" class="input input-sm">@foreach (['monthly' => 'Monthly (days ÷ 12)', 'annual' => 'Granted once a year', 'none' => 'No balance (per request)'] as $k => $l)<option value="{{ $k }}" @selected($t->accrual === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="form-group"><label class="label">Pay rate</label><select name="pay_rate" class="input input-sm">@foreach (['1' => 'Full pay', '0.5' => 'Half pay', '0' => 'Unpaid'] as $k => $l)<option value="{{ $k }}" @selected((string) (float) $t->pay_rate === (string) (float) $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="form-group"><label class="label">Carry forward (max days)</label><input type="number" step="0.5" min="0" name="carry_forward_max" class="input" value="{{ (float) $t->carry_forward_max }}"></div>
    <div class="form-group"><label class="label">Max days per request</label><input type="number" min="1" name="max_per_request" class="input" value="{{ $t->max_per_request }}"></div>
    <div class="form-group"><label class="label">Minimum service (months)</label><input type="number" min="0" name="min_service_months" class="input" value="{{ $t->min_service_months }}"></div>
    <div class="form-group"><label class="label">Applies to</label><select name="sex" class="input input-sm"><option value="">Everyone</option><option value="female" @selected($t->sex === 'female')>Women</option><option value="male" @selected($t->sex === 'male')>Men</option></select></div>
    <div class="form-group"><label class="label">Order</label><input type="number" name="sort" class="input" value="{{ $t->sort }}"></div>
    <label class="check small"><input type="hidden" name="working_days" value="0"><input type="checkbox" name="working_days" value="1" @checked($t->working_days)> Count working days (off = calendar days)</label>
    <label class="check small"><input type="hidden" name="requires_document" value="0"><input type="checkbox" name="requires_document" value="1" @checked($t->requires_document)> Needs a document</label>
    <label class="check small"><input type="hidden" name="allow_negative" value="0"><input type="checkbox" name="allow_negative" value="1" @checked($t->allow_negative)> May go negative</label>
    <label class="check small"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($t->is_active)> Active</label>
</div>
<button type="submit" class="btn btn-primary btn-sm mt-1">Save leave type</button>
