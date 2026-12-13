@php
    $env = old('environment', $d->environment ?? $connector->environment);
    $suggested = $d->device_serial;
@endphp
<div class="form-grid">
    <div class="form-group"><label class="label">Environment <span class="req">*</span></label>
        <select name="environment" class="input input-sm">@foreach (['sandbox' => 'Sandbox (test)', 'live' => 'Live'] as $k => $l)<option value="{{ $k }}" @selected($env === $k)>{{ $l }}</option>@endforeach</select></div>
    <div class="form-group"><label class="label">RESLA branch</label>
        <select name="branch_id" class="input input-sm"><option value="">Default (any branch without its own)</option>@foreach ($branches as $id => $n)<option value="{{ $id }}" @selected(old('branch_id', $d->branch_id) === $id)>{{ $n }}</option>@endforeach</select></div>
    <div class="form-group"><label class="label">KRA branch id (bhfId) <span class="req">*</span></label>
        <input type="text" name="bhf_id" class="input" value="{{ old('bhf_id', $d->bhf_id ?? '00') }}" maxlength="2" inputmode="numeric" required>
        <span class="hint">00 = head office. Other branches use the id KRA assigned on iTax.</span></div>
    <div class="form-group"><label class="label">Device serial (dvcSrlNo) <span class="req">*</span></label>
        <input type="text" name="device_serial" class="input mono" value="{{ old('device_serial', $suggested) }}" maxlength="60" required>
        <span class="hint">Assigned by KRA: the "Serial No" in the activation SMS (simulation), or the Device Serial Number on the GavaConnect test page (automated testing).</span></div>
    <div class="form-group span-2"><label class="label">cmcKey (only if KRA already issued it)</label>
        <input type="password" name="cmc_key" class="input mono" value="" autocomplete="new-password" placeholder="{{ $d->cmc_key ? '•••••••• saved — leave blank to keep' : 'Leave blank and click Initialise to fetch from KRA' }}">
        <span class="hint">KRA returns the cmcKey once per serial. Encrypted at rest, never shown again.</span></div>
    @if ($d->exists)<input type="hidden" name="is_active" value="0"><label class="check small"><input type="checkbox" name="is_active" value="1" @checked($d->is_active)> Active</label>@endif
</div>
<button type="submit" class="btn btn-primary btn-sm mt-1"><x-icon name="check"/> Save device</button>
