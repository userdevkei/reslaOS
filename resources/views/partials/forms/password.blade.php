@php $id = $id ?? 'f_' . $name; @endphp
<div class="form-group">
    <label class="label" for="{{ $id }}">{{ $label }}@if (! empty($required)) <span class="req">*</span>@endif</label>
    <div class="input-wrap">
        <x-icon name="lock"/>
        <input id="{{ $id }}" name="{{ $name }}" type="password" class="input has-toggle @error($name) is-invalid @enderror"
               autocomplete="{{ $autocomplete ?? 'new-password' }}">
        <button type="button" class="btn btn-ghost toggle-pass" data-toggle-password="{{ $id }}" aria-label="Show password">
            <span class="i-show"><x-icon name="eye"/></span><span class="i-hide" hidden><x-icon name="eye-off"/></span>
        </button>
    </div>
    @if (! empty($hint))<span class="hint">{{ $hint }}</span>@endif
    @error($name)<span class="error">{{ $message }}</span>@enderror
</div>
