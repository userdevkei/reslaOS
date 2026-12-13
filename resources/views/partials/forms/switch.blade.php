{{-- Sends 0 when off (hidden input) and 1 when on. --}}
<div class="form-group">
    <input type="hidden" name="{{ $name }}" value="0">
    <label class="switch">
        <input type="checkbox" name="{{ $name }}" value="1" @checked(old($name, $checked ?? false)) @disabled(! empty($disabled))>
        <span class="switch-ui"></span>
        <span><span class="strong">{{ $label }}</span>@if (! empty($hint))<span class="hint d-block">{{ $hint }}</span>@endif</span>
    </label>
    @error($name)<span class="error">{{ $message }}</span>@enderror
</div>
