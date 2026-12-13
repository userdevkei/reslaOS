@php $type = $type ?? 'text'; @endphp
<div class="form-group {{ ! empty($full) ? 'span-2' : '' }}">
    <label class="label" for="f_{{ $name }}">{{ $label }}@if (! empty($required)) <span class="req">*</span>@endif</label>
    @if ($type === 'textarea')
        <textarea id="f_{{ $name }}" name="{{ $name }}" rows="3"
                  class="input @error($name) is-invalid @enderror"
                  @if (! empty($maxlength)) maxlength="{{ $maxlength }}" @endif>{{ old($name, $values[$name] ?? '') }}</textarea>
    @else
        <input id="f_{{ $name }}" type="{{ $type }}" name="{{ $name }}" value="{{ old($name, $values[$name] ?? '') }}"
               class="input @error($name) is-invalid @enderror"
               @if (! empty($required)) required @endif
               @if (! empty($placeholder)) placeholder="{{ $placeholder }}" @endif
               @if (! empty($maxlength)) maxlength="{{ $maxlength }}" @endif>
    @endif
    @if (! empty($hint))<span class="hint">{{ $hint }}</span>@endif
    @error($name)<span class="error">{{ $message }}</span>@enderror
</div>
