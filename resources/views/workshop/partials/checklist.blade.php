{{-- $stage: arrival|qc; $prefix id prefix --}}
<div class="inspect-list">
    @foreach (config('workshop.checklists.' . $stage) as $k => $label)
        <span>{{ $label }}<input type="text" name="check_note[{{ $k }}]" class="input input-sm mt-1" maxlength="200" placeholder="Note (optional)" style="display:block;height:28px;width:100%;max-width:420px"></span>
        <span class="seg" role="radiogroup" aria-label="{{ $label }}">
            @foreach (['ok' => 'OK', 'attention' => 'Attn', 'fail' => 'Fail', 'na' => 'N/A'] as $v => $l)
                <label><input type="radio" name="check[{{ $k }}]" value="{{ $v }}" @checked($v === ($default ?? 'ok'))><span>{{ $l }}</span></label>
            @endforeach
        </span>
    @endforeach
</div>
