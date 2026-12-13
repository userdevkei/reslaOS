<div class="form-grid">
    @if ($i->is_system)
        <div class="form-group span-2"><label class="label">Name</label><input type="text" name="name" class="input" value="{{ $i->name }}" maxlength="80"><span class="hint">System item: only the name can change.</span></div>
    @else
        <div class="form-group"><label class="label">Code</label><input type="text" name="code" class="input" value="{{ $i->code }}" maxlength="20" required></div>
        <div class="form-group"><label class="label">Name</label><input type="text" name="name" class="input" value="{{ $i->name }}" maxlength="80" required></div>
        <div class="form-group"><label class="label">Kind</label><select name="kind" class="input input-sm"><option value="earning" @selected($i->kind === 'earning')>Earning</option><option value="deduction" @selected($i->kind === 'deduction')>Deduction</option></select></div>
        <div class="form-group"><label class="label">Tax treatment (deductions)</label><select name="tax_treatment" class="input input-sm"><option value="">After tax</option>@foreach (['pension' => 'Pension (pre-tax)', 'mortgage' => 'Mortgage interest (pre-tax)', 'prmf' => 'Post-retirement medical (pre-tax)', 'insurance' => 'Insurance premium (15% relief)'] as $k => $l)<option value="{{ $k }}" @selected($i->tax_treatment === $k)>{{ $l }}</option>@endforeach</select></div>
        <div class="form-group"><label class="label">Calculation</label><select name="calc" class="input input-sm"><option value="fixed" @selected($i->calc === 'fixed')>Fixed KES</option><option value="percent" @selected($i->calc === 'percent')>% of basic</option></select></div>
        <div class="form-group"><label class="label">Remit to</label><input type="text" name="remit_to" class="input" value="{{ $i->remit_to }}" maxlength="120" placeholder="SACCO, HELB, insurer"></div>
        <div class="form-group"><label class="label">Order</label><input type="number" name="sort" class="input" value="{{ $i->sort }}"></div>
        <label class="check small"><input type="hidden" name="taxable" value="0"><input type="checkbox" name="taxable" value="1" @checked($i->taxable)> Taxable (earnings)</label>
        <label class="check small"><input type="hidden" name="cash" value="0"><input type="checkbox" name="cash" value="1" @checked($i->cash)> Paid in cash (off = non-cash benefit)</label>
        <label class="check small"><input type="hidden" name="statutory_base" value="0"><input type="checkbox" name="statutory_base" value="1" @checked($i->statutory_base)> Counts for NSSF / SHIF / AHL</label>
        <label class="check small"><input type="hidden" name="deduct_from_pay" value="0"><input type="checkbox" name="deduct_from_pay" value="1" @checked($i->deduct_from_pay)> Deducted from pay (off = relief claim only)</label>
        <label class="check small"><input type="hidden" name="is_loan" value="0"><input type="checkbox" name="is_loan" value="1" @checked($i->is_loan)> Loan with a running balance</label>
    @endif
    <label class="check small"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($i->is_active)> Active</label>
</div>
<button type="submit" class="btn btn-primary btn-sm mt-1">Save pay item</button>
