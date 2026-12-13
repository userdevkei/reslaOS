{{-- @include('partials.forms.field', ['name' => 'email', 'label' => 'Email', 'type' => 'email', 'value' => $user->email, 'required' => true]) --}}
@php $type = $type ?? 'text'; $id = $id ?? 'f_' . $name; @endphp
<div class="form-group {{ ! empty($full) ? 'span-2' : '' }}" @if (! empty($showIf)) data-show-if="{{ $showIf }}" @endif>
    <label class="label" for="{{ $id }}">{{ $label }}@if (! empty($required)) <span class="req">*</span>@endif</label>
    @if ($type === 'textarea')
        <textarea id="{{ $id }}" name="{{ $name }}" rows="3" class="input @error($name) is-invalid @enderror"
                  @if (! empty($maxlength)) maxlength="{{ $maxlength }}" @endif @disabled(! empty($disabled))>{{ old($name, $value ?? '') }}</textarea>
    @else
        <input id="{{ $id }}" type="{{ $type }}" name="{{ $name }}" value="{{ old($name, $value ?? '') }}"
               class="input @error($name) is-invalid @enderror"
               @if (! empty($required)) required @endif
               @if (! empty($placeholder)) placeholder="{{ $placeholder }}" @endif
               @if (! empty($maxlength)) maxlength="{{ $maxlength }}" @endif
               @if ($type === 'number') step="{{ $step ?? 'any' }}" @endif
               @if (! empty($autocomplete)) autocomplete="{{ $autocomplete }}" @endif
               @disabled(! empty($disabled))>
    @endif
    @if (! empty($hint))<span class="hint">{{ $hint }}</span>@endif
    @error($name)<span class="error">{{ $message }}</span>@enderror
</div>
