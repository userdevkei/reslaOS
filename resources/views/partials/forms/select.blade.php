{{-- @include('partials.forms.select', ['name' => 'brand_id', 'label' => 'Brand', 'options' => [id => label], 'value' => $x, 'empty' => 'None', 'required' => true]) --}}
@php
    $id       = $id ?? 'f_' . str_replace(['[', ']', '.'], '_', $name);
    $multiple = ! empty($multiple);
    $errorKey = $errorKey ?? str_replace(['[]', '[', ']'], ['', '.', ''], $name);
    $current  = old($errorKey, $value ?? null);
    $selected = array_map('strval', (array) $current);
@endphp
<div class="form-group {{ ! empty($full) ? 'span-2' : '' }}" @if (! empty($showIf)) data-show-if="{{ $showIf }}" @endif>
    <label class="label" for="{{ $id }}">{{ $label }}@if (! empty($required)) <span class="req">*</span>@endif</label>
    <select id="{{ $id }}" name="{{ $name }}{{ $multiple && ! str_ends_with($name, '[]') ? '[]' : '' }}" @if ($multiple) multiple @endif
            class="@error($errorKey) is-invalid @enderror" @disabled(! empty($disabled))
            @if (! empty($placeholder)) data-placeholder="{{ $placeholder }}" @endif
            {!! $attrs ?? '' !!}>
        @if (isset($empty) && ! $multiple)<option value="">{{ $empty }}</option>@endif
        @foreach ($options as $optValue => $optLabel)
            <option value="{{ $optValue }}" @selected(in_array((string) $optValue, $selected, true))>{{ $optLabel }}</option>
        @endforeach
    </select>
    @if (! empty($hint))<span class="hint">{{ $hint }}</span>@endif
    @error($errorKey)<span class="error">{{ $message }}</span>@enderror
</div>
